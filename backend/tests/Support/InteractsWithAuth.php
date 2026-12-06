<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use App\Modules\Auth\Contracts\AuthEventRecorder;
use App\Modules\Auth\Contracts\OtpSender;
use App\Modules\Auth\Contracts\SecondFactorVerifier;
use App\Modules\Auth\Models\AuthChallenge;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;

trait InteractsWithAuth
{
    protected FakeOtpSender $sender;

    protected InMemoryAuthEventRecorder $events;

    /** @var list<string> every log message + context emitted during the test, JSON-encoded */
    protected array $logged = [];

    protected function setUpAuth(): void
    {
        $this->sender = new FakeOtpSender();
        $this->events = new InMemoryAuthEventRecorder();
        $this->app->instance(OtpSender::class, $this->sender);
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

    protected function customer(array $attributes = []): User
    {
        return User::factory()->create($attributes);
    }

    protected function staff(array $attributes = []): User
    {
        return User::factory()->internal()->create($attributes);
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
