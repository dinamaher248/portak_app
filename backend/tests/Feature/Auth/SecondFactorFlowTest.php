<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Auth\Models\AuthChallenge;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

final class SecondFactorFlowTest extends AuthTestCase
{
    public function test_otp_alone_issues_no_token_for_staff_when_a_second_factor_is_required(): void
    {
        $this->bindFakeVerifier();
        $staff = $this->staff();
        $code = $this->requestCode($staff->phone, 'staff_dashboard');

        $response = $this->verifyCode($staff->phone, $code, 'staff_dashboard')
            ->assertOk()
            ->assertJsonPath('data.status', 'second_factor_required')
            ->assertJsonMissingPath('data.token');

        $this->assertSame(0, PersonalAccessToken::query()->count());
        $this->assertSame(43, strlen($response->json('data.auth_challenge.id')));
        $this->assertSame(1, AuthChallenge::query()->where('state', 'pending_second_factor')->count());
    }

    public function test_correct_proof_completes_and_issues_exactly_one_verified_token(): void
    {
        $this->bindFakeVerifier();
        [$id, $proof] = $this->startStaffLogin($this->staff());

        $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => $proof])
            ->assertOk()
            ->assertJsonPath('data.status', 'authenticated')
            ->assertJsonPath('data.abilities', ['audience:staff_dashboard', 'second_factor:verified']);

        $this->assertSame(1, PersonalAccessToken::query()->count());
        $challenge = AuthChallenge::query()->findOrFail($id);
        $this->assertSame('completed', $challenge->state);
        $this->assertNull($challenge->verifier_state, 'server state is cleared on a terminal state');
    }

    public function test_challenge_cannot_be_completed_twice(): void
    {
        $this->bindFakeVerifier();
        [$id, $proof] = $this->startStaffLogin($this->staff());
        $body = ['auth_challenge_id' => $id, 'proof' => $proof];

        $this->postJson('/api/v1/auth/second-factor/verify', $body)->assertOk();
        $this->postJson('/api/v1/auth/second-factor/verify', $body)->assertStatus(410)->assertJsonPath('code', 'auth_challenge_expired');
        $this->assertSame(1, PersonalAccessToken::query()->count());
    }

    public function test_wrong_proof_is_rejected_counts_attempts_and_locks_the_challenge(): void
    {
        $this->bindFakeVerifier();
        [$id, $proof] = $this->startStaffLogin($this->staff());

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => 'wrong'])
                ->assertStatus(422)->assertJsonPath('code', 'second_factor_invalid');
        }

        $challenge = AuthChallenge::query()->findOrFail($id);
        $this->assertSame(5, $challenge->attempts);
        $this->assertSame('failed', $challenge->state);

        $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => $proof])->assertStatus(410);
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_unknown_and_expired_challenges_are_gone(): void
    {
        $this->bindFakeVerifier();
        $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => str_repeat('a', 43), 'proof' => 'x'])->assertStatus(410);

        [$id, $proof] = $this->startStaffLogin($this->staff());
        $this->travel(6)->minutes();

        $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => $proof])->assertStatus(410);
        $this->assertSame('expired', AuthChallenge::query()->findOrFail($id)->state);
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_the_challenge_id_is_not_a_bearer_credential(): void
    {
        $this->bindFakeVerifier();
        [$id] = $this->startStaffLogin($this->staff());

        $this->withToken($id)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_server_state_is_encrypted_at_rest_and_never_exposed(): void
    {
        $this->bindFakeVerifier();
        [$id, $proof] = $this->startStaffLogin($this->staff());

        $raw = (string) DB::table('auth_challenges')->where('id', $id)->value('verifier_state');
        $this->assertNotSame('', $raw);
        $this->assertStringNotContainsString($proof, $raw);
        $this->assertStringNotContainsString('expected', $raw);
        $this->assertArrayNotHasKey('verifier_state', AuthChallenge::query()->findOrFail($id)->toArray());
        $this->assertNeverLogged($proof);
    }

    public function test_responses_never_contain_server_state(): void
    {
        $this->bindFakeVerifier();
        $staff = $this->staff();
        $code = $this->requestCode($staff->phone, 'staff_dashboard');
        $verify = $this->verifyCode($staff->phone, $code, 'staff_dashboard');
        $id = $verify->json('data.auth_challenge.id');
        $proof = $this->expectedProof($id);

        $this->assertStringNotContainsString($proof, (string) $verify->getContent());
        $resend = $this->postJson('/api/v1/auth/second-factor/resend', ['auth_challenge_id' => $id])->assertOk();
        $this->assertStringNotContainsString($this->expectedProof($id), (string) $resend->getContent());
    }

    public function test_client_supplied_state_is_ignored(): void
    {
        $this->bindFakeVerifier();
        [$id] = $this->startStaffLogin($this->staff());

        $this->postJson('/api/v1/auth/second-factor/verify', [
            'auth_challenge_id' => $id,
            'proof' => 'attacker-chosen',
            'expected' => 'attacker-chosen',
            'verifier_state' => ['expected' => 'attacker-chosen'],
            'state' => 'completed',
        ])->assertStatus(422);

        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_undecryptable_state_fails_closed(): void
    {
        $this->bindFakeVerifier();
        [$id] = $this->startStaffLogin($this->staff());
        DB::table('auth_challenges')->where('id', $id)->update(['verifier_state' => 'not-a-valid-ciphertext']);

        $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => 'anything'])->assertStatus(410);

        $this->assertSame('failed', AuthChallenge::query()->findOrFail($id)->state);
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_missing_state_fails_closed(): void
    {
        $this->bindFakeVerifier();
        [$id] = $this->startStaffLogin($this->staff());
        DB::table('auth_challenges')->where('id', $id)->update(['verifier_state' => null]);

        $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => 'x'])->assertStatus(410);

        $this->assertSame('failed', AuthChallenge::query()->findOrFail($id)->state);
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_state_encrypted_with_another_key_fails_closed(): void
    {
        $this->bindFakeVerifier();
        [$id] = $this->startStaffLogin($this->staff());
        $foreign = (new \Illuminate\Encryption\Encrypter(str_repeat('k', 32), 'aes-256-cbc'))->encrypt(json_encode(['expected' => 'x']), false);
        DB::table('auth_challenges')->where('id', $id)->update(['verifier_state' => $foreign]);

        $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => 'x'])->assertStatus(410);
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_a_verifier_exception_is_a_failed_verification_never_a_pass(): void
    {
        $verifier = $this->bindFakeVerifier();
        [$id, $proof] = $this->startStaffLogin($this->staff());
        $verifier->throwOnVerify = true;

        $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => $proof])
            ->assertStatus(422)->assertJsonPath('code', 'second_factor_invalid');

        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_resend_keeps_expiry_and_attempts_and_is_limited(): void
    {
        $this->bindFakeVerifier();
        [$id] = $this->startStaffLogin($this->staff());
        $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => 'wrong'])->assertStatus(422);
        $before = AuthChallenge::query()->findOrFail($id);

        $this->postJson('/api/v1/auth/second-factor/resend', ['auth_challenge_id' => $id])->assertOk();
        $after = AuthChallenge::query()->findOrFail($id);

        $this->assertTrue($before->expires_at->equalTo($after->expires_at), 'resend must not extend expiry');
        $this->assertSame(1, $after->attempts, 'resend must not reset attempts');
        $this->assertSame(1, $after->resends);

        $this->postJson('/api/v1/auth/second-factor/resend', ['auth_challenge_id' => $id])->assertOk();
        $this->postJson('/api/v1/auth/second-factor/resend', ['auth_challenge_id' => $id])->assertOk();
        $this->postJson('/api/v1/auth/second-factor/resend', ['auth_challenge_id' => $id])
            ->assertStatus(429)->assertJsonPath('code', 'resend_limit_reached');
    }

    public function test_resend_respects_the_cooldown(): void
    {
        config(['portak_auth.second_factor.resend_cooldown_seconds' => 30]);
        $this->bindFakeVerifier();
        [$id] = $this->startStaffLogin($this->staff());

        $this->postJson('/api/v1/auth/second-factor/resend', ['auth_challenge_id' => $id])
            ->assertStatus(429)->assertJsonPath('code', 'resend_too_soon');
    }

    public function test_resend_never_revives_a_terminal_challenge(): void
    {
        $this->bindFakeVerifier();
        [$id, $proof] = $this->startStaffLogin($this->staff());

        $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => $proof])->assertOk();
        $this->postJson('/api/v1/auth/second-factor/resend', ['auth_challenge_id' => $id])->assertStatus(410);
        $this->assertSame('completed', AuthChallenge::query()->findOrFail($id)->state);

        [$id2] = $this->startStaffLogin($this->staff(['phone' => '+249922222222']));
        $this->travel(6)->minutes();
        $this->postJson('/api/v1/auth/second-factor/resend', ['auth_challenge_id' => $id2])->assertStatus(410);
        $this->assertSame('expired', AuthChallenge::query()->findOrFail($id2)->state);
        $this->assertNull(AuthChallenge::query()->findOrFail($id2)->verifier_state);
    }

    public function test_user_suspended_during_the_challenge_gets_no_token(): void
    {
        $this->bindFakeVerifier();
        $staff = $this->staff();
        [$id, $proof] = $this->startStaffLogin($staff);
        $staff->forceFill(['status' => 'suspended'])->save();

        $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => $proof])->assertStatus(410);
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_a_failed_otp_leaves_no_pending_challenge(): void
    {
        $this->bindFakeVerifier();
        $staff = $this->staff();
        $this->requestCode($staff->phone, 'staff_dashboard');

        $this->verifyCode($staff->phone, '000000', 'staff_dashboard')->assertStatus(422);
        $this->assertSame(0, AuthChallenge::query()->count());
    }
}
