<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Models\User;
use App\Modules\Auth\Contracts\AuthEventRecorder;
use App\Modules\Auth\Services\DbAuthEventRecorder;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\InteractsWithRuntimeRole;
use Throwable;

/** Step 04 / S1: the append-only audit trail (D4-02, D4-10). Rows are always filtered by a per-test marker. */
final class AuditLogTest extends AuthzTestCase
{
    use InteractsWithRuntimeRole;

    /** InteractsWithAuth swaps in an in-memory recorder; these tests need the real database-backed one. */
    private function useRealAuthEvents(): void
    {
        $this->app->forgetInstance(AuthEventRecorder::class);
        $this->app->instance(AuthEventRecorder::class, $this->app->make(DbAuthEventRecorder::class));
        $this->app->forgetInstance(\App\Modules\Auth\Services\OtpService::class);
    }

    private function rows(string $event)
    {
        return DB::table('audit_logs')->where('event', $event)->orderBy('id')->get();
    }

    public function test_the_recorder_maps_columns_and_keeps_only_allow_listed_scalar_keys(): void
    {
        app(AuditRecorder::class)->record('probe.mapped', [
            'actor_user_id' => 5, 'subject_user_id' => 6, 'organization_id' => 7, 'audience' => 'staff_dashboard', 'outcome' => 'ok',
            'role' => 'transport_owner', 'membership_id' => 9,
            'code' => '123456', 'token' => 'plain-token', 'phone' => '+249912345678', 'proof' => 'x', 'nested' => ['a' => 1],
        ]);

        $row = $this->rows('probe.mapped')->first();
        $this->assertSame([5, 6, 7], [$row->actor_user_id, $row->subject_user_id, $row->organization_id]);
        $this->assertSame('staff_dashboard', $row->audience);
        // jsonb (PostgreSQL) does not keep key order, so compare as a map.
        $this->assertEquals(['role' => 'transport_owner', 'membership_id' => 9], json_decode((string) $row->context, true));
        $this->assertStringNotContainsString('123456', json_encode($row));
        $this->assertStringNotContainsString('plain-token', json_encode($row));
        $this->assertStringNotContainsString('249912345678', json_encode($row));
    }

    public function test_every_audit_row_survives_the_secret_scan_after_a_real_membership_change(): void
    {
        [$a] = [$this->organization('transport_company', 'active', 'A')];
        $owner = $this->grant(User::factory()->create(), 'transport_owner', $a);
        $member = $this->grant(User::factory()->create(), 'transport_dispatcher', $a);
        $token = $this->loginAs($owner, 'transport_portal');
        $membershipId = DB::table('organization_memberships')->where('user_id', $member->id)->value('id');

        $this->sendAs($token, 'POST', "/api/v1/org/members/{$membershipId}/suspend")->assertOk();

        $row = $this->rows('membership.suspended')->last();
        $this->assertSame($owner->id, $row->actor_user_id);
        $this->assertSame($member->id, $row->subject_user_id);
        $this->assertSame($a->id, $row->organization_id);

        foreach (DB::table('audit_logs')->get() as $r) {
            $json = json_encode($r);
            foreach ([$owner->phone, $member->phone] as $phone) {
                $this->assertStringNotContainsString((string) $phone, $json, 'raw phone number in the audit trail');
            }
        }
    }

    public function test_an_otp_request_is_audited_with_a_masked_identifier_only(): void
    {
        $this->useRealAuthEvents();
        $user = $this->customer();
        $this->postJson('/api/v1/auth/otp/request', ['phone' => $user->phone, 'audience' => 'customer_app'], ['X-Request-Id' => 'audit-req-0001'])->assertOk();

        $row = $this->rows('auth.otp.requested')->last();
        $this->assertNotNull($row);
        $this->assertSame('audit-req-0001', $row->request_id);
        $this->assertStringNotContainsString((string) $user->phone, json_encode($row));
        $this->assertArrayNotHasKey('code', (array) json_decode((string) $row->context, true));
    }

    public function test_a_critical_event_that_cannot_be_written_fails_the_action_but_an_informational_one_does_not(): void
    {
        $this->useRealAuthEvents();
        Schema::drop('audit_logs');

        // Informational first: it runs in a savepoint, so the surrounding transaction stays usable.
        app(AuthEventRecorder::class)->record('probe.info', ['user_id' => 1]);
        $this->addToAssertionCount(1); // reaching this line is the assertion: no exception escaped

        $failed = false;
        try {
            app(AuditRecorder::class)->record('probe.critical', ['subject_user_id' => 1]);
        } catch (Throwable) {
            $failed = true;
        }
        $this->assertTrue($failed, 'a critical audit event that cannot be written must fail the action');
    }

    public function test_audit_rows_cannot_be_updated_or_deleted_by_any_role(): void
    {
        $this->requirePostgres();
        app(AuditRecorder::class)->record('probe.immutable', ['subject_user_id' => 1]);
        $id = (int) $this->rows('probe.immutable')->first()->id;

        // The test user bypasses RLS and owns the table: only the trigger stands in the way.
        $this->assertDatabaseRefuses(fn () => DB::table('audit_logs')->where('id', $id)->update(['event' => 'tampered']));
        $this->assertDatabaseRefuses(fn () => DB::table('audit_logs')->where('id', $id)->delete());

        $this->useRuntimeRole();
        $this->assertDatabaseRefuses(fn () => DB::table('audit_logs')->where('id', $id)->update(['event' => 'tampered']));
        $this->assertDatabaseRefuses(fn () => DB::table('audit_logs')->where('id', $id)->delete());
        $this->assertDatabaseRefuses(fn () => DB::unprepared('TRUNCATE audit_logs'));
        $this->assertSame('probe.immutable', $this->asOwner(fn () => DB::table('audit_logs')->where('id', $id)->value('event')));
    }

    public function test_rls_lets_anyone_insert_but_only_platform_staff_read(): void
    {
        $this->requirePostgres();
        $this->useRuntimeRole();

        // No context at all (a failed login before authentication): the insert works, the read shows nothing.
        $this->withRls([], function (): void {
            DB::table('audit_logs')->insert(['event' => 'probe.rls', 'occurred_at' => now()]);
            $this->assertSame(0, DB::table('audit_logs')->where('event', 'probe.rls')->count());
        });

        $this->withRls(['app.current_user' => '5', 'app.current_org' => '3', 'app.audience' => 'transport_portal'], function (): void {
            DB::table('audit_logs')->insert(['event' => 'probe.rls', 'organization_id' => 3, 'occurred_at' => now()]);
            $this->assertSame(0, DB::table('audit_logs')->where('event', 'probe.rls')->count(), 'an organisation never reads the audit trail');
        });

        $this->withRls(['app.current_user' => '9', 'app.platform_access' => 'on', 'app.audience' => 'staff_dashboard'], function (): void {
            $this->assertSame(2, DB::table('audit_logs')->where('event', 'probe.rls')->count());
        });
    }
}
