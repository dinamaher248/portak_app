<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Auth\Models\AuthChallenge;
use Laravel\Sanctum\PersonalAccessToken;

final class SecondFactorPolicyTest extends AuthTestCase
{
    public function test_customers_never_need_a_second_factor(): void
    {
        $user = $this->customer();
        $this->verifyCode($user->phone, $this->requestCode($user->phone))
            ->assertOk()->assertJsonPath('data.abilities.1', 'second_factor:not_required');
    }

    public function test_staff_without_any_registered_verifier_fail_closed(): void
    {
        $staff = $this->staff();
        $code = $this->requestCode($staff->phone, 'staff_dashboard');

        $this->verifyCode($staff->phone, $code, 'staff_dashboard')
            ->assertStatus(403)->assertJsonPath('code', 'second_factor_not_configured');

        $this->assertSame(0, PersonalAccessToken::query()->count());
        $this->assertSame(0, AuthChallenge::query()->count());
    }

    public function test_staff_with_an_unavailable_verifier_fail_closed(): void
    {
        $verifier = $this->bindFakeVerifier();
        $verifier->available = false;
        $staff = $this->staff();
        $code = $this->requestCode($staff->phone, 'staff_dashboard');

        $this->verifyCode($staff->phone, $code, 'staff_dashboard')->assertStatus(403)->assertJsonPath('code', 'second_factor_not_configured');
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_development_bypass_in_testing_issues_a_marked_token_and_an_audit_event(): void
    {
        config(['portak_auth.second_factor.staff_mode' => 'disabled']);
        $staff = $this->staff();
        $code = $this->requestCode($staff->phone, 'staff_dashboard');

        $this->verifyCode($staff->phone, $code, 'staff_dashboard')
            ->assertOk()
            ->assertJsonPath('data.status', 'authenticated')
            ->assertJsonPath('data.abilities', ['audience:staff_dashboard', 'second_factor:bypassed']);

        $this->assertTrue($this->events->has('login.succeeded_second_factor_bypassed'));
    }

    /** @return array<string, array{string}> */
    public static function nonDevelopmentEnvironments(): array
    {
        return ['production' => ['production'], 'staging' => ['staging']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('nonDevelopmentEnvironments')]
    public function test_the_bypass_is_ignored_outside_local_and_testing(string $environment): void
    {
        $this->app['env'] = $environment;
        config(['portak_auth.second_factor.staff_mode' => 'disabled']);

        $staff = $this->staff();
        $code = $this->requestCode($staff->phone, 'staff_dashboard');

        $this->verifyCode($staff->phone, $code, 'staff_dashboard')
            ->assertStatus(403)->assertJsonPath('code', 'second_factor_not_configured');

        $this->assertSame(0, PersonalAccessToken::query()->count());
        $this->assertFalse($this->events->has('login.succeeded_second_factor_bypassed'));
    }

    public function test_the_bypass_does_not_apply_when_a_verifier_exists_and_mode_is_required(): void
    {
        $this->bindFakeVerifier();
        $staff = $this->staff();
        $code = $this->requestCode($staff->phone, 'staff_dashboard');

        $this->verifyCode($staff->phone, $code, 'staff_dashboard')->assertJsonPath('data.status', 'second_factor_required');
    }
}
