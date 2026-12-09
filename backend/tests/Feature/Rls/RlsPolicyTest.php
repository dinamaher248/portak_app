<?php

declare(strict_types=1);

namespace Tests\Feature\Rls;

use App\Support\Database\TenantRls;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\Support\InteractsWithRuntimeRole;
use Tests\TestCase;

/** The policy toolkit, proven under the restricted runtime role on throw-away tables (PostgreSQL only). */
final class RlsPolicyTest extends TestCase
{
    use InteractsWithRuntimeRole;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requirePostgres();

        foreach (['rls_org_items' => 'organization_id', 'rls_user_items' => 'owner_user_id'] as $table => $column) {
            Schema::create($table, function (Blueprint $t) use ($column): void {
                $t->id();
                $t->unsignedBigInteger($column);
                $t->string('name');
            });
        }
        Schema::create('rls_both_items', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->unsignedBigInteger('owner_user_id');
            $t->string('name');
        });

        TenantRls::organizationOwned('rls_org_items');
        TenantRls::userOwned('rls_user_items');
        TenantRls::organizationOrUserOwned('rls_both_items');

        DB::table('rls_org_items')->insert([['organization_id' => 1, 'name' => 'a1'], ['organization_id' => 1, 'name' => 'a2'], ['organization_id' => 2, 'name' => 'b1']]);
        DB::table('rls_user_items')->insert([['owner_user_id' => 10, 'name' => 'u10'], ['owner_user_id' => 11, 'name' => 'u11']]);
        DB::table('rls_both_items')->insert([['organization_id' => 1, 'owner_user_id' => 10, 'name' => 'x'], ['organization_id' => 2, 'owner_user_id' => 11, 'name' => 'y']]);

        $this->useRuntimeRole();
    }

    private function names(string $table): array
    {
        return DB::table($table)->orderBy('id')->pluck('name')->all();
    }

    public function test_without_any_setting_no_row_is_visible_or_writable(): void
    {
        $this->assertSame([], $this->names('rls_org_items'));
        $this->assertSame([], $this->names('rls_user_items'));
        $this->assertSame([], $this->names('rls_both_items'));
        $this->assertDatabaseRefuses(fn () => DB::table('rls_org_items')->insert(['organization_id' => 1, 'name' => 'nope']));
    }

    public function test_an_empty_or_unrelated_setting_is_fail_closed(): void
    {
        $this->assertSame([], $this->withRls(['app.current_org' => ''], fn () => $this->names('rls_org_items')));
        $this->assertSame([], $this->withRls(['app.current_org' => '99'], fn () => $this->names('rls_org_items')));
        $this->assertSame([], $this->withRls(['app.current_user' => '99'], fn () => $this->names('rls_user_items')));
    }

    public function test_organisation_rows_are_isolated_in_both_directions(): void
    {
        $this->assertSame(['a1', 'a2'], $this->withRls(['app.current_org' => '1'], fn () => $this->names('rls_org_items')));
        $this->assertSame(['b1'], $this->withRls(['app.current_org' => '2'], fn () => $this->names('rls_org_items')));
    }

    public function test_with_check_refuses_writes_into_another_organisation_and_foreign_rows_are_untouchable(): void
    {
        $this->withRls(['app.current_org' => '1'], function (): void {
            $this->assertDatabaseRefuses(fn () => DB::table('rls_org_items')->insert(['organization_id' => 2, 'name' => 'evil']));
            $this->assertDatabaseRefuses(fn () => DB::table('rls_org_items')->where('name', 'a1')->update(['organization_id' => 2]), 'moving a row to another tenant');

            $this->assertSame(0, DB::table('rls_org_items')->where('organization_id', 2)->update(['name' => 'hijacked']), 'foreign rows are invisible to UPDATE');
            $this->assertSame(0, DB::table('rls_org_items')->where('organization_id', 2)->delete(), 'foreign rows are invisible to DELETE');
            $this->assertSame(1, DB::table('rls_org_items')->where('name', 'a1')->update(['name' => 'a1-renamed']));
            DB::table('rls_org_items')->insert(['organization_id' => 1, 'name' => 'a3']);
        });

        $this->assertSame(['b1'], $this->withRls(['app.current_org' => '2'], fn () => $this->names('rls_org_items')), 'the other tenant is unchanged');
    }

    public function test_platform_access_sees_and_writes_every_organisation_but_only_when_on(): void
    {
        $this->assertSame(['a1', 'a2', 'b1'], $this->withRls(['app.platform_access' => 'on'], fn () => $this->names('rls_org_items')));
        $this->assertSame([], $this->withRls(['app.platform_access' => 'off'], fn () => $this->names('rls_org_items')));
        $this->assertSame([], $this->withRls(['app.platform_access' => 'ON '], fn () => $this->names('rls_org_items')), 'exact match only');
        $this->assertSame([], $this->withRls(['app.platform_access' => 'true'], fn () => $this->names('rls_org_items')));
        $this->withRls(['app.platform_access' => 'on'], fn () => DB::table('rls_org_items')->insert(['organization_id' => 3, 'name' => 'c1']));
    }

    public function test_user_owned_rows_follow_the_authenticated_user(): void
    {
        $this->assertSame(['u10'], $this->withRls(['app.current_user' => '10'], fn () => $this->names('rls_user_items')));
        $this->assertSame(['u11'], $this->withRls(['app.current_user' => '11'], fn () => $this->names('rls_user_items')));
        $this->withRls(['app.current_user' => '10'], function (): void {
            $this->assertDatabaseRefuses(fn () => DB::table('rls_user_items')->insert(['owner_user_id' => 11, 'name' => 'forged']));
        });
        $this->assertSame(['u10', 'u11'], $this->withRls(['app.platform_access' => 'on'], fn () => $this->names('rls_user_items')));
    }

    public function test_shared_rows_are_visible_to_the_owning_customer_and_the_handling_organisation_only(): void
    {
        $this->assertSame(['x'], $this->withRls(['app.current_org' => '1'], fn () => $this->names('rls_both_items')));
        $this->assertSame(['x'], $this->withRls(['app.current_user' => '10'], fn () => $this->names('rls_both_items')));
        $this->assertSame(['y'], $this->withRls(['app.current_org' => '2', 'app.current_user' => '99'], fn () => $this->names('rls_both_items')));
        $this->assertSame([], $this->withRls(['app.current_org' => '3', 'app.current_user' => '99'], fn () => $this->names('rls_both_items')));
    }

    public function test_settings_do_not_survive_the_callback(): void
    {
        $this->withRls(['app.current_org' => '1'], fn () => $this->names('rls_org_items'));

        $this->assertSame([], $this->names('rls_org_items'));
    }

    public function test_a_platform_flag_can_be_disabled_per_table(): void
    {
        $this->asOwner(fn () => TenantRls::organizationOwned('rls_org_items', 'organization_id', platformAccess: false));

        $this->assertSame([], $this->withRls(['app.platform_access' => 'on'], fn () => $this->names('rls_org_items')));
        $this->assertSame(['a1', 'a2'], $this->withRls(['app.current_org' => '1'], fn () => $this->names('rls_org_items')));
    }

    public function test_rls_is_enabled_forced_and_the_helper_is_re_runnable_and_reversible(): void
    {
        $this->asOwner(function (): void {
            TenantRls::organizationOwned('rls_org_items');
            TenantRls::organizationOwned('rls_org_items');
            TenantRls::organizationOwned('rls_org_items');

            $state = DB::selectOne("select relrowsecurity as e, relforcerowsecurity as f, (select count(*) from pg_policy where polrelid = c.oid) as n from pg_class c where relname = 'rls_org_items'");
            $this->assertTrue($state->e);
            $this->assertTrue($state->f);
            $this->assertSame(1, (int) $state->n, 're-running leaves exactly one policy');

            TenantRls::disable('rls_org_items');
            $state = DB::selectOne("select relrowsecurity as e, relforcerowsecurity as f, (select count(*) from pg_policy where polrelid = c.oid) as n from pg_class c where relname = 'rls_org_items'");
            $this->assertFalse($state->e);
            $this->assertFalse($state->f);
            $this->assertSame(0, (int) $state->n);
        });
    }

    public function test_custom_policies_replace_the_previous_set_exactly(): void
    {
        $this->asOwner(function (): void {
            TenantRls::custom('rls_org_items', [
                'read_all' => ['SELECT', 'true', null],
                'write_org' => ['INSERT', null, TenantRls::orgExpr('organization_id')],
            ]);
            $names = array_map(fn ($r) => $r->policyname, DB::select("select policyname from pg_policies where tablename = 'rls_org_items' order by 1"));
            $this->assertSame(['read_all', 'write_org'], $names);
        });

        $this->assertSame(['a1', 'a2', 'b1'], $this->names('rls_org_items'));
    }

    public function test_identifiers_are_validated(): void
    {
        $this->asOwner(function (): void {
            $this->expectException(InvalidArgumentException::class);
            TenantRls::organizationOwned('rls_org_items; drop table users');
        });
    }

    public function test_the_application_scope_is_not_the_only_barrier(): void
    {
        // Eloquent WITHOUT any global scope still only sees the acting organisation: RLS is the second barrier.
        $this->asOwner(function (): void {
            Schema::create('rls_model_items', function (Blueprint $t): void {
                $t->id();
                $t->unsignedBigInteger('organization_id');
                $t->string('name');
            });
            TenantRls::organizationOwned('rls_model_items');
            DB::table('rls_model_items')->insert([['organization_id' => 1, 'name' => 'm1'], ['organization_id' => 2, 'name' => 'm2']]);
            DB::unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON rls_model_items TO "'.$this->runtimeRole().'"');
        });

        $model = new class extends \Illuminate\Database\Eloquent\Model {
            protected $table = 'rls_model_items';

            public $timestamps = false;
        };

        $names = $this->withRls(['app.current_org' => '2'], fn () => $model->newQueryWithoutScopes()->pluck('name')->all());

        $this->assertSame(['m2'], $names);
    }
}
