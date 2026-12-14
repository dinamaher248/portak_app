<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Models\User;
use App\Support\Audit\AuditRecorder;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\InteractsWithRuntimeRole;

/** Step 04 / S2: GET /api/v1/admin/audit-logs (D4-03: platform staff with audit.read only). */
final class AuditApiTest extends AuthzTestCase
{
    use InteractsWithRuntimeRole;

    private function seedRows(string $marker, int $n = 5): void
    {
        for ($i = 1; $i <= $n; $i++) {
            app(AuditRecorder::class)->record($marker, ['actor_user_id' => 900000 + $i, 'organization_id' => 700000 + ($i % 2)]);
        }
    }

    public function test_an_admin_reads_filters_and_pages_the_trail(): void
    {
        $this->seedRows('probe.api.paging');
        $token = $this->loginAs($this->staff([], 'admin'), 'staff_dashboard');

        $first = $this->getAs($token, '/api/v1/admin/audit-logs?event=probe.api.paging&limit=2')->assertOk();
        $this->assertCount(2, $first->json('data'));
        $this->assertSame(900005, $first->json('data.0.actor_user_id'), 'newest first');
        $next = $first->json('meta.next_before_id');
        $this->assertNotNull($next);

        $second = $this->getAs($token, "/api/v1/admin/audit-logs?event=probe.api.paging&limit=10&before_id={$next}")->assertOk();
        $this->assertCount(3, $second->json('data'));
        $this->assertNull($second->json('meta.next_before_id'));

        $this->getAs($token, '/api/v1/admin/audit-logs?event=probe.api.paging&organization_id=700001')->assertOk()->assertJsonCount(3, 'data');
        $this->getAs($token, '/api/v1/admin/audit-logs?event_prefix=probe.api.')->assertOk()->assertJsonCount(5, 'data');
        $this->getAs($token, '/api/v1/admin/audit-logs?limit=500')->assertStatus(422);
    }

    public function test_staff_without_audit_read_and_other_audiences_are_refused(): void
    {
        $support = $this->loginAs($this->staff([], 'support'), 'staff_dashboard');
        $this->getAs($support, '/api/v1/admin/audit-logs')->assertStatus(403)->assertJsonPath('code', 'permission_denied');

        $org = $this->organization('transport_company', 'active', 'A');
        $owner = $this->grant(User::factory()->create(), 'transport_owner', $org);
        $this->getAs($this->loginAs($owner, 'transport_portal'), '/api/v1/admin/audit-logs')->assertStatus(403);

        $this->app['auth']->forgetGuards();
        $this->flushHeaders(); // drop the bearer token left by the previous request
        $this->getJson('/api/v1/admin/audit-logs')->assertStatus(401);
    }

    public function test_there_is_no_write_route(): void
    {
        $token = $this->loginAs($this->staff([], 'super_admin'), 'staff_dashboard');
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $this->assertContains($this->sendAs($token, $method, '/api/v1/admin/audit-logs')->status(), [404, 405]);
        }
    }

    public function test_reading_works_end_to_end_under_the_restricted_runtime_role(): void
    {
        $this->requirePostgres();
        $this->seedRows('probe.api.rls', 2);
        $token = $this->loginAs($this->staff([], 'admin'), 'staff_dashboard');
        $this->useRuntimeRole();

        $this->getAs($token, '/api/v1/admin/audit-logs?event=probe.api.rls')->assertOk()->assertJsonCount(2, 'data');
    }
}
