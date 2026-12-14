<?php

declare(strict_types=1);

namespace Tests\Feature\Rls;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsWithRuntimeRole;
use Tests\TestCase;

/** A tenant table without enforced RLS (or an unjustified exemption) fails the build. */
final class RlsCoverageTest extends TestCase
{
    use InteractsWithRuntimeRole;
    use RefreshDatabase;

    /** @return list<string> */
    private function tenantTables(): array
    {
        $columns = (array) config('portak_rls.tenant_columns');
        $in = implode(',', array_fill(0, count($columns), '?'));

        return array_map(
            fn ($r) => $r->table_name,
            DB::select("select distinct c.table_name from information_schema.columns c join information_schema.tables t on t.table_schema = c.table_schema and t.table_name = c.table_name where c.table_schema = current_schema() and t.table_type = 'BASE TABLE' and c.column_name in ({$in}) order by 1", $columns)
        );
    }

    /** @return list<string> */
    private function problems(): array
    {
        $exempt = (array) config('portak_rls.exempt');
        $problems = [];

        foreach ($this->tenantTables() as $table) {
            if (array_key_exists($table, $exempt)) {
                continue;
            }

            $state = DB::selectOne('select c.relrowsecurity as enabled, c.relforcerowsecurity as forced, (select count(*) from pg_policy p where p.polrelid = c.oid) as policies from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = current_schema() and c.relname = ?', [$table]);

            if (! $state->enabled) {
                $problems[] = "{$table}: row level security is not enabled";
            }
            if (! $state->forced) {
                $problems[] = "{$table}: row level security is not FORCED";
            }
            if ((int) $state->policies === 0) {
                $problems[] = "{$table}: no policy (RLS would deny everything)";
            }
        }

        return $problems;
    }

    public function test_every_table_with_a_tenant_column_has_forced_rls_and_a_policy_or_a_written_exemption(): void
    {
        $this->requirePostgres();
        $problems = $this->problems();

        $this->assertSame([], $problems, "Use App\\Support\\Database\\TenantRls in the table's migration, or add a justified entry to config/portak_rls.php.\n".implode("\n", $problems));
    }

    public function test_exemptions_are_not_stale_and_carry_a_reason(): void
    {
        $this->requirePostgres();
        $tenantTables = $this->tenantTables();
        $exempt = (array) config('portak_rls.exempt');

        // An empty list is valid (and the goal); this still counts as a real assertion.
        $this->assertSame([], array_diff(array_keys($exempt), $tenantTables), 'Every exemption must name an existing tenant table.');

        foreach ($exempt as $table => $reason) {
            $this->assertContains($table, $tenantTables, "Stale exemption: {$table} has no tenant column or does not exist.");
            $this->assertGreaterThan(10, strlen((string) $reason), "Exemption for {$table} needs a real reason.");
        }
    }

    public function test_the_guard_detects_an_unprotected_table_and_accepts_it_once_protected(): void
    {
        $this->requirePostgres();
        DB::unprepared('create table rls_unprotected_probe (id bigserial primary key, organization_id bigint not null)');

        $found = array_filter($this->problems(), fn ($p) => str_starts_with($p, 'rls_unprotected_probe:'));
        $this->assertCount(3, $found, 'not enabled, not forced, no policy');

        \App\Support\Database\TenantRls::organizationOwned('rls_unprotected_probe');

        $this->assertSame([], array_values(array_filter($this->problems(), fn ($p) => str_starts_with($p, 'rls_unprotected_probe:'))));
    }
}
