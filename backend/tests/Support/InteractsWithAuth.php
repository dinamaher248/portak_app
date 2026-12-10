<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use App\Modules\Auth\Contracts\AuthEventRecorder;
use App\Modules\Auth\Contracts\EmailOtpSender;
use App\Modules\Auth\Contracts\OtpSender;
use App\Modules\Auth\Contracts\SecondFactorVerifier;
use App\Modules\Auth\Models\AuthChallenge;
use App\Modules\Organizations\Models\Organization;
use App\Modules\Organizations\Services\MembershipService;
use App\Modules\Roles\Services\RoleCatalogSynchronizer;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;

trait InteractsWithAuth
{
    protected FakeOtpSender $sender;
    protected FakeEmailOtpSender $emailSender;

    protected InMemoryAuthEventRecorder $events;

    /** @var list<string> every log message + context emitted during the test, JSON-encoded */
    protected array $logged = [];

    protected function setUpAuth(): void
    {
        if (\Illuminate\Support\Facades\DB::getDriverName() === 'pgsql' && app(\App\Support\Database\DatabaseRoleInspector::class)->isSubjectToRls() === true) {
            $this->fail('The test database user is subject to row-level security. Run the suite as a superuser or as a role with BYPASSRLS (portak_owner), never as portak_app: see docs/08-postgres-roles-and-rls.md.');
        }

        // Truncation-based tests wipe the seeded catalogue; syncing is idempotent.
        app(RoleCatalogSynchronizer::class)->sync();

        $this->sender = new FakeOtpSender();
        $this->events = new InMemoryAuthEventRecorder();
        $this->app->instance(OtpSender::class, $this->sender);
        $this->emailSender = new FakeEmailOtpSender();
        $this->app->instance(EmailOtpSender::class, $this->emailSender);
        $this->app->instance(AuthEventRecorder::class, $this->events);

        // Throttling and cooldowns are exercised by their own tests.
        config([
            'portak_auth.throttle.otp_request_ip' => 1000,
            'portak_auth.throttle.otp_request_phone' => 1000,
            'portak_auth.throttle.otp_verify_ip' => 1000,
            'portak_auth.throttle.otp_verify_phone' => 1000,
            'portak_auth.throttle.second_factor_ip' => 1000,
            'portak_auth.throttle.second_factor_challenge' => 1000,
            'portak_auth.otp.resend_cooldown_seconds' => 0,
            'portak_auth.second_factor.resend_cooldown_seconds' => 0,
            'portak_auth.second_factor.staff_mode' => 'required',
            'portak_auth.otp.test_phones' => '',
            'portak_auth.otp.test_code' => '',
        ]);

        Event::listen(MessageLogged::class, function (MessageLogged $e): void {
            $this->logged[] = (string) json_encode([$e->level, $e->message, $e->context]);
        });
    }

    protected function bindFakeVerifier(): FakeSecondFactorVerifier
    {
        $verifier = new FakeSecondFactorVerifier();
        $this->app->instance(SecondFactorVerifier::class, $verifier);

        return $verifier;
    }

    /** An active user holding a live `customer` membership. */
    protected function customer(array $attributes = []): User
    {
        return $this->grant(User::factory()->create($attributes), 'customer');
    }

    /** An active user holding a live platform role (default `operations`), eligible for staff_dashboard. */
    protected function staff(array $attributes = [], string $role = 'operations'): User
    {
        return $this->grant(User::factory()->create($attributes), $role);
    }

    /** Grants a live membership through the real service (bootstrap path: no actor). Returns the user. */
    protected function grant(User $user, string $roleKey, ?Organization $organization = null): User
    {
        app(MembershipService::class)->grant($user, $roleKey, $organization);

        return $user;
    }

    protected function organization(string $type = 'transport_company', string $status = 'active', string $name = 'Org'): Organization
    {
        return Organization::query()->create(['type' => $type, 'name' => $name, 'status' => $status]);
    }

    protected function requestCode(string $phone, string $audience = 'customer_app'): string
    {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => $phone, 'audience' => $audience])->assertOk();
        $code = $this->sender->lastCode($phone);
        $this->assertNotNull($code, 'expected a code to have been sent');

        return $code;
    }

    /** @return \Illuminate\Testing\TestResponse<\Illuminate\Http\JsonResponse> */
    protected function verifyCode(string $phone, string $code, string $audience = 'customer_app', string $device = 'Pixel 8')
    {
        return $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => $phone, 'code' => $code, 'audience' => $audience, 'device_name' => $device,
        ]);
    }

    protected function requestEmailCode(string $email, string $audience = 'customer_app'): string
    {
        $this->postJson('/api/v1/auth/otp/request', ['email' => $email, 'audience' => $audience])->assertOk();
        $code = $this->emailSender->lastCode($email);
        $this->assertNotNull($code, 'expected an email code to have been sent');

        return $code;
    }

    /** @return \Illuminate\Testing\TestResponse<\Illuminate\Http\JsonResponse> */
    protected function verifyEmailCode(string $email, string $code, string $audience = 'customer_app', string $device = 'Pixel 8')
    {
        return $this->postJson('/api/v1/auth/otp/verify', [
            'email' => $email, 'code' => $code, 'audience' => $audience, 'device_name' => $device,
        ]);
    }

    /** Full customer login; returns the plain-text token. */
    protected function loginCustomer(User $user): string
    {
        $code = $this->requestCode($user->phone);

        return (string) $this->verifyCode($user->phone, $code)->assertOk()->json('data.token');
    }

    /** Starts a staff login and returns [auth_challenge_id, expected_proof]. Requires bindFakeVerifier(). */
    protected function startStaffLogin(User $staff): array
    {
        $code = $this->requestCode($staff->phone, 'staff_dashboard');
        $id = (string) $this->verifyCode($staff->phone, $code, 'staff_dashboard')
            ->assertOk()->assertJsonPath('data.status', 'second_factor_required')->json('data.auth_challenge.id');

        return [$id, $this->expectedProof($id)];
    }

    /** Reads the server-side proof straight from the encrypted state (test-only). */
    protected function expectedProof(string $challengeId): string
    {
        return (string) AuthChallenge::query()->findOrFail($challengeId)->verifier_state['expected'];
    }

    protected function assertNeverLogged(string ...$secrets): void
    {
        foreach ($this->logged as $line) {
            foreach ($secrets as $secret) {
                $this->assertStringNotContainsString($secret, $line, 'a secret value appeared in the logs');
            }
        }
    }
}
