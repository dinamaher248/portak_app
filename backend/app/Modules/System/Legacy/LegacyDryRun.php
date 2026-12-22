<?php

declare(strict_types=1);

namespace App\Modules\System\Legacy;

use App\Modules\Auth\Support\Phone;
use Illuminate\Database\ConnectionInterface;

/**
 * Step 10 item 5: READ-ONLY analysis of the legacy Node database (server/src/db/schema.sql) against the new platform.
 *
 * It never writes: the legacy session is put in a read-only transaction, and the target connection is only ever
 * queried with SELECT to detect collisions. There is deliberately no "apply" mode: loading data is a separate,
 * later decision (O86) once the blockers below are resolved by a human.
 *
 * The mapping rules are PROPOSALS [P] (D10-05) - nothing here is a confirmed business requirement.
 */
final class LegacyDryRun
{
    private const SAMPLES = 5;

    /** legacy shipment status => proposed new stage (null = no equivalent, needs a decision). */
    public const SHIPMENT_STATUS_MAP = [
        'pending' => null,
        'in_clearance' => 'in_clearance',
        'customs_hold' => 'in_clearance',
        'customs_released' => 'customs_released',
        'in_warehouse' => 'in_warehouse',
        'assigned_driver' => 'transport_assigned',
        'in_transit' => 'inland_in_transit',
        'delivered' => 'delivered',
        'cancelled' => 'cancelled',
    ];

    /** legacy role => proposed new membership (null = never granted automatically). */
    public const ROLE_MAP = [
        'customer' => 'customer',
        'driver' => 'driver',
        'customs_agent' => 'customs_broker',
        'admin' => null,
        'warehouse_manager' => null,
        'employee' => null,
    ];

    /** @var list<array<string, mixed>> */
    private array $issues = [];

    public function __construct(private readonly ConnectionInterface $legacy, private readonly ConnectionInterface $target)
    {
    }

    /** "0912345678" / "249912345678" / "00249 91 234 5678" -> "+249912345678"; anything else is returned stripped but unchanged. */
    public static function normalisePhone(string $raw): string
    {
        $d = (string) preg_replace('/[\s\-().]/', '', $raw);
        if (str_starts_with($d, '00')) {
            return '+'.substr($d, 2);
        }
        if (str_starts_with($d, '+')) {
            return $d;
        }
        if (str_starts_with($d, '249') && strlen($d) === 12) {
            return '+'.$d;
        }
        if (preg_match('/^0\d{9}$/', $d) === 1) {
            return '+249'.substr($d, 1);
        }
        if (preg_match('/^\d{9}$/', $d) === 1) {
            return '+249'.$d;
        }

        return $d;
    }

    /** @return array<string, mixed> */
    public function run(): array
    {
        $this->issues = [];
        $report = ['mode' => 'dry-run', 'read_only' => true, 'tables' => [], 'sections' => []];

        $this->legacy->statement('SET TRANSACTION READ ONLY'); // inside the transaction opened by the caller
        $present = array_map(fn ($r) => $r->table_name, $this->legacy->select("select table_name from information_schema.tables where table_schema = current_schema()"));
        foreach (['roles', 'users', 'wallets', 'transactions', 'shipments', 'shipment_status_history', 'documents', 'drivers', 'customs_agents', 'warehouses', 'employees', 'notifications', 'support_tickets', 'audit_logs'] as $t) {
            $report['tables'][$t] = in_array($t, $present, true) ? (int) $this->legacy->selectOne("select count(*) c from {$t}")->c : null;
            if (! in_array($t, $present, true)) {
                $this->issue('warning', 'table_missing', "legacy table {$t} not found", 0);
            }
        }
        $has = fn (string $t): bool => in_array($t, $present, true);

        if ($has('users')) {
            $report['sections']['users'] = $this->users($has('roles'));
        }
        if ($has('wallets') && $has('transactions')) {
            $report['sections']['wallets'] = $this->wallets();
        }
        if ($has('shipments')) {
            $report['sections']['shipments'] = $this->shipments();
        }
        if ($has('documents')) {
            $report['sections']['documents'] = $this->documents();
        }
        foreach (['notifications', 'support_tickets', 'audit_logs', 'shipment_status_history'] as $t) {
            if ($has($t) && ($report['tables'][$t] ?? 0) > 0) {
                $this->issue('info', "archive_only_{$t}", "{$t}: no import target in the new model; keep as an archive export", (int) $report['tables'][$t]);
            }
        }
        $this->issue('info', 'credentials_not_migrated', 'password_hash, refresh_token and otp_code are never read: the new platform is OTP-only', 0);

        $report['issues'] = $this->issues;
        $report['blockers'] = count(array_filter($this->issues, fn ($i) => $i['severity'] === 'blocker'));
        $report['warnings'] = count(array_filter($this->issues, fn ($i) => $i['severity'] === 'warning'));

        return $report;
    }

    /** @return array<string, mixed> */
    private function users(bool $hasRoles): array
    {
        $rows = $this->legacy->cursor($hasRoles
            ? 'select u.id, u.phone, u.email, u.status, r.name as role from users u left join roles r on r.id = u.role_id'
            : 'select u.id, u.phone, u.email, u.status, null as role from users u');
        $byPhone = [];
        $byEmail = [];
        $invalid = [];
        $roles = [];
        $status = [];
        $total = 0;
        foreach ($rows as $u) {
            $total++;
            $p = self::normalisePhone((string) $u->phone);
            if (preg_match(Phone::PATTERN, $p) !== 1) {
                $invalid[] = $u->id;
            } else {
                $byPhone[$p][] = $u->id;
            }
            if ($u->email !== null && trim((string) $u->email) !== '') {
                $byEmail[mb_strtolower(trim((string) $u->email))][] = $u->id;
            }
            $roles[$u->role ?? '(none)'] = ($roles[$u->role ?? '(none)'] ?? 0) + 1;
            $status[$u->status ?? '(null)'] = ($status[$u->status ?? '(null)'] ?? 0) + 1;
        }

        $dupPhones = array_filter($byPhone, fn ($ids) => count($ids) > 1);
        $dupEmails = array_filter($byEmail, fn ($ids) => count($ids) > 1);
        $this->issue('blocker', 'user_phone_invalid', 'phone cannot be normalised to E.164 (+249...)', count($invalid), $invalid);
        $this->issue('blocker', 'user_phone_collision', 'several legacy users share one phone after normalisation', count($dupPhones), array_keys($dupPhones));
        $this->issue('blocker', 'user_email_collision', 'several legacy users share one e-mail (case-insensitive)', count($dupEmails), array_keys($dupEmails));

        $existingPhones = [];
        foreach (array_chunk(array_keys($byPhone), 500) as $chunk) {
            foreach ($this->target->table('users')->whereIn('phone', $chunk)->pluck('phone') as $p) {
                $existingPhones[] = $p;
            }
        }
        $existingEmails = [];
        foreach (array_chunk(array_keys($byEmail), 500) as $chunk) {
            foreach ($this->target->table('users')->whereIn('email', $chunk)->pluck('email') as $e) {
                $existingEmails[] = $e;
            }
        }
        $this->issue('blocker', 'user_exists_in_target', 'phone already registered in the new platform (merge or skip must be decided)', count($existingPhones), $existingPhones);
        $this->issue('blocker', 'user_email_exists_in_target', 'e-mail already registered in the new platform', count($existingEmails), $existingEmails);

        $unknown = array_diff(array_keys($roles), array_keys(self::ROLE_MAP), ['(none)']);
        $this->issue('blocker', 'role_unknown', 'legacy role has no mapping: '.implode(', ', $unknown), count($unknown));
        $this->issue('warning', 'user_without_role', 'user has no role: would get no membership', $roles['(none)'] ?? 0);
        $staffish = array_sum(array_map(fn ($r) => $roles[$r] ?? 0, ['admin', 'warehouse_manager', 'employee']));
        $this->issue('warning', 'staff_roles_manual', 'admin / warehouse_manager / employee are never granted automatically (staff need the second factor and a human grant)', $staffish);
        $inactive = ($status['inactive'] ?? 0) + ($status['suspended'] ?? 0);
        $this->issue('warning', 'inactive_users', 'inactive/suspended users: proposal is to import them blocked, not skip them', $inactive);

        return ['total' => $total, 'importable' => $total - count($invalid) - count($dupPhones), 'roles' => $roles, 'status' => $status, 'proposed_role_map' => self::ROLE_MAP];
    }

    /** @return array<string, mixed> */
    private function wallets(): array
    {
        $rows = $this->legacy->cursor(<<<'SQL'
            select w.id, w.user_id, w.balance, w.currency,
              coalesce(sum(case when t.status = 'completed' then
                case when t.type in ('deposit','refund') then t.amount when t.type in ('withdrawal','payment') then -t.amount else 0 end end), 0) as ledger,
              count(*) filter (where t.type = 'transfer') as transfers,
              count(*) filter (where t.status in ('pending','failed','reversed')) as unsettled
            from wallets w left join transactions t on t.wallet_id = w.id group by w.id
        SQL);
        $allowed = (array) config('portak_wallet.currencies');
        $neg = $cur = $mismatch = $transfers = $orphan = [];
        $n = 0;
        $totalMinor = 0;
        foreach ($rows as $w) {
            $n++;
            $minor = (int) round(((float) $w->balance) * 100);
            $totalMinor += $minor;
            if ($minor < 0) {
                $neg[] = $w->id;
            }
            if (! in_array($w->currency, $allowed, true)) {
                $cur[] = $w->id;
            }
            if (abs(((float) $w->balance) - ((float) $w->ledger)) > 0.004) {
                $mismatch[] = $w->id;
            }
            if ((int) $w->transfers > 0) {
                $transfers[] = $w->id;
            }
            if ($w->user_id === null) {
                $orphan[] = $w->id;
            }
        }
        $this->issue('blocker', 'wallet_negative', 'negative balance: the new ledger forbids it (CHECK balance >= 0)', count($neg), $neg);
        $this->issue('blocker', 'wallet_currency', 'currency not enabled in the new platform ('.implode(',', $allowed).')', count($cur), $cur);
        $this->issue('blocker', 'wallet_balance_ne_ledger', 'stored balance differs from the sum of completed transactions: the true balance must be decided by finance before any opening balance is posted', count($mismatch), $mismatch);
        $this->issue('warning', 'wallet_transfers', 'wallets with "transfer" transactions (direction is not recorded in the legacy model)', count($transfers), $transfers);
        $this->issue('warning', 'wallet_orphan', 'wallet without a user', count($orphan), $orphan);
        $this->issue('info', 'wallet_import_shape', 'proposal: one maker-checker-approved opening-balance deposit per wallet; legacy transaction history stays in an archive export, not in the append-only ledger', $n);

        return ['wallets' => $n, 'total_balance_minor' => $totalMinor];
    }

    /** @return array<string, mixed> */
    private function shipments(): array
    {
        $byStatus = [];
        foreach ($this->legacy->select('select status, count(*) c from shipments group by status') as $r) {
            $byStatus[$r->status] = (int) $r->c;
        }
        $unmapped = array_diff(array_keys($byStatus), array_keys(self::SHIPMENT_STATUS_MAP));
        $this->issue('blocker', 'shipment_status_unknown', 'legacy status outside the known vocabulary: '.implode(', ', $unmapped), count($unmapped));
        $this->issue('warning', 'shipment_pending_no_equivalent', '"pending" has no equivalent shipment stage (a new-platform shipment exists only after an accepted quote): proposal is a draft request or archive', $byStatus['pending'] ?? 0);

        $noOwner = $this->legacy->select('select id from shipments s where s.user_id is null or not exists (select 1 from users u where u.id = s.user_id) limit '.self::SAMPLES);
        $noOwnerCount = (int) $this->legacy->selectOne('select count(*) c from shipments s where s.user_id is null or not exists (select 1 from users u where u.id = s.user_id)')->c;
        $this->issue('blocker', 'shipment_orphan', 'shipment without an existing owner', $noOwnerCount, array_map(fn ($r) => $r->id, $noOwner));

        $collisions = [];
        foreach (array_chunk(array_map(fn ($r) => $r->tracking_number, $this->legacy->select('select tracking_number from shipments')), 500) as $chunk) {
            foreach ($this->target->table('shipments')->whereIn('tracking_number', $chunk)->pluck('tracking_number') as $tn) {
                $collisions[] = $tn;
            }
        }
        $this->issue('blocker', 'shipment_tracking_collision', 'tracking number already used in the new platform', count($collisions), $collisions);

        $fees = (int) $this->legacy->selectOne('select count(*) c from shipments where cost is null or cost < 0')->c;
        $this->issue('warning', 'shipment_cost_invalid', 'null or negative cost', $fees);
        $this->issue('info', 'shipment_money_not_priced', 'legacy cost/customs fields are a single total: no quote lines, so they cannot become issued charges; import as archive/reference only (O87)', (int) array_sum($byStatus));

        return ['by_status' => $byStatus, 'proposed_status_map' => self::SHIPMENT_STATUS_MAP];
    }

    /** @return array<string, mixed> */
    private function documents(): array
    {
        $c = $this->legacy->selectOne("select count(*) total, count(*) filter (where url is null or url = '') as no_url, count(*) filter (where url like 'http%') as external from documents");
        $this->issue('warning', 'document_without_url', 'document row without a file location', (int) $c->no_url);
        $this->issue('warning', 'document_files_external', 'files are referenced by URL: the bytes must be fetched and stored in the new private disk (this dry run does not download anything)', (int) $c->external);

        return ['total' => (int) $c->total];
    }

    /** @param list<mixed> $samples */
    private function issue(string $severity, string $code, string $message, int $count, array $samples = []): void
    {
        if ($count === 0 && $severity !== 'info') {
            return;
        }
        $this->issues[] = ['severity' => $severity, 'code' => $code, 'message' => $message, 'count' => $count, 'samples' => array_slice(array_values($samples), 0, self::SAMPLES)];
    }
}
