<?php

declare(strict_types=1);

namespace Tests\Feature\Authz;

use App\Models\User;
use App\Modules\Organizations\Models\OrganizationMembership;
use Laravel\Sanctum\PersonalAccessToken;

final class BootstrapSuperAdminCommandTest extends AuthzTestCase
{
    public function test_it_creates_the_first_super_admin_without_issuing_any_token(): void
    {
        $this->artisan('portak:bootstrap-super-admin', ['phone' => '+249911000001', '--name' => 'Root'])
            ->expectsOutputToContain('Sign in with phone + OTP')->assertExitCode(0);

        $user = User::query()->where('phone', '+249911000001')->firstOrFail();
        $this->assertSame(1, OrganizationMembership::query()->where('user_id', $user->id)->where('scope', 'platform')->where('status', 'active')->count());
        $this->assertNull(OrganizationMembership::query()->where('user_id', $user->id)->value('granted_by'));
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_it_can_set_an_optional_email_and_never_prints_it(): void
    {
        $this->artisan('portak:bootstrap-super-admin', ['phone' => '+249911000020', '--email' => 'Root@Example.com'])
            ->doesntExpectOutputToContain('root@example.com')->assertExitCode(0);
        $this->assertSame('root@example.com', User::query()->where('phone', '+249911000020')->value('email'));

        $this->artisan('portak:bootstrap-super-admin', ['phone' => '+249911000020', '--email' => 'other@example.com', '--allow-additional' => true])->assertExitCode(1);
        $this->artisan('portak:bootstrap-super-admin', ['phone' => '+249911000021', '--email' => 'root@example.com', '--allow-additional' => true])->assertExitCode(1);
        $this->artisan('portak:bootstrap-super-admin', ['phone' => '+249911000022', '--email' => 'bad', '--allow-additional' => true])->assertExitCode(1);
        $this->assertNull(User::query()->where('phone', '+249911000021')->first());
    }

    public function test_the_output_masks_the_phone_number(): void
    {
        $this->artisan('portak:bootstrap-super-admin', ['phone' => '+249911000002'])->doesntExpectOutputToContain('+249911000002')->assertExitCode(0);
    }

    public function test_it_refuses_a_second_super_admin_unless_explicitly_allowed(): void
    {
        $this->artisan('portak:bootstrap-super-admin', ['phone' => '+249911000003'])->assertExitCode(0);
        $this->artisan('portak:bootstrap-super-admin', ['phone' => '+249911000004'])->assertExitCode(1);
        $this->assertNull(User::query()->where('phone', '+249911000004')->first());

        $this->artisan('portak:bootstrap-super-admin', ['phone' => '+249911000004', '--allow-additional' => true])->assertExitCode(0);
    }

    public function test_it_is_idempotent_for_the_same_user_and_rejects_bad_input_and_inactive_users(): void
    {
        $this->artisan('portak:bootstrap-super-admin', ['phone' => '+249911000005'])->assertExitCode(0);
        $this->artisan('portak:bootstrap-super-admin', ['phone' => '+249911000005', '--allow-additional' => true])->expectsOutputToContain('already')->assertExitCode(0);
        $this->assertSame(1, OrganizationMembership::query()->count());

        $this->artisan('portak:bootstrap-super-admin', ['phone' => '0911'])->assertExitCode(1);

        User::factory()->suspended()->create(['phone' => '+249911000006']);
        $this->artisan('portak:bootstrap-super-admin', ['phone' => '+249911000006', '--allow-additional' => true])->assertExitCode(1);
    }

    public function test_sync_roles_is_idempotent(): void
    {
        $before = \App\Modules\Roles\Models\Role::query()->count();
        $this->artisan('portak:sync-roles')->assertExitCode(0);
        $this->artisan('portak:sync-roles')->assertExitCode(0);
        $this->assertSame($before, \App\Modules\Roles\Models\Role::query()->count());
    }
}
