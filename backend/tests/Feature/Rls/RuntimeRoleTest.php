<?php

declare(strict_types=1);

namespace Tests\Feature\Rls;

use App\Support\Database\DatabaseRoleInspector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsWithRuntimeRole;
use Tests\TestCase;

/** The runtime role is what makes RLS protect anything (D3-03). */
final class RuntimeRoleTest extends TestCase
{
    use InteractsWithRuntimeRole;
    use RefreshDatabase;

    public function test_the_runtime_role_is_neither_superuser_nor_bypassrls_and_therefore_subject_to_rls(): void
    {
        $this->useRuntimeRole();

        $role = app(DatabaseRoleInspector::class)->inspect();

        $this->assertSame($this->runtimeRole(), $role['name']);
        $this->assertFalse($role['superuser']);
        $this->assertFalse($role['bypass_rls']);
        $this->assertTrue(app(DatabaseRoleInspector::class)->isSubjectToRls());
    }

    public function test_the_runtime_role_cannot_create_tables_disable_rls_or_alter_roles(): void
    {
        $this->asOwner(fn () => DB::unprepared('create table rls_priv_probe (id int)'));
        $this->useRuntimeRole();

        $this->assertDatabaseRefuses(fn () => DB::unprepared('create table rls_new_table (id int)'), 'DDL must be refused');
        $this->assertDatabaseRefuses(fn () => DB::unprepared('alter table rls_priv_probe disable row level security'), 'disabling RLS needs ownership');
        $this->assertDatabaseRefuses(fn () => DB::unprepared('alter table rls_priv_probe force row level security'));
        $this->assertDatabaseRefuses(fn () => DB::unprepared('drop table rls_priv_probe'));
        $this->assertDatabaseRefuses(fn () => DB::unprepared('alter role "'.$this->runtimeRole().'" bypassrls'));
        $this->assertDatabaseRefuses(fn () => DB::unprepared('create role rls_escalation'));
    }

    public function test_readiness_fails_outside_local_when_the_connection_bypasses_rls_and_passes_for_the_runtime_role(): void
    {
        $this->requirePostgres();
        $inspector = app(DatabaseRoleInspector::class);
        if ($inspector->isSubjectToRls() !== false) {
            $this->markTestSkipped('The test user itself is subject to RLS; this check needs a superuser/BYPASSRLS test user.');
        }

        $this->app['env'] = 'production';

        $this->getJson('/api/v1/health/ready')->assertStatus(503)->assertJsonPath('data.checks.database_role.status', 'error');

        $this->useRuntimeRole();
        $this->getJson('/api/v1/health/ready')->assertOk()->assertJsonPath('data.checks.database_role.status', 'ok');
    }

    public function test_readiness_does_not_check_the_role_in_local_and_testing(): void
    {
        $this->requirePostgres();

        $response = $this->getJson('/api/v1/health/ready')->assertOk();
        $this->assertArrayNotHasKey('database_role', $response->json('data.checks'));
    }

    public function test_the_check_can_be_forced_on_or_off_by_configuration(): void
    {
        $this->requirePostgres();
        if (app(DatabaseRoleInspector::class)->isSubjectToRls() !== false) {
            $this->markTestSkipped('Needs a superuser/BYPASSRLS test user.');
        }

        config(['portak_database.require_restricted_role' => true]);
        $this->getJson('/api/v1/health/ready')->assertStatus(503);

        $this->app['env'] = 'production';
        config(['portak_database.require_restricted_role' => false]);
        $this->getJson('/api/v1/health/ready')->assertOk();
    }
}
