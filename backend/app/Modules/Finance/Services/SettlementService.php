<?php

declare(strict_types=1);

namespace App\Modules\Finance\Services;

use App\Modules\Notifications\Services\NotificationDispatcher;
use App\Modules\Transport\Support\OrgUsers;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Settlements owed to transport companies for DELIVERED trips (D8-24..D8-27). draft -> submitted -> approved -> paid;
 * the approver is neither the creator nor the submitter. Lines (one per trip, ever) change only in a draft; amounts are
 * entered by finance (trip payout pricing is OPEN, O43/O74). `paid` records WHO paid and the external payment reference:
 * the payout itself happens outside the platform (no wallet for organisations).
 */
final class SettlementService
{
    public function __construct(private readonly NotificationDispatcher $notifications, private readonly AuditRecorder $audit)
    {
    }

    /** @return array<string, mixed> */
    public function create(int $actorId, int $orgId, string $currency, string $start, string $end): array
    {
        $org = DB::table('organizations')->where('id', $orgId)->first();
        if ($org === null || $org->type !== 'transport_company') {
            throw new ApiDomainException('not_a_transport_company', 422, __('api.finance.not_a_transport_company'));
        }
        if (! DB::table('currencies')->where('code', $currency)->exists()) {
            throw new ApiDomainException('currency_unavailable', 422, __('api.wallet.currency_unavailable'));
        }
        $id = (string) Str::uuid();
        DB::table('settlements')->insert([
            'id' => $id, 'organization_id' => $orgId, 'currency_code' => $currency, 'period_start' => $start, 'period_end' => $end, 'status' => 'draft',
            'total_minor' => 0, 'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit->record('finance.settlement.created', ['actor_user_id' => $actorId, 'settlement_id' => $id, 'target_organization_id' => $orgId, 'currency_code' => $currency]);

        return $this->show($id);
    }

    /** @return array<string, mixed> */
    public function addLine(int $actorId, string $settlementId, string $tripId, int $amount, ?string $note): array
    {
        try {
            return DB::transaction(function () use ($actorId, $settlementId, $tripId, $amount, $note): array {
                $s = $this->lock($settlementId);
                $this->assertDraft($s);
                if ($amount < 1) {
                    throw new ApiDomainException('amount_invalid', 422, __('api.finance.amount_invalid'));
                }
                $trip = Str::isUuid($tripId) ? DB::table('trips')->where('id', $tripId)->first() : null;
                if ($trip === null || (int) $trip->organization_id !== (int) $s->organization_id || $trip->status !== 'delivered') {
                    throw new ApiDomainException('trip_not_settleable', 422, __('api.finance.trip_not_settleable'));
                }
                if (DB::table('settlement_lines')->where('trip_id', $tripId)->exists()) {
                    throw new ApiDomainException('trip_already_settled', 409, __('api.finance.trip_already_settled'));
                }
                DB::table('settlement_lines')->insert(['settlement_id' => $settlementId, 'trip_id' => $tripId, 'amount_minor' => $amount, 'note' => $note === null ? null : mb_substr($note, 0, 200), 'created_at' => now()]);
                $this->retotal($settlementId);
                $this->audit->record('finance.settlement.line_added', ['actor_user_id' => $actorId, 'settlement_id' => $settlementId, 'trip_id' => $tripId, 'total_minor' => $amount]);

                return $this->show($settlementId);
            });
        } catch (UniqueConstraintViolationException) {
            throw new ApiDomainException('trip_already_settled', 409, __('api.finance.trip_already_settled'));
        }
    }

    /** @return array<string, mixed> */
    public function removeLine(int $actorId, string $settlementId, int $lineId): array
    {
        return DB::transaction(function () use ($actorId, $settlementId, $lineId): array {
            $s = $this->lock($settlementId);
            $this->assertDraft($s);
            if (DB::table('settlement_lines')->where('id', $lineId)->where('settlement_id', $settlementId)->delete() === 0) {
                throw new ApiDomainException('line_not_found', 404, __('api.finance.line_not_found'));
            }
            $this->retotal($settlementId);
            $this->audit->record('finance.settlement.line_removed', ['actor_user_id' => $actorId, 'settlement_id' => $settlementId]);

            return $this->show($settlementId);
        });
    }

    /** @return array<string, mixed> */
    public function submit(int $actorId, string $settlementId): array
    {
        return DB::transaction(function () use ($actorId, $settlementId): array {
            $s = $this->lock($settlementId);
            $this->assertDraft($s);
            if (! DB::table('settlement_lines')->where('settlement_id', $settlementId)->exists()) {
                throw new ApiDomainException('settlement_empty', 422, __('api.finance.settlement_empty'));
            }
            $this->retotal($settlementId);
            DB::table('settlements')->where('id', $settlementId)->update(['status' => 'submitted', 'submitted_by' => $actorId, 'submitted_at' => now(), 'rejected_reason' => null, 'updated_at' => now()]);
            $this->audit->record('finance.settlement.submitted', ['actor_user_id' => $actorId, 'settlement_id' => $settlementId]);

            return $this->show($settlementId);
        });
    }

    /** @return array<string, mixed> */
    public function approve(int $actorId, string $settlementId): array
    {
        return DB::transaction(function () use ($actorId, $settlementId): array {
            $s = $this->lock($settlementId);
            $this->assertStatus($s, 'submitted');
            $this->assertChecker($s, $actorId);
            DB::table('settlements')->where('id', $settlementId)->update(['status' => 'approved', 'approved_by' => $actorId, 'approved_at' => now(), 'updated_at' => now()]);
            $this->audit->record('finance.settlement.approved', ['actor_user_id' => $actorId, 'settlement_id' => $settlementId, 'total_minor' => (int) $s->total_minor]);

            return $this->show($settlementId);
        });
    }

    /** The checker sends it back to the maker; lines become editable again. @return array<string, mixed> */
    public function reject(int $actorId, string $settlementId, string $reason): array
    {
        return DB::transaction(function () use ($actorId, $settlementId, $reason): array {
            $s = $this->lock($settlementId);
            $this->assertStatus($s, 'submitted');
            $this->assertChecker($s, $actorId);
            DB::table('settlements')->where('id', $settlementId)->update(['status' => 'draft', 'submitted_by' => null, 'submitted_at' => null, 'rejected_reason' => mb_substr($reason, 0, 300), 'updated_at' => now()]);
            $this->audit->record('finance.settlement.rejected', ['actor_user_id' => $actorId, 'settlement_id' => $settlementId]);

            return $this->show($settlementId);
        });
    }

    /** @return array<string, mixed> */
    public function markPaid(int $actorId, string $settlementId, string $reference): array
    {
        return DB::transaction(function () use ($actorId, $settlementId, $reference): array {
            $s = $this->lock($settlementId);
            $this->assertStatus($s, 'approved');
            DB::table('settlements')->where('id', $settlementId)->update(['status' => 'paid', 'paid_by' => $actorId, 'paid_at' => now(), 'payment_reference' => mb_substr($reference, 0, 80), 'updated_at' => now()]);
            $this->audit->record('finance.settlement.paid', ['actor_user_id' => $actorId, 'settlement_id' => $settlementId, 'total_minor' => (int) $s->total_minor]);
            foreach (OrgUsers::withRoles((int) $s->organization_id, ['transport_owner', 'transport_accountant']) as $uid) {
                $this->notifications->notify($uid, 'settlement_paid', ['settlement_id' => $settlementId, 'reference' => mb_substr($reference, 0, 80)], (int) $s->organization_id);
            }

            return $this->show($settlementId);
        });
    }

    /** @return array<string, mixed> staff list */
    public function adminList(?string $status, ?int $orgId, int $limit): array
    {
        $q = DB::table('settlements')->orderByDesc('created_at')->orderByDesc('id')->limit(max(1, min(100, $limit)));
        if ($status !== null) {
            $q->where('status', $status);
        }
        if ($orgId !== null) {
            $q->where('organization_id', $orgId);
        }

        return ['settlements' => $q->get()->map(fn ($s): array => $this->present($s, false))->all()];
    }

    /** @return array<string, mixed> a company reads ONLY its own settlements that left draft */
    public function listForOrg(int $orgId): array
    {
        return ['settlements' => DB::table('settlements')->where('organization_id', $orgId)->where('status', '!=', 'draft')->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get()
            ->map(fn ($s): array => $this->present($s, false))->all()];
    }

    /** @return array<string, mixed> */
    public function showForOrg(int $orgId, string $id): array
    {
        $s = Str::isUuid($id) ? DB::table('settlements')->where('id', $id)->where('organization_id', $orgId)->where('status', '!=', 'draft')->first() : null;
        if ($s === null) {
            throw new ApiDomainException('settlement_not_found', 404, __('api.finance.settlement_not_found'));
        }

        return $this->present($s, true);
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        $s = Str::isUuid($id) ? DB::table('settlements')->where('id', $id)->first() : null;
        if ($s === null) {
            throw new ApiDomainException('settlement_not_found', 404, __('api.finance.settlement_not_found'));
        }

        return $this->present($s, true);
    }

    /** @return array<string, mixed> */
    private function present(object $s, bool $withLines): array
    {
        $iso = fn ($v): ?string => $v === null ? null : Carbon::parse((string) $v)->toIso8601String();
        $out = [
            'id' => (string) $s->id, 'organization_id' => (int) $s->organization_id, 'currency' => $s->currency_code, 'period_start' => Carbon::parse((string) $s->period_start)->toDateString(),
            'period_end' => Carbon::parse((string) $s->period_end)->toDateString(), 'status' => $s->status, 'total_minor' => (int) $s->total_minor, 'payment_reference' => $s->payment_reference,
            'rejected_reason' => $s->rejected_reason, 'submitted_at' => $iso($s->submitted_at), 'approved_at' => $iso($s->approved_at), 'paid_at' => $iso($s->paid_at),
            'created_by' => (int) $s->created_by, 'submitted_by' => $s->submitted_by === null ? null : (int) $s->submitted_by, 'approved_by' => $s->approved_by === null ? null : (int) $s->approved_by,
        ];
        if ($withLines) {
            $out['lines'] = DB::table('settlement_lines')->where('settlement_id', $s->id)->orderBy('id')->get()->map(fn ($l): array => [
                'id' => (int) $l->id, 'trip_id' => (string) $l->trip_id, 'amount_minor' => (int) $l->amount_minor, 'note' => $l->note,
            ])->all();
        }

        return $out;
    }

    private function retotal(string $settlementId): void
    {
        DB::table('settlements')->where('id', $settlementId)->update(['total_minor' => (int) DB::table('settlement_lines')->where('settlement_id', $settlementId)->sum('amount_minor'), 'updated_at' => now()]);
    }

    private function lock(string $id): object
    {
        $s = Str::isUuid($id) ? DB::table('settlements')->where('id', $id)->lockForUpdate()->first() : null;
        if ($s === null) {
            throw new ApiDomainException('settlement_not_found', 404, __('api.finance.settlement_not_found'));
        }

        return $s;
    }

    private function assertDraft(object $s): void
    {
        $this->assertStatus($s, 'draft');
    }

    private function assertStatus(object $s, string $expected): void
    {
        if ($s->status !== $expected) {
            throw new ApiDomainException('settlement_state_invalid', 409, __('api.finance.settlement_state_invalid'));
        }
    }

    private function assertChecker(object $s, int $actorId): void
    {
        if ($actorId === (int) $s->created_by || $actorId === (int) $s->submitted_by) {
            throw new ApiDomainException('maker_checker_violation', 403, __('api.finance.maker_checker_violation'));
        }
    }
}
