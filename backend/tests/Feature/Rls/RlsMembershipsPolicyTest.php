<?php

declare(strict_types=1);

namespace Tests\Feature\Rls;

use App\Models\User;
use App\Modules\Organizations\Models\Organization;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\InteractsWithRuntimeRole;

/** organization_memberships policies, proven under the restricted runtime role (D3-07). */
final class RlsMembershipsPolicyTest extends AuthzTestCase
{
    use InteractsWithRuntimeRole;

    private Organization $a;

    private Organization $b;

    /** @var array<string, User> */
    private array $u = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requirePostgres();

        $this->a = $this->organization('transport_company', 'active', 'A');
        $this->b = $this->organization('transport_company', 'active', 'B');
        $this->u['owner_a'] = $this->grant(User::factory()->create(), 'transport_owner', $this->a);
        $this->u['dispatcher_a'] = $this->grant(User::factory()->create(), 'transport_dispatcher', $this->a);
        $this->u['owner_b'] = $this->grant(User::factory()->create(), 'transport_owner', $this->b);
        $this->u['staff'] = $this->staff();
        $this->u['customer'] = $this->customer();
        $this->u['plain'] = User::factory()->create();

        $this->useRuntimeRole();
    }

    private function countRows(): int
    {
        return (int) DB::table('organization_memberships')->count();
    }

    /** @return list<int> user ids of the visible rows */
    private function visibleUsers(): array
    {
        $ids = DB::table('organization_memberships')->orderBy('user_id')->pluck('user_id')->map(fn ($i) => (int) $i)->all();

        return $ids;
    }

    private function id(string $key): int
    {
        return (int) $this->u[$key]->id;
    }

    public function test_without_any_setting_nothing_is_visible(): void
    {
        $this->assertSame(0, $this->countRows());
    }

    public function test_a_user_sees_only_their_own_rows(): void
    {
        $this->assertSame([$this->id('owner_a')], $this->withRls(['app.current_user' => (string) $this->id('owner_a')], fn () => $this->visibleUsers()));
        $this->assertSame([$this->id('customer')], $this->withRls(['app.current_user' => (string) $this->id('customer')], fn () => $this->visibleUsers()));
        $this->assertSame([], $this->withRls(['app.current_user' => (string) $this->id('plain')], fn () => $this->visibleUsers()));
    }

    public function test_an_organisation_context_sees_its_members_and_no_platform_customer_or_foreign_rows(): void
    {
        $visible = $this->withRls(['app.current_user' => (string) $this->id('owner_b'), 'app.current_org' => (string) $this->a->id], fn () => $this->visibleUsers());

        // organisation A's two members + the actor's own row (owner_b, organisation B)
        $this->assertEqualsCanonicalizing([$this->id('owner_a'), $this->id('dispatcher_a'), $this->id('owner_b')], $visible);
        $this->assertNotContains($this->id('staff'), $visible);
        $this->assertNotContains($this->id('customer'), $visible);
    }

    public function test_platform_access_sees_everything_but_only_when_on(): void
    {
        $this->assertSame(5, $this->withRls(['app.platform_access' => 'on'], fn () => $this->countRows()), 'five memberships exist (plain has none)');
        $this->assertSame(0, $this->withRls(['app.platform_access' => 'yes'], fn () => $this->countRows()));
    }

    public function test_a_subject_user_exposes_only_that_users_own_rows(): void
    {
        $visible = $this->withRls(['app.current_user' => (string) $this->id('owner_a'), 'app.subject_user' => (string) $this->id('owner_b')], fn () => $this->visibleUsers());

        $this->assertEqualsCanonicalizing([$this->id('owner_a'), $this->id('owner_b')], $visible);
    }

    public function test_nobody_can_write_their_own_membership_through_their_own_identity(): void
    {
        $me = (string) $this->id('owner_a');
        $roleId = DB::table('roles')->where('key', 'transport_dispatcher')->value('id');

        $this->withRls(['app.current_user' => $me], function () use ($me, $roleId): void {
            $this->assertDatabaseRefuses(fn () => DB::table('organization_memberships')->insert([
                'user_id' => $me, 'organization_id' => $this->a->id, 'role_id' => $roleId, 'scope' => 'organization', 'status' => 'active',
                'created_at' => now(), 'updated_at' => now(),
            ]), 'self-grant');
            $this->assertSame(0, DB::table('organization_memberships')->where('user_id', $me)->update(['status' => 'suspended']));
            $this->assertSame(0, DB::table('organization_memberships')->where('user_id', $me)->delete());
        });
    }

    public function test_the_subject_exception_is_read_only(): void
    {
        $subject = (string) $this->id('owner_b');

        $this->withRls(['app.current_user' => (string) $this->id('owner_a'), 'app.subject_user' => $subject], function () use ($subject): void {
            $this->assertSame(0, DB::table('organization_memberships')->where('user_id', $subject)->update(['status' => 'suspended']));
            $this->assertSame(0, DB::table('organization_memberships')->where('user_id', $subject)->delete());
        });
    }

    public function test_an_organisation_actor_writes_only_inside_its_own_organisation(): void
    {
        $ctx = ['app.current_user' => (string) $this->id('owner_a'), 'app.current_org' => (string) $this->a->id];
        $accountant = DB::table('roles')->where('key', 'transport_accountant')->value('id');
        $finance = DB::table('roles')->where('key', 'finance')->value('id');
        $plain = $this->id('plain');
        $row = fn (int $org, int $role, string $scope = 'organization') => ['user_id' => $plain, 'organization_id' => $scope === 'platform' ? null : $org, 'role_id' => $role, 'scope' => $scope, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()];

        $this->withRls($ctx, function () use ($row, $accountant, $finance): void {
            $this->assertDatabaseRefuses(fn () => DB::table('organization_memberships')->insert($row($this->b->id, $accountant)), 'foreign organisation');
            $this->assertDatabaseRefuses(fn () => DB::table('organization_memberships')->insert($row(0, $finance, 'platform')), 'platform grant by an organisation actor');

            $this->assertSame(1, DB::table('organization_memberships')->where('user_id', $this->id('dispatcher_a'))->update(['status' => 'suspended']), 'own organisation');
            $this->assertSame(0, DB::table('organization_memberships')->where('user_id', $this->id('owner_b'))->update(['status' => 'suspended']), 'foreign organisation');
            $this->assertSame(0, DB::table('organization_memberships')->where('user_id', $this->id('staff'))->update(['status' => 'suspended']), 'platform row');
            $this->assertSame(0, DB::table('organization_memberships')->where('user_id', $this->id('customer'))->delete(), 'customer row');

            DB::table('organization_memberships')->insert($row($this->a->id, $accountant));
        });
    }

    public function test_platform_access_may_grant_platform_and_organisation_rows(): void
    {
        $finance = DB::table('roles')->where('key', 'finance')->value('id');
        $this->withRls(['app.platform_access' => 'on'], function () use ($finance): void {
            DB::table('organization_memberships')->insert([
                'user_id' => $this->id('plain'), 'organization_id' => null, 'role_id' => $finance, 'scope' => 'platform',
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->assertSame(1, DB::table('organization_memberships')->where('user_id', $this->id('plain'))->count());
        });
    }

    public function test_the_integrity_triggers_still_apply_under_the_runtime_role_and_platform_access(): void
    {
        $this->withRls(['app.platform_access' => 'on'], function (): void {
            DB::table('organization_memberships')->where('user_id', $this->id('dispatcher_a'))
                ->update(['status' => 'revoked', 'revoked_at' => now()]);

            $this->assertDatabaseRefuses(fn () => DB::table('organization_memberships')->where('user_id', $this->id('dispatcher_a'))->update(['status' => 'active', 'revoked_at' => null]), 'revoked is terminal');
        });
    }
}
