<?php

declare(strict_types=1);

namespace Tests\Feature\System;

use App\Modules\System\Legacy\LegacyDryRun;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Authz\AuthzTestCase;

/**
 * Step 10 item 5: the legacy migration is a DRY RUN. These tests build a legacy-shaped schema (committed, on its own
 * connection and schema) full of known defects and assert the report finds them - and that nothing is ever written.
 */
final class LegacyDryRunTest extends AuthzTestCase
{
    private const SCHEMA = 'legacy_fixture';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The legacy source is Postgres.');
        }
        config(['database.connections.legacy' => array_merge((array) config('database.connections.'.config('database.default')), ['search_path' => self::SCHEMA])]);
        DB::purge('legacy');
        $c = DB::connection('legacy');
        $c->unprepared('drop schema if exists '.self::SCHEMA.' cascade; create schema '.self::SCHEMA);
        $c->unprepared(<<<'SQL'
            create table roles (id uuid primary key default gen_random_uuid(), name text unique not null);
            create table users (id uuid primary key default gen_random_uuid(), name text, phone text, email text, role_id uuid, status text default 'active');
            create table wallets (id uuid primary key default gen_random_uuid(), user_id uuid, balance numeric(12,2) default 0, currency text default 'SDG');
            create table transactions (id uuid primary key default gen_random_uuid(), wallet_id uuid, type text, amount numeric(12,2), status text default 'completed');
            create table shipments (id uuid primary key default gen_random_uuid(), tracking_number text, user_id uuid, status text, cost numeric(12,2) default 0);
            create table documents (id uuid primary key default gen_random_uuid(), shipment_id uuid, url text);
            create table notifications (id uuid primary key default gen_random_uuid(), user_id uuid);
        SQL);
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::connection('legacy')->unprepared('drop schema if exists '.self::SCHEMA.' cascade');
            DB::purge('legacy');
        }
        parent::tearDown();
    }

    public function test_phone_normalisation(): void
    {
        $this->assertSame('+249912345678', LegacyDryRun::normalisePhone('0912345678'));
        $this->assertSame('+249912345678', LegacyDryRun::normalisePhone('249912345678'));
        $this->assertSame('+249912345678', LegacyDryRun::normalisePhone('00249 91-234 5678'));
        $this->assertSame('+249912345678', LegacyDryRun::normalisePhone('912345678'));
        $this->assertSame('+249912345678', LegacyDryRun::normalisePhone('+249912345678'));
        $this->assertSame('12', LegacyDryRun::normalisePhone('12'));
    }

    public function test_report_finds_the_known_defects_and_writes_nothing(): void
    {
        $existing = $this->customer();
        $existingPhone = (string) DB::table('users')->where('id', $existing->id)->value('phone');
        $legacyPhone = '0'.substr($existingPhone, 4); // same person in local format

        $l = DB::connection('legacy');
        $role = fn (string $n) => $l->table('roles')->insertGetId(['name' => $n], 'id');
        $cust = $role('customer');
        $weird = $role('wizard');
        $admin = $role('admin');
        $u = fn (array $a) => $l->table('users')->insertGetId($a + ['name' => 'x'], 'id');
        $good = $u(['phone' => '0911111111', 'email' => 'A@x.com', 'role_id' => $cust]);
        $u(['phone' => '+249911111111', 'email' => 'a@X.com', 'role_id' => $cust]);   // phone + e-mail duplicate of $good
        $u(['phone' => 'abc', 'role_id' => $weird]);                                  // invalid phone, unknown role
        $u(['phone' => $legacyPhone, 'role_id' => $cust]);                            // exists in target
        $u(['phone' => '0922222222', 'role_id' => $admin, 'status' => 'suspended']);

        $w = fn (array $a) => $l->table('wallets')->insertGetId($a, 'id');
        $ok = $w(['user_id' => $good, 'balance' => 100, 'currency' => 'SDG']);
        $l->table('transactions')->insert(['wallet_id' => $ok, 'type' => 'deposit', 'amount' => 100]);
        $bad = $w(['user_id' => $good, 'balance' => 50, 'currency' => 'USD']);        // balance != ledger, wrong currency
        $w(['user_id' => $good, 'balance' => -5, 'currency' => 'SDG']);               // negative
        $l->table('shipments')->insert([
            ['tracking_number' => 'T1', 'user_id' => $good, 'status' => 'in_transit', 'cost' => 10],
            ['tracking_number' => 'T2', 'user_id' => null, 'status' => 'pending', 'cost' => -1],
            ['tracking_number' => 'T3', 'user_id' => $good, 'status' => 'teleported', 'cost' => 1],
        ]);
        $l->table('documents')->insert([['url' => 'https://files.example/a.pdf'], ['url' => null]]);

        $before = ['users' => DB::table('users')->count(), 'shipments' => DB::table('shipments')->count()];
        $path = tempnam(sys_get_temp_dir(), 'legacy');
        $this->artisan('portak:legacy:dry-run', ['--json' => $path])->assertSuccessful();
        $this->artisan('portak:legacy:dry-run', ['--strict' => true])->assertFailed();

        $report = json_decode((string) file_get_contents($path), true);
        @unlink($path);
        $codes = collect($report['issues'])->keyBy('code');
        foreach (['user_phone_invalid' => 1, 'user_phone_collision' => 1, 'user_email_collision' => 1, 'user_exists_in_target' => 1, 'role_unknown' => 1,
            'wallet_negative' => 1, 'wallet_currency' => 1, 'wallet_balance_ne_ledger' => 2, 'shipment_status_unknown' => 1, 'shipment_orphan' => 1, 'document_without_url' => 1] as $code => $count) {
            $this->assertTrue($codes->has($code), "missing finding {$code}");
            $this->assertSame($count, $codes[$code]['count'], $code);
        }
        $this->assertSame('blocker', $codes['wallet_negative']['severity']);
        $this->assertSame(1, $codes['staff_roles_manual']['count']);
        $this->assertSame(1, $codes['inactive_users']['count']);
        $this->assertTrue($report['read_only']);
        $this->assertGreaterThan(0, $report['blockers']);
        $this->assertEquals(['users' => 5, 'shipments' => 3, 'wallets' => 3], array_intersect_key($report['tables'], array_flip(['users', 'shipments', 'wallets'])));
        $this->assertNull($report['tables']['drivers'], 'absent tables are reported, not fatal');

        $this->assertSame($before, ['users' => DB::table('users')->count(), 'shipments' => DB::table('shipments')->count()], 'the dry run must not write to the target');
        $this->assertSame(5, (int) $l->table('users')->count(), 'nor to the legacy source');
    }

    public function test_legacy_session_is_read_only(): void
    {
        $l = DB::connection('legacy');
        $l->beginTransaction();
        $l->statement('SET TRANSACTION READ ONLY');
        $this->expectException(\Illuminate\Database\QueryException::class);
        try {
            $l->table('roles')->insert(['name' => 'nope']);
        } finally {
            $l->rollBack();
        }
    }

    public function test_it_refuses_to_run_against_the_application_database_itself(): void
    {
        config(['database.connections.legacy' => (array) config('database.connections.'.config('database.default'))]);
        DB::purge('legacy');
        $this->artisan('portak:legacy:dry-run')->assertExitCode(2);
    }

    public function test_unconfigured_source_is_rejected(): void
    {
        config(['database.connections.legacy.database' => '']);
        $this->artisan('portak:legacy:dry-run')->assertExitCode(2);
    }
}
