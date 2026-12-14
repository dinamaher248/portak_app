<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Auth\Models\AuthChallenge;
use Laravel\Sanctum\PersonalAccessToken;

final class SessionTest extends AuthTestCase
{
    public function test_me_returns_the_user_audience_and_assurance_without_sensitive_fields(): void
    {
        $user = $this->customer();
        $token = $this->loginCustomer($user);

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.phone', $user->phone)
            ->assertJsonPath('data.audience', 'customer_app')
            ->assertJsonPath('data.second_factor', 'not_required')
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token');
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = $this->customer();
        $first = $this->loginCustomer($user);
        $second = $this->loginCustomer($user);

        $this->withToken($first)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertSame(1, PersonalAccessToken::query()->count());

        $this->app['auth']->forgetGuards();
        $this->withToken($first)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->withToken($second)->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_devices_lists_own_tokens_and_marks_the_current_one(): void
    {
        $user = $this->customer();
        $code = $this->requestCode($user->phone);
        $this->verifyCode($user->phone, $code, 'customer_app', 'Phone A')->assertOk();
        $code = $this->requestCode($user->phone);
        $token = (string) $this->verifyCode($user->phone, $code, 'customer_app', 'Phone B')->json('data.token');

        $response = $this->withToken($token)->getJson('/api/v1/auth/devices')->assertOk();

        $this->assertCount(2, $response->json('data'));
        $current = collect($response->json('data'))->firstWhere('current', true);
        $this->assertSame('Phone B', $current['name']);
        $this->assertStringNotContainsString($token, (string) $response->getContent());
        $this->assertArrayNotHasKey('token', $current);
    }

    public function test_a_user_can_revoke_their_own_device_and_not_anyone_elses(): void
    {
        $alice = $this->customer();
        $bob = $this->customer();
        $aliceToken = $this->loginCustomer($alice);
        $this->loginCustomer($bob);
        $bobTokenId = $bob->tokens()->firstOrFail()->getKey();
        $aliceOther = $alice->createToken('old', ['audience:customer_app', 'second_factor:not_required'])->accessToken;

        $this->withToken($aliceToken)->deleteJson('/api/v1/auth/devices/'.$bobTokenId)->assertStatus(404);
        $this->assertSame(1, $bob->tokens()->count());

        $this->withToken($aliceToken)->deleteJson('/api/v1/auth/devices/'.$aliceOther->getKey())->assertOk();
        $this->assertSame(1, $alice->tokens()->count());
    }

    public function test_responses_never_leak_otp_hashes_codes_or_challenge_state(): void
    {
        $user = $this->customer();
        $code = $this->requestCode($user->phone);
        $response = $this->verifyCode($user->phone, $code)->assertOk();
        $body = (string) $response->getContent();

        foreach (['code_hash', 'verifier_state', 'password', $code] as $needle) {
            $this->assertStringNotContainsString($needle, $body);
        }
        $this->assertSame(0, AuthChallenge::query()->count());
        $this->assertNeverLogged($code, (string) $response->json('data.token'));
    }

    public function test_unauthenticated_errors_use_the_api_envelope(): void
    {
        $this->getJson('/api/v1/auth/me')->assertStatus(401)->assertJsonPath('success', false);
    }
}
