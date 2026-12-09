<?php

declare(strict_types=1);

namespace Tests\Feature\Authz;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** PostgreSQL only: the constraints and triggers are the last line of defence behind the services. */
final class DatabaseConstraintsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Constraint and trigger tests need PostgreSQL.');
        }
    }

    /** Runs the statement inside a savepoint; the database must reject it. */
    private function assertRejected(callable $fn, string $why): void
    {
        try {
            DB::transaction($fn);
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail("Database accepted: $why");
    }

    private function org(string $type = 'transport_company', string $status = 'active'): int
    {
        return (int) DB::table('organizations')->insertGetId(['type' => $type, 'name' => 'O', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function role(string $key): object
    {
        return DB::table('roles')->where('key', $key)->firstOrFail();
    }

    private function user(): int
    {
        return (int) User::factory()->create()->id;
    }

    /** @return array<string, mixed> */
    private function membership(int $user, string $roleKey, ?int $org, string $status = 'active'): array
    {
        $role = $this->role($roleKey);

        return [
            'user_id' => $user, 'organization_id' => $org, 'role_id' => $role->id, 'scope' => $role->scope, 'status' => $status,
            'revoked_at' => $status === 'revoked' ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ];
    }

    public function test_organization_rules(): void
    {
        $this->assertRejected(fn () => $this->org('storage_partner'), 'unconfirmed type');
        $this->assertRejected(fn () => $this->org('transport_company', 'weird'), 'unknown status');

        $id = $this->org();
        $this->assertRejected(fn () => DB::table('organizations')->where('id', $id)->update(['type' => 'china_partner']), 'type change');

        DB::table('organizations')->where('id', $id)->update(['status' => 'closed']);
        $this->assertRejected(fn () => DB::table('organizations')->where('id', $id)->update(['status' => 'active']), 'reopening a closed organisation');
    }

    public function test_role_and_permission_rules(): void
    {
        $this->assertRejected(fn () => DB::table('roles')->insert(['key' => 'x', 'scope' => 'organization', 'organization_type' => null]), 'org role without type');
        $this->assertRejected(fn () => DB::table('roles')->insert(['key' => 'y', 'scope' => 'platform', 'organization_type' => 'customs_office']), 'platform role with type');
        $this->assertRejected(fn () => DB::table('roles')->insert(['key' => 'z', 'scope' => 'galaxy', 'organization_type' => null]), 'unknown scope');

        $protected = DB::table('permissions')->where('is_protected', true)->value('id');
        $orgRole = $this->role('transport_owner')->id;
        $this->assertRejected(fn () => DB::table('permission_role')->insert(['role_id' => $orgRole, 'permission_id' => $protected]), 'protected permission on an organisation role');
    }

    public function test_membership_shape_constraints(): void
    {
        $u = $this->user();
        $transport = $this->org('transport_company');
        $partner = $this->org('china_partner');

        $this->assertRejected(fn () => DB::table('organization_memberships')->insert($this->membership($u, 'transport_owner', null)), 'organisation role without organisation');
        $this->assertRejected(fn () => DB::table('organization_memberships')->insert($this->membership($u, 'customer', $transport)), 'customer role with organisation');
        $this->assertRejected(fn () => DB::table('organization_memberships')->insert($this->membership($u, 'transport_owner', $partner)), 'role/organisation type mismatch');
        $this->assertRejected(fn () => DB::table('organization_memberships')->insert(['scope' => 'platform'] + $this->membership($u, 'transport_owner', $transport)), 'scope not matching the role (composite FK)');
        $this->assertRejected(fn () => DB::table('organization_memberships')->insert(['status' => 'bogus'] + $this->membership($u, 'customer', null)), 'unknown status');
        $this->assertRejected(fn () => DB::table('organization_memberships')->insert(['revoked_at' => now()] + $this->membership($u, 'customer', null)), 'revoked_at without revoked status');

        DB::table('organization_memberships')->insert($this->membership($u, 'transport_owner', $transport));
        $this->assertSame(1, DB::table('organization_memberships')->count());
    }

    public function test_one_live_membership_per_user_organisation_and_role_including_null_organisation(): void
    {
        $u = $this->user();
        $org = $this->org();

        DB::table('organization_memberships')->insert($this->membership($u, 'transport_owner', $org));
        $this->assertRejected(fn () => DB::table('organization_memberships')->insert($this->membership($u, 'transport_owner', $org, 'suspended')), 'duplicate live row');

        DB::table('organization_memberships')->insert($this->membership($u, 'operations', null));
        $this->assertRejected(fn () => DB::table('organization_memberships')->insert($this->membership($u, 'operations', null)), 'duplicate live platform row (NULL organisation)');

        // A revoked row does not block a new live one, and many revoked rows may coexist.
        DB::table('organization_memberships')->insert($this->membership($u, 'finance', null, 'revoked'));
        DB::table('organization_memberships')->insert($this->membership($u, 'finance', null, 'revoked'));
        DB::table('organization_memberships')->insert($this->membership($u, 'finance', null));
        $this->assertSame(3, DB::table('organization_memberships')->where('role_id', $this->role('finance')->id)->count());
    }

    public function test_revoked_is_terminal(): void
    {
        $u = $this->user();
        DB::table('organization_memberships')->insert($this->membership($u, 'customer', null, 'revoked'));
        $id = DB::table('organization_memberships')->value('id');

        $this->assertRejected(fn () => DB::table('organization_memberships')->where('id', $id)->update(['status' => 'active', 'revoked_at' => null]), 're-activating a revoked membership');
        $this->assertRejected(fn () => DB::table('organization_memberships')->where('id', $id)->update(['user_id' => $this->user()]), 'changing the user of a revoked membership');
    }

    public function test_users_and_organisations_with_memberships_cannot_be_deleted(): void
    {
        $u = $this->user();
        $org = $this->org();
        DB::table('organization_memberships')->insert($this->membership($u, 'transport_owner', $org));

        $this->assertRejected(fn () => DB::table('organizations')->where('id', $org)->delete(), 'deleting an organisation with members');
        $this->assertRejected(fn () => DB::table('users')->where('id', $u)->delete(), 'deleting a user with memberships');
    }
}
