<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Auth\Models\OtpChallenge;
use Laravel\Sanctum\PersonalAccessToken;

final class OtpVerifyTest extends AuthTestCase
{
    public function test_correct_code_issues_exactly_one_token_with_exactly_two_abilities(): void
    {
        $user = $this->customer();
        $code = $this->requestCode($user->phone);

        $response = $this->verifyCode($user->phone, $code, 'customer_app', 'My Pixel')
            ->assertOk()
            ->assertJsonPath('data.status', 'authenticated')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.abilities', ['audience:customer_app', 'second_factor:not_required']);

        $this->assertStringNotContainsString($code, (string) $response->getContent());
        $this->assertSame(1, PersonalAccessToken::query()->count());

        $token = PersonalAccessToken::query()->firstOrFail();
        $this->assertSame('My Pixel', $token->name);
        $this->assertSame(['audience:customer_app', 'second_factor:not_required'], $token->abilities);
        $this->assertNotContains('*', $token->abilities);
        $this->assertNotNull($token->expires_at);
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    public function test_code_is_single_use(): void
    {
        $user = $this->customer();
        $code = $this->requestCode($user->phone);

        $this->verifyCode($user->phone, $code)->assertOk();
        $this->verifyCode($user->phone, $code)->assertStatus(422)->assertJsonPath('code', 'otp_invalid');
        $this->assertSame(1, PersonalAccessToken::query()->count());
    }

    public function test_wrong_code_is_rejected_and_counts_an_attempt(): void
    {
        $user = $this->customer();
        $code = $this->requestCode($user->phone);
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->verifyCode($user->phone, $wrong)->assertStatus(422)->assertJsonPath('code', 'otp_invalid');
        $this->assertSame(1, OtpChallenge::query()->firstOrFail()->attempts);
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_attempt_limit_invalidates_the_challenge_even_for_the_right_code(): void
    {
        $user = $this->customer();
        $code = $this->requestCode($user->phone);
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->verifyCode($user->phone, $wrong)->assertStatus(422);
        }

        $row = OtpChallenge::query()->firstOrFail();
        $this->assertSame(5, $row->attempts);
        $this->assertNotNull($row->invalidated_at);

        $this->verifyCode($user->phone, $code)->assertStatus(422);
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_expired_code_is_rejected(): void
    {
        $user = $this->customer();
        $code = $this->requestCode($user->phone);

        $this->travel(6)->minutes();

        $this->verifyCode($user->phone, $code)->assertStatus(422)->assertJsonPath('code', 'otp_expired');
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_code_for_one_audience_cannot_be_used_for_another(): void
    {
        // Same phone, internal user: a staff code must not log into customer_app and vice-versa.
        $staff = $this->staff();
        $this->bindFakeVerifier();

        $staffCode = $this->requestCode($staff->phone, 'staff_dashboard');

        $this->verifyCode($staff->phone, $staffCode, 'customer_app')->assertStatus(422)->assertJsonPath('code', 'otp_invalid');
        $this->assertSame(0, PersonalAccessToken::query()->count());

        // The original challenge is untouched and still usable for its own audience.
        $this->assertNull(OtpChallenge::query()->where('audience', 'staff_dashboard')->firstOrFail()->consumed_at);
        $this->verifyCode($staff->phone, $staffCode, 'staff_dashboard')->assertOk()->assertJsonPath('data.status', 'second_factor_required');
    }

    public function test_customer_code_cannot_be_replayed_against_staff_dashboard(): void
    {
        $customer = $this->customer();
        $code = $this->requestCode($customer->phone, 'customer_app');

        $this->verifyCode($customer->phone, $code, 'staff_dashboard')->assertStatus(422);
        $this->assertSame(0, PersonalAccessToken::query()->count());
        $this->assertNull(OtpChallenge::query()->firstOrFail()->consumed_at);
    }

    public function test_the_hash_is_bound_to_the_audience_even_if_the_row_is_altered(): void
    {
        $user = $this->customer();
        $code = $this->requestCode($user->phone);

        // Tampering with the stored audience must not make the code valid for another audience.
        OtpChallenge::query()->update(['audience' => 'staff_dashboard']);
        $user->forceFill(['is_internal' => true])->save();

        $this->verifyCode($user->phone, $code, 'staff_dashboard')->assertStatus(422);
    }

    public function test_non_issuable_audiences_are_refused_with_a_clear_code(): void
    {
        $user = $this->customer();

        foreach (['driver_app', 'broker_app', 'transport_portal', 'china_partner_portal', 'storage_partner_portal'] as $audience) {
            $this->verifyCode($user->phone, '123456', $audience)
                ->assertStatus(403)->assertJsonPath('code', 'audience_not_available_yet');
        }
    }

    public function test_internal_and_customer_users_cannot_cross_audiences(): void
    {
        $customer = $this->customer();
        $this->postJson('/api/v1/auth/otp/request', ['phone' => $customer->phone, 'audience' => 'staff_dashboard'])->assertOk(); // generic; not eligible: no code is sent

        $this->assertNull($this->sender->lastCode($customer->phone));
        $this->assertSame(0, OtpChallenge::query()->count());
        $this->verifyCode($customer->phone, '123456', 'staff_dashboard')->assertStatus(422);
    }

    public function test_account_suspended_after_code_request_gets_no_token(): void
    {
        $user = $this->customer();
        $code = $this->requestCode($user->phone);
        $user->forceFill(['status' => 'suspended'])->save();

        $this->verifyCode($user->phone, $code)->assertStatus(403)->assertJsonPath('code', 'account_suspended');
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_verify_validates_input(): void
    {
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '+249911111111', 'code' => '12', 'audience' => 'customer_app'])
            ->assertStatus(422)->assertJsonValidationErrors(['code', 'device_name']);
    }

    public function test_verify_is_throttled_per_phone(): void
    {
        config(['portak_auth.throttle.otp_verify_phone' => 3]);
        $user = $this->customer();
        $this->requestCode($user->phone);

        for ($i = 0; $i < 3; $i++) {
            $this->verifyCode($user->phone, '000000');
        }

        $this->verifyCode($user->phone, '000000')->assertStatus(429);
    }
}
