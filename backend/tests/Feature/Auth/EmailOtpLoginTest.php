<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Auth\Models\AuthChallenge;
use App\Modules\Auth\Models\OtpChallenge;
use App\Modules\Roles\Support\AuthzException;
use App\Modules\Users\Services\UserAdminService;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/** Email + OTP as an alternative login identifier. Phone stays the default; the code rules are identical. */
final class EmailOtpLoginTest extends AuthTestCase
{
    private const EMAIL = 'amira@example.com';

    private function customerWithEmail(string $email = self::EMAIL, array $attributes = []): User
    {
        return $this->customer(['email' => $email, 'email_verified_at' => null] + $attributes);
    }

    public function test_an_email_code_is_sent_only_by_email_and_stored_as_a_typed_hashed_challenge(): void
    {
        $user = $this->customerWithEmail();

        $code = $this->requestEmailCode('Amira@Example.COM');

        $this->assertNull($this->sender->lastCode($user->phone), 'no SMS is sent for an email request');
        $row = OtpChallenge::query()->firstOrFail();
        $this->assertSame('email', $row->identifier_type);
        $this->assertSame(self::EMAIL, $row->email);
        $this->assertNull($row->phone);
        $this->assertNotSame($code, $row->code_hash);
        $this->assertSame(64, strlen($row->code_hash));
        $this->assertSame(0, $row->attempts);
        $this->assertSame(300, (int) $row->created_at->diffInSeconds($row->expires_at, true));
    }

    public function test_email_login_issues_exactly_the_audience_and_assurance_abilities_and_verifies_only_the_email(): void
    {
        $user = $this->customerWithEmail();
        $code = $this->requestEmailCode(self::EMAIL);

        $response = $this->verifyEmailCode('AMIRA@example.com', $code)->assertOk();

        $this->assertNotEmpty($response->json('data.token'));
        $token = PersonalAccessToken::query()->firstOrFail();
        $this->assertEqualsCanonicalizing(['audience:customer_app', 'second_factor:not_required'], $token->abilities);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertNull($user->fresh()->phone_verified_at, 'an email login proves nothing about the phone');
    }

    public function test_the_request_response_is_identical_for_known_unknown_suspended_and_ineligible_emails(): void
    {
        $known = $this->customerWithEmail();
        $suspended = $this->customerWithEmail('gone@example.com', ['status' => 'suspended']);
        $plain = User::factory()->create(['email' => 'nomember@example.com']); // no membership

        $bodies = [];
        foreach ([$known->email, 'nobody@example.com', $suspended->email, $plain->email] as $email) {
            $bodies[] = $this->postJson('/api/v1/auth/otp/request', ['email' => $email, 'audience' => 'customer_app'])->assertOk()->json();
        }

        $this->assertCount(1, array_unique(array_map('json_encode', $bodies)));
        $this->assertSame(1, OtpChallenge::query()->count());
        $this->assertCount(1, $this->emailSender->sent);
    }

    public function test_exactly_one_identifier_is_required_and_the_email_must_be_valid(): void
    {
        $this->postJson('/api/v1/auth/otp/request', ['audience' => 'customer_app'])->assertStatus(422)->assertJsonValidationErrors(['phone', 'email']);
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '+249911111111', 'email' => self::EMAIL, 'audience' => 'customer_app'])->assertStatus(422);
        $this->postJson('/api/v1/auth/otp/request', ['email' => 'not-an-email', 'audience' => 'customer_app'])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->postJson('/api/v1/auth/otp/request', ['email' => str_repeat('a', 250).'@x.io', 'audience' => 'customer_app'])->assertStatus(422);
        $this->postJson('/api/v1/auth/otp/verify', ['email' => self::EMAIL, 'phone' => '+249911111111', 'code' => '123456', 'audience' => 'customer_app', 'device_name' => 'x'])->assertStatus(422);
        $this->postJson('/api/v1/auth/otp/verify', ['email' => self::EMAIL, 'code' => '12', 'audience' => 'customer_app', 'device_name' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->assertSame(0, OtpChallenge::query()->count());
    }

    public function test_phone_login_is_unchanged(): void
    {
        $user = $this->customerWithEmail();
        $code = $this->requestCode($user->phone);

        $this->verifyCode($user->phone, $code)->assertOk();
        $this->assertSame('phone', OtpChallenge::query()->firstOrFail()->identifier_type);
        $this->assertNotNull($user->fresh()->phone_verified_at);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_a_phone_code_never_validates_an_email_login_and_vice_versa(): void
    {
        $user = $this->customerWithEmail();
        $phoneCode = $this->requestCode($user->phone);
        $emailCode = $this->requestEmailCode(self::EMAIL);

        // Same user, two independent active challenges. Each code only works on its own channel.
        $this->assertSame(2, OtpChallenge::query()->whereNull('consumed_at')->whereNull('invalidated_at')->count());
        $this->verifyCode($user->phone, $emailCode === $phoneCode ? '000000' : $emailCode)->assertStatus(422);
        $this->verifyEmailCode(self::EMAIL, $phoneCode === $emailCode ? '000000' : $phoneCode)->assertStatus(422);

        $this->verifyEmailCode(self::EMAIL, $emailCode)->assertOk();
        $this->assertNull(OtpChallenge::query()->where('identifier_type', 'phone')->firstOrFail()->consumed_at, 'the phone challenge is untouched');
    }

    public function test_the_hash_binds_the_identifier_type_so_a_moved_row_cannot_verify(): void
    {
        $user = $this->customerWithEmail();
        $code = $this->requestEmailCode(self::EMAIL);

        // Tamper: re-label the row as a phone challenge for the same user (a leaked-database replay attempt).
        DB::table('otp_challenges')->update(['identifier_type' => 'phone', 'phone' => $user->phone, 'email' => null]);

        $this->verifyCode($user->phone, $code)->assertStatus(422);
    }

    public function test_the_email_code_is_bound_to_its_audience_single_use_and_attempt_limited(): void
    {
        $staff = $this->staff(['email' => 'ops@example.com']);
        $this->bindFakeVerifier();
        $code = $this->requestEmailCode('ops@example.com', 'staff_dashboard');

        $this->verifyEmailCode('ops@example.com', $code, 'customer_app')->assertStatus(422); // wrong audience
        $this->assertNull(OtpChallenge::query()->firstOrFail()->consumed_at);

        $wrong = $code === '000000' ? '111111' : '000000';
        foreach (range(1, 5) as $i) {
            $this->verifyEmailCode('ops@example.com', $wrong, 'staff_dashboard');
        }
        $this->verifyEmailCode('ops@example.com', $code, 'staff_dashboard')->assertStatus(422); // locked out: the right code no longer works
        $this->assertNotNull(OtpChallenge::query()->firstOrFail()->invalidated_at);
        $this->assertNotNull($staff);
    }

    public function test_an_email_code_is_single_use(): void
    {
        $this->customerWithEmail();
        $code = $this->requestEmailCode(self::EMAIL);

        $this->verifyEmailCode(self::EMAIL, $code)->assertOk();
        $this->verifyEmailCode(self::EMAIL, $code)->assertStatus(422);
        $this->assertSame(1, PersonalAccessToken::query()->count());
    }

    public function test_the_resend_cooldown_and_supersede_apply_per_email(): void
    {
        $this->customerWithEmail();
        config(['portak_auth.otp.resend_cooldown_seconds' => 60]);

        $this->postJson('/api/v1/auth/otp/request', ['email' => self::EMAIL, 'audience' => 'customer_app'])->assertOk();
        $this->postJson('/api/v1/auth/otp/request', ['email' => 'AMIRA@example.com', 'audience' => 'customer_app'])->assertOk();
        $this->assertSame(1, OtpChallenge::query()->count());
        $this->assertCount(1, $this->emailSender->sent);

        $this->travel(61)->seconds();
        $this->postJson('/api/v1/auth/otp/request', ['email' => self::EMAIL, 'audience' => 'customer_app'])->assertOk();
        $this->assertSame(1, OtpChallenge::query()->whereNull('invalidated_at')->whereNull('consumed_at')->count());
        $this->assertSame(2, OtpChallenge::query()->count());
    }

    public function test_throttle_buckets_are_keyed_by_the_normalised_email(): void
    {
        $this->customerWithEmail();
        config(['portak_auth.throttle.otp_request_phone' => 1]);

        $this->postJson('/api/v1/auth/otp/request', ['email' => self::EMAIL, 'audience' => 'customer_app'])->assertOk();
        $this->postJson('/api/v1/auth/otp/request', ['email' => 'AMIRA@EXAMPLE.COM', 'audience' => 'customer_app'])->assertStatus(429);
        $this->postJson('/api/v1/auth/otp/request', ['email' => 'other@example.com', 'audience' => 'customer_app'])->assertOk(); // another identifier
    }

    public function test_staff_email_login_still_requires_the_second_factor_and_issues_no_token(): void
    {
        $this->bindFakeVerifier();
        $this->staff(['email' => 'ops@example.com']);
        $code = $this->requestEmailCode('ops@example.com', 'staff_dashboard');

        $this->verifyEmailCode('ops@example.com', $code, 'staff_dashboard')
            ->assertOk()->assertJsonPath('data.status', 'second_factor_required');

        $this->assertSame(0, PersonalAccessToken::query()->count());
        $this->assertSame(1, AuthChallenge::query()->count());
    }

    public function test_email_login_follows_membership_eligibility_and_account_status(): void
    {
        $plain = User::factory()->create(['email' => 'nomember@example.com']);
        $this->postJson('/api/v1/auth/otp/request', ['email' => $plain->email, 'audience' => 'customer_app'])->assertOk();
        $this->assertSame(0, OtpChallenge::query()->count());

        $user = $this->customerWithEmail();
        $code = $this->requestEmailCode(self::EMAIL);
        $user->forceFill(['status' => 'suspended'])->save();

        $this->verifyEmailCode(self::EMAIL, $code)->assertStatus(403)->assertJsonPath('code', 'account_suspended');
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_the_fixed_test_code_applies_only_to_configured_test_emails_in_local_or_testing(): void
    {
        $this->customerWithEmail();
        $this->customerWithEmail('other@example.com', ['phone' => '+249900000077']);
        config(['portak_auth.otp.test_emails' => 'Amira@example.com', 'portak_auth.otp.test_code' => '424242']);

        $this->assertSame('424242', $this->requestEmailCode(self::EMAIL));
        $this->assertNotSame('424242', $this->requestEmailCode('other@example.com'), 'an unlisted address gets a random code');

        // Outside local/testing the setting is ignored even for a listed address.
        OtpChallenge::query()->delete();
        $this->app['env'] = 'production';
        $this->postJson('/api/v1/auth/otp/request', ['email' => self::EMAIL, 'audience' => 'customer_app'])->assertOk();
        $this->assertNotSame('424242', $this->emailSender->lastCode(self::EMAIL));
    }

    public function test_the_email_address_and_code_never_appear_in_logs_or_responses(): void
    {
        $this->customerWithEmail();
        $this->logged = [];
        $response = $this->postJson('/api/v1/auth/otp/request', ['email' => self::EMAIL, 'audience' => 'customer_app'])->assertOk();
        $code = (string) $this->emailSender->lastCode(self::EMAIL);
        $verify = $this->verifyEmailCode(self::EMAIL, $code)->assertOk();

        $this->assertNeverLogged($code, self::EMAIL);
        $this->assertStringNotContainsString($code, (string) $response->getContent());
        $this->assertStringNotContainsString($code, (string) $verify->getContent());
        $this->assertNotEmpty($this->events->events, 'events were recorded (masked)');
        $this->assertStringNotContainsString(self::EMAIL, (string) json_encode($this->events->events));
    }

    public function test_staff_created_users_keep_a_unique_case_insensitive_email(): void
    {
        $actor = User::factory()->create();
        $service = app(UserAdminService::class);

        $user = $service->create('+249955000001', 'A', 'en', $actor->id, 'Mixed.Case@Example.com');
        $this->assertSame('mixed.case@example.com', $user->email);

        try {
            $service->create('+249955000002', 'B', 'en', $actor->id, 'MIXED.case@example.COM');
            $this->fail('a duplicate email must be refused');
        } catch (AuthzException $e) {
            $this->assertSame('user_exists', $e->errorCode);
        }
        $this->assertNull(User::query()->where('phone', '+249955000002')->first());
    }

    public function test_a_database_row_cannot_carry_two_identifiers_and_emails_are_unique_ignoring_case(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL constraints');
        }

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('otp_challenges')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'identifier_type' => 'email', 'phone' => '+249911111111', 'email' => 'x@example.com',
            'audience' => 'customer_app', 'purpose' => 'login', 'code_hash' => str_repeat('a', 64), 'expires_at' => now()->addMinute(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_users_email_is_unique_ignoring_case_in_the_database(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL index');
        }

        User::factory()->create(['email' => 'dup@example.com']);
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        DB::table('users')->insert(['name' => 'x', 'email' => 'DUP@example.com', 'phone' => '+249911999999', 'created_at' => now(), 'updated_at' => now()]);
    }
}
