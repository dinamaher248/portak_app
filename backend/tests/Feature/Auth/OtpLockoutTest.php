<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Auth\Models\OtpChallenge;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

/** Step 10 (D10-02): fresh codes must not give an attacker unlimited guesses for the same identifier. */
final class OtpLockoutTest extends AuthTestCase
{
    public function test_failures_across_fresh_codes_lock_the_identifier_for_the_window(): void
    {
        config(['portak_auth.otp.lockout_failures' => 6, 'portak_auth.otp.lockout_window_minutes' => 60, 'portak_auth.otp.resend_cooldown_seconds' => 0]);
        $user = $this->customer();

        $code = $this->requestCode($user->phone);
        $wrong = $code === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->verifyCode($user->phone, $wrong)->assertStatus(422);
        }
        // A fresh code is issued (the first challenge used 5 of 6 allowed failures) and one more wrong guess locks.
        $code2 = $this->requestCode($user->phone);
        $wrong2 = $code2 === '000000' ? '111111' : '000000';
        $this->verifyCode($user->phone, $wrong2)->assertStatus(422);

        // Locked: even the correct code is refused, and no new challenge is created.
        $this->verifyCode($user->phone, $code2)->assertStatus(429)->assertJsonPath('code', 'too_many_attempts');
        $before = OtpChallenge::query()->count();
        $this->postJson('/api/v1/auth/otp/request', ['phone' => $user->phone, 'audience' => 'customer_app'])->assertOk();
        $this->assertSame($before, OtpChallenge::query()->count(), 'no code is issued while locked');
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_the_lock_expires_with_the_window(): void
    {
        config(['portak_auth.otp.lockout_failures' => 2, 'portak_auth.otp.lockout_window_minutes' => 30, 'portak_auth.otp.resend_cooldown_seconds' => 0]);
        $user = $this->customer();
        $code = $this->requestCode($user->phone);
        $wrong = $code === '000000' ? '111111' : '000000';
        $this->verifyCode($user->phone, $wrong)->assertStatus(422);
        $this->verifyCode($user->phone, $wrong)->assertStatus(422);
        $this->verifyCode($user->phone, $code)->assertStatus(429);

        Carbon::setTestNow(now()->addMinutes(31));
        try {
            $fresh = $this->requestCode($user->phone);
            $this->verifyCode($user->phone, $fresh)->assertOk();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_the_lock_is_per_identifier(): void
    {
        config(['portak_auth.otp.lockout_failures' => 2, 'portak_auth.otp.resend_cooldown_seconds' => 0]);
        $victim = $this->customer();
        $other = $this->customer();
        $code = $this->requestCode($victim->phone);
        $wrong = $code === '000000' ? '111111' : '000000';
        $this->verifyCode($victim->phone, $wrong);
        $this->verifyCode($victim->phone, $wrong);
        $this->verifyCode($victim->phone, $code)->assertStatus(429);

        $otherCode = $this->requestCode($other->phone);
        $this->verifyCode($other->phone, $otherCode)->assertOk();
    }
}
