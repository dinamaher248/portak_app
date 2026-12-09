<?php

declare(strict_types=1);

namespace Tests\Feature\Authz;

use App\Models\User;
use App\Modules\Organizations\Models\Organization;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Support\TenantProbeItem;

/** The reusable isolation harness: org B can never see or change org A's rows. */
final class TenantIsolationTest extends AuthzTestCase
{
    /** @return array{0: Organization, 1: string, 2: int, 3: Organization, 4: string, 5: int} */
    private function twoTenants(): array
    {
        $a = $this->organization('transport_company', 'active', 'A');
        $b = $this->organization('transport_company', 'active', 'B');
        $tokenA = $this->loginAs($this->grant(User::factory()->create(), 'transport_owner', $a), 'transport_portal');
        $tokenB = $this->loginAs($this->grant(User::factory()->create(), 'transport_owner', $b), 'transport_portal');

        return [$a, $tokenA, $this->item($a, 'a-1'), $b, $tokenB, $this->item($b, 'b-1')];
    }

    public function test_lists_contain_only_the_acting_organisations_rows(): void
    {
        [, $tokenA, , , $tokenB] = $this->twoTenants();

        $this->getAs($tokenA, '/api/_p/items')->assertOk()->assertExactJson(['a-1']);
        $this->getAs($tokenB, '/api/_p/items')->assertOk()->assertExactJson(['b-1']);
    }

    public function test_foreign_ids_are_404_not_403_for_show_update_and_delete_and_rows_stay_unchanged(): void
    {
        [, , $aItem, , $tokenB] = $this->twoTenants();

        $this->getAs($tokenB, "/api/_p/items/$aItem")->assertStatus(404);
        $this->sendAs($tokenB, 'PUT', "/api/_p/items/$aItem", ['name' => 'hacked'])->assertStatus(404);
        $this->sendAs($tokenB, 'DELETE', "/api/_p/items/$aItem")->assertStatus(404);

        $this->assertSame('a-1', DB::table('tenant_probe_items')->where('id', $aItem)->value('name'));
    }

    public function test_own_rows_can_be_read_and_changed(): void
    {
        [, $tokenA, $aItem] = $this->twoTenants();

        $this->getAs($tokenA, "/api/_p/items/$aItem")->assertOk()->assertJsonPath('name', 'a-1');
        $this->sendAs($tokenA, 'PUT', "/api/_p/items/$aItem", ['name' => 'renamed'])->assertOk();
        $this->assertSame('renamed', DB::table('tenant_probe_items')->where('id', $aItem)->value('name'));
    }

    public function test_the_scope_fails_closed_without_a_context(): void
    {
        $this->organization();

        $this->expectException(LogicException::class);
        TenantProbeItem::query()->get();
    }

    public function test_a_row_can_never_be_created_for_another_organisation_the_acting_one_is_stamped(): void
    {
        [$a, $tokenA, , $b] = $this->twoTenants();

        // Through the API the scope stamps the acting organisation even if the client sends another one.
        $created = $this->sendAs($tokenA, 'POST', '/api/_p/items', ['name' => 'x', 'organization_id' => $b->id])->assertOk();
        $this->assertSame($a->id, $created->json('organization_id'));
    }

    public function test_a_stale_context_from_a_previous_request_is_never_reused(): void
    {
        [, $tokenA, , , $tokenB] = $this->twoTenants();

        $this->getAs($tokenA, '/api/_p/items')->assertOk();
        // A route without the context middleware must not inherit A's context.
        $holder = app(\App\Modules\Roles\Authorization\ActingContextHolder::class);
        $this->assertNull($holder->get());
        $this->getAs($tokenB, '/api/_p/items')->assertOk()->assertExactJson(['b-1']);
    }

    public function test_application_code_never_bypasses_the_organisation_scope_or_adds_a_gate_shortcut(): void
    {
        $offenders = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            if (preg_match('/Gate::before|withoutGlobalScope(s)?\s*\(|Gate::after/', $code) === 1) {
                $offenders[] = $file->getPathname();
            }
        }

        $this->assertSame([], $offenders, 'no Gate::before/after shortcut and no global-scope bypass in application code');
    }
}
