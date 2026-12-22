<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Contracts\AuthEventRecorder;
use App\Modules\Auth\Contracts\EmailOtpSender;
use App\Modules\Auth\Contracts\OtpSender;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Auth\Enums\OtpResult;
use App\Modules\Auth\Models\OtpChallenge;
use App\Modules\Auth\Support\LoginIdentifier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

class OtpService
{
    public function __construct(
        private readonly OtpCodeGenerator $generator,
        private readonly OtpHasher $hasher,
        private readonly OtpSender $sender,
        private readonly EmailOtpSender $emailSender,
        private readonly AudienceEligibility $eligibility,
        private readonly AuthEventRecorder $events,
    ) {
    }

    /**
     * Create and send a code. Callers return the same generic response whatever happens here, so
     * this never reveals whether the identifier is known, eligible, throttled or the audience issuable.
     */
    public function request(LoginIdentifier $identifier, Audience $audience, ?string $ip, string $purpose = 'login'): void
    {
        if ($this->eligibility->userFor($identifier, $audience) === null) {
            return;
        }

        $code = null;

        try {
            $code = DB::transaction(fn (): ?string => $this->createChallenge($identifier, $audience, $ip, $purpose));
        } catch (UniqueConstraintViolationException) {
            // A concurrent request created the active challenge first (partial unique index): no-op.
            return;
        }

        if ($code === null) {
            return;
        }

        $this->events->record('otp.requested', ['audience' => $audience->value, 'purpose' => $purpose] + $identifier->auditContext());

        try {
            $identifier->isEmail() ? $this->emailSender->send($identifier->value, $code) : $this->sender->send($identifier->value, $code);
        } catch (Throwable $e) {
            // Delivery failures are logged by class only: never the code, phone or message.
            Log::error('OTP delivery failed', ['exception' => $e::class]);
        }
    }

    /** Returns the plain code to send, or null when nothing was created (resend cooldown). */
    private function createChallenge(LoginIdentifier $identifier, Audience $audience, ?string $ip, string $purpose): ?string
    {
        $scope = fn () => OtpChallenge::query()
            ->where($identifier->type->value, $identifier->value) // column is 'phone' or 'email'
            ->where('audience', $audience->value)
            ->where('purpose', $purpose);

        // Step 10 (D10-02): a recently failed-out identifier gets no new code until the window passes.
        if ($this->lockedOut($identifier, $audience, $purpose)) {
            return null;
        }

        $active = $scope()->whereNull('consumed_at')->whereNull('invalidated_at')->lockForUpdate()->first();

        if ($active !== null && $active->created_at->gt(now()->subSeconds((int) config('portak_auth.otp.resend_cooldown_seconds')))) {
            return null;
        }

        // Supersede only this (identifier, audience, purpose): an active challenge for another audience is untouched.
        $scope()->whereNull('consumed_at')->whereNull('invalidated_at')->update(['invalidated_at' => now(), 'updated_at' => now()]);

        $id = (string) Str::uuid();
        $code = $this->generator->generate($identifier);

        OtpChallenge::query()->create([
            'id' => $id,
            'identifier_type' => $identifier->type->value,
            $identifier->type->value => $identifier->value,
            'audience' => $audience->value,
            'purpose' => $purpose,
            'code_hash' => $this->hasher->hash($id, $identifier, $audience, $code),
            'expires_at' => now()->addSeconds((int) config('portak_auth.otp.ttl_seconds')),
            'attempts' => 0,
            'ip' => $ip,
        ]);

        return $code;
    }

    /**
     * Verify and consume a code. MUST run inside the caller's transaction so that consumption and the
     * follow-up (token or pending auth challenge) commit or roll back together.
     *
     * The active row is locked (FOR UPDATE): concurrent requests queue behind it and, after it commits,
     * no longer match the active filter, so a challenge can be consumed at most once. Failed attempts,
     * expiry and invalidation are applied under the same lock and are RETURNED (not thrown) so they commit.
     */
    public function consume(LoginIdentifier $identifier, string $code, Audience $audience, string $purpose = 'login'): OtpResult
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('OtpService::consume() must run inside a database transaction.');
        }

        // Step 10 (D10-02): too many wrong codes in the window across ALL of this identifier's challenges blocks guessing
        // even when the attacker keeps requesting fresh codes (each fresh code would otherwise give 5 more guesses).
        if ($this->lockedOut($identifier, $audience, $purpose)) {
            return OtpResult::Locked;
        }

        $challenge = OtpChallenge::query()
            ->where($identifier->type->value, $identifier->value)
            ->where('audience', $audience->value) // exact audience binding
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->whereNull('invalidated_at')
            ->lockForUpdate()
            ->first();

        if ($challenge === null) {
            return OtpResult::Invalid;
        }

        $max = (int) config('portak_auth.otp.max_attempts');

        if ($challenge->expires_at->lte(now())) {
            $this->invalidate($challenge->id);

            return OtpResult::Expired;
        }

        if ($challenge->attempts >= $max) {
            $this->invalidate($challenge->id);

            return OtpResult::Locked;
        }

        if (! $this->hasher->matches($challenge->code_hash, $challenge->id, $identifier, $audience, $code)) {
            $this->active($challenge->id)->update(['attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);

            if ($challenge->attempts + 1 >= $max) {
                $this->invalidate($challenge->id);
            }

            return OtpResult::Invalid;
        }

        $consumed = $this->active($challenge->id)->update(['consumed_at' => now(), 'updated_at' => now()]);

        return $consumed === 1 ? OtpResult::Ok : OtpResult::Invalid;
    }

    /** Sum of failed attempts over every challenge of (identifier, audience, purpose) created inside the lockout window. */
    private function lockedOut(LoginIdentifier $identifier, Audience $audience, string $purpose): bool
    {
        $limit = (int) config('portak_auth.otp.lockout_failures', 0);
        if ($limit < 1) {
            return false;
        }
        $failures = (int) OtpChallenge::query()
            ->where($identifier->type->value, $identifier->value)
            ->where('audience', $audience->value)
            ->where('purpose', $purpose)
            ->where('created_at', '>=', now()->subMinutes((int) config('portak_auth.otp.lockout_window_minutes', 60)))
            ->sum('attempts');

        return $failures >= $limit;
    }

    private function invalidate(string $id): void
    {
        $this->active($id)->update(['invalidated_at' => now(), 'updated_at' => now()]);
    }

    /** Conditional filter: only a challenge that is neither consumed nor invalidated can change. */
    private function active(string $id)
    {
        return OtpChallenge::query()->whereKey($id)->whereNull('consumed_at')->whereNull('invalidated_at');
    }
}
