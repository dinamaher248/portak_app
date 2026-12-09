<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Auth\Models\OtpChallenge;

final class OtpRequestTest extends AuthTestCase
{
    public function test_known_customer_gets_a_code_and_a_generic_response(): void
    {
        $user = $this->customer();

        $this->postJson('/api/v1/auth/otp/request', ['phone' => $user->phone, 'audience' => 'customer_app'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', null);

        $this->assertCount(1, $this->sender->sent);
        $this->assertSame(1, OtpChallenge::query()->where('audience', 'customer_app')->count());
    }

    public function test_response_is_identical_for_unknown_suspended_wrong_audience_and_non_issuable(): void
    {
        $customer = $this->customer();
        $suspended = $this->customer(['status' => 'suspended']);

        $cases = [
            ['phone' => $customer->phone, 'audience' => 'customer_app'],
            ['phone' => '+249911111111', 'audience' => 'customer_app'],      // unknown
            ['phone' => $suspended->phone, 'audience' => 'customer_app'],    // suspended
            ['phone' => $customer->phone, 'audience' => 'staff_dashboard'],  // customer is not internal
            ['phone' => $customer->phone, 'audience' => 'driver_app'],       // not issuable yet
        ];

        $bodies = array_map(fn (array $c) => $this->postJson('/api/v1/auth/otp/request', $c)->assertOk()->json(), $cases);

        foreach ($bodies as $body) {
            $this->assertSame($bodies[0], $body);
        }

        $this->assertCount(1, $this->sender->sent, 'only the eligible request may send a code');
    }

    public function test_the_code_is_stored_hashed_bound_to_the_audience_and_never_returned_or_logged(): void
    {
        $user = $this->customer();
        $response = $this->postJson('/api/v1/auth/otp/request', ['phone' => $user->phone, 'audience' => 'customer_app'])->assertOk();
        $code = $this->sender->lastCode($user->phone);
        $row = OtpChallenge::query()->firstOrFail();

        $this->assertSame('customer_app', $row->audience);
        $this->assertStringNotContainsString($code, (string) $response->getContent());
        $this->assertStringNotContainsString($code, (string) json_encode($row->getAttributes()));
        $this->assertNotSame($code, $row->code_hash);
        $this->assertNeverLogged($code);
    }

    public function test_a_new_request_supersedes_only_the_same_phone_and_audience(): void
    {
        $user = $this->customer();
        $this->requestCode($user->phone);
        $first = OtpChallenge::query()->firstOrFail();
        $this->requestCode($user->phone);

        $this->assertNotNull($first->fresh()->invalidated_at);
        $this->assertSame(1, OtpChallenge::query()->whereNull('invalidated_at')->whereNull('consumed_at')->count());

        // A staff challenge for a different phone is independent.
        $staff = $this->staff();
        $this->requestCode($staff->phone, 'staff_dashboard');
        $this->assertSame(2, OtpChallenge::query()->whereNull('invalidated_at')->whereNull('consumed_at')->count());
    }

    public function test_resend_cooldown_creates_no_second_challenge(): void
    {
        config(['portak_auth.otp.resend_cooldown_seconds' => 60]);
        $user = $this->customer();

        $this->postJson('/api/v1/auth/otp/request', ['phone' => $user->phone, 'audience' => 'customer_app'])->assertOk();
        $this->postJson('/api/v1/auth/otp/request', ['phone' => $user->phone, 'audience' => 'customer_app'])->assertOk();

        $this->assertCount(1, $this->sender->sent);
        $this->assertSame(1, OtpChallenge::query()->count());
    }

    public function test_invalid_input_is_a_validation_error(): void
    {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '0911', 'audience' => 'nope'])
            ->assertStatus(422)->assertJsonValidationErrors(['phone', 'audience']);
    }

    public function test_request_is_throttled_per_phone(): void
    {
        config(['portak_auth.throttle.otp_request_phone' => 2]);
        $user = User::factory()->create();

        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/v1/auth/otp/request', ['phone' => $user->phone, 'audience' => 'customer_app'])->assertOk();
        }

        $this->postJson('/api/v1/auth/otp/request', ['phone' => $user->phone, 'audience' => 'customer_app'])->assertStatus(429);
    }
}
