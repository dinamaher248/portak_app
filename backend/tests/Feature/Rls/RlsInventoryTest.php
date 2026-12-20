<?php

declare(strict_types=1);

namespace Tests\Feature\Rls;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Step 10 (F-02): the set of tables WITHOUT row-level security is an explicit, reviewed list. A new table must either get
 * RLS (docs/03) or be added here with its reason, so "forgot RLS" can never be silent. RlsCoverageTest guards tables that carry
 * a tenant column; this guards everything else.
 */
final class RlsInventoryTest extends TestCase
{
    /** table => why the second wall does not apply (the application layer is the only guard for these). */
    private const WITHOUT_RLS = [
        // Global reference and configuration: no tenant owner; read by everyone, written only by staff routes.
        'countries' => 'reference', 'currencies' => 'reference', 'services' => 'catalogue', 'service_entry_paths' => 'catalogue',
        'service_form_bindings' => 'catalogue', 'form_definitions' => 'catalogue', 'form_versions' => 'catalogue', 'form_sections' => 'catalogue',
        'form_fields' => 'catalogue', 'form_field_options' => 'catalogue', 'form_conditions' => 'catalogue', 'form_file_requirements' => 'catalogue',
        'fee_rules' => 'pricing configuration (staff only)', 'transport_settings' => 'platform configuration',
        'permissions' => 'authorization catalogue', 'roles' => 'authorization catalogue', 'permission_role' => 'authorization catalogue',
        // Identity and credentials: looked up BEFORE a tenant context exists (sign-in), so RLS cannot key on a session yet (O85).
        'users' => 'identity (sign-in lookup)', 'organizations' => 'identity (membership resolution)',
        'personal_access_tokens' => 'sanctum', 'otp_challenges' => 'sign-in', 'auth_challenges' => 'sign-in', 'password_reset_tokens' => 'framework', 'sessions' => 'framework',
        // Operational heartbeat written by the scheduler process (Step 10); no tenant data.
        'scheduled_task_runs' => 'scheduler heartbeat',
        // Framework infrastructure.
        'cache' => 'framework', 'cache_locks' => 'framework', 'jobs' => 'framework', 'job_batches' => 'framework', 'failed_jobs' => 'framework', 'migrations' => 'framework',
    ];

    public function test_every_table_without_rls_is_on_the_reviewed_list(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row-level security exists only on PostgreSQL.');
        }

        $rows = DB::select("select c.relname as name, c.relrowsecurity as rls, c.relforcerowsecurity as forced from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = 'public' and c.relkind = 'r'");
        $unprotected = [];
        $notForced = [];
        foreach ($rows as $r) {
            if (! $r->rls) {
                $unprotected[] = $r->name;
            } elseif (! $r->forced) {
                $notForced[] = $r->name;
            }
        }

        $this->assertSame([], $notForced, 'RLS enabled but not FORCEd: the table owner would bypass it.');
        $this->assertSame([], array_values(array_diff($unprotected, array_keys(self::WITHOUT_RLS))), 'New table without RLS: add RLS (docs/03) or list it here with a reason.');
        $this->assertSame([], array_values(array_diff(array_keys(self::WITHOUT_RLS), array_column($rows, 'name'))), 'Stale entry: the table no longer exists.');
    }
}
