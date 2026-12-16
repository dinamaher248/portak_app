<?php

declare(strict_types=1);

namespace App\Modules\Finance\Services;

use App\Modules\Roles\Authorization\ActingContext;
use App\Modules\Wallet\Services\DeductionService;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Charges (Step 08, D8-13..D8-19). proposed -> approved (the customer approves the FEE; no money moves) -> paid (only
 * with a wallet deduction the customer approved). Unpaid charges may be voided; void and paid are final. Duties charges
 * come from the broker's duty assessment (docs/13 §4).
 */
final class ChargeService
{
    public function __construct(private readonly AuditRecorder $audit, private readonly DeductionService $deductions)
    {
    }

    /** @return array<string, mixed> */
    public function listForCustomer(ActingContext $ctx, ?string $shipmentId): array
    {
        $uid = (int) $ctx->user->getKey();
        $orgId = $ctx->organization?->getKey();
        $q = DB::table('charges as c')->join('shipments as s', 's.id', '=', 'c.shipment_id')->leftJoin('services as sv', 'sv.id', '=', 'c.service_id')
            ->where(fn ($w) => $w->where('s.customer_id', $uid)->when($orgId !== null, fn ($x) => $x->orWhere('s.organization_id', $orgId)))
            ->orderBy('c.created_at')->orderBy('c.id');
        if ($shipmentId !== null) {
            $q->where('c.shipment_id', $shipmentId);
        }

        return ['charges' => $q->get(['c.*', 'sv.key as service_key', 's.tracking_number', 's.customer_id as payer_id'])->map(fn ($c): array => $this->present($c) + ['tracking_number' => $c->tracking_number, 'payable_by_me' => (int) $c->payer_id === $uid])->all()];
    }

    /** The customer accepts the FEE. No wallet movement (docs/04 §6). Idempotent. */
    public function approve(ActingContext $ctx, string $chargeId, ?string $ip, ?string $userAgent): array
    {
        $uid = (int) $ctx->user->getKey();

        return DB::transaction(function () use ($uid, $chargeId, $ip, $userAgent): array {
            $charge = $this->lockOwn($uid, $chargeId);
            if ($charge->status === 'approved' || $charge->status === 'paid') {
                return $this->present($charge);
            }
            if ($charge->status !== 'proposed') {
                throw new ApiDomainException('charge_not_proposed', 409, __('api.finance.charge_not_proposed'));
            }
            DB::table('charge_approvals')->insert([
                'charge_id' => $chargeId, 'customer_id' => $uid, 'amount_minor' => $charge->amount_minor, 'currency_code' => $charge->currency_code,
                'ip' => $ip, 'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 200), 'approved_at' => now(),
            ]);
            DB::table('charges')->where('id', $chargeId)->update(['status' => 'approved', 'approved_at' => now(), 'updated_at' => now()]);
            $this->audit->record('finance.charge.approved', ['actor_user_id' => $uid, 'charge_id' => $chargeId, 'shipment_id' => (string) $charge->shipment_id, 'total_minor' => (int) $charge->amount_minor, 'currency_code' => (string) $charge->currency_code]);

            return $this->present(DB::table('charges')->where('id', $chargeId)->first());
        });
    }

    /** Step 1 of paying: the deduction request the customer must approve with a fresh OTP. */
    public function pay(ActingContext $ctx, string $chargeId): array
    {
        return $this->deductions->requestForCharge((int) $ctx->user->getKey(), $chargeId);
    }

    /**
     * The broker's assessment becomes the shipment's duties charge. A re-assessment voids the previous UNPAID duties
     * charge (and its live deduction request lapses); a paid one cannot be replaced. A zero total creates no charge.
     * Runs inside the caller's transaction, in the customs office's context.
     */
    public function syncDutiesCharge(string $shipmentId, int $assessmentId, string $currency, int $total): ?string
    {
        $old = DB::table('charges')->where('shipment_id', $shipmentId)->where('source', 'customs_duties')->whereIn('status', ['proposed', 'approved', 'paid'])->lockForUpdate()->get();
        if ($old->contains(fn ($c): bool => $c->status === 'paid')) {
            throw new ApiDomainException('duties_already_paid', 409, __('api.finance.duties_already_paid'));
        }
        foreach ($old as $c) {
            DB::table('charges')->where('id', $c->id)->update(['status' => 'void', 'updated_at' => now()]);
            $this->audit->record('finance.charge.voided', ['charge_id' => (string) $c->id, 'shipment_id' => $shipmentId]);
        }
        if ($total <= 0) {
            return null;
        }
        $serviceId = DB::table('services')->where('key', 'customs_clearance')->value('id');
        $id = (string) Str::uuid();
        DB::table('charges')->insert([
            'id' => $id, 'shipment_id' => $shipmentId, 'quote_line_id' => null, 'service_id' => $serviceId, 'source' => 'customs_duties', 'duty_assessment_id' => $assessmentId,
            'description' => json_encode(['en' => 'Customs duties', 'ar' => 'الرسوم الجمركية'], JSON_UNESCAPED_UNICODE), 'amount_minor' => $total, 'currency_code' => $currency,
            'status' => 'proposed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit->record('finance.charge.created', ['charge_id' => $id, 'shipment_id' => $shipmentId, 'total_minor' => $total, 'currency_code' => $currency]);

        return $id;
    }

    /** Voids every unpaid charge of a shipment (cancellation) and lets live deduction requests lapse. Paid ones stay (refund: maker-checker). */
    public function voidUnpaidForShipment(string $shipmentId): int
    {
        $rows = DB::table('charges')->where('shipment_id', $shipmentId)->whereIn('status', ['proposed', 'approved'])->lockForUpdate()->get();
        foreach ($rows as $c) {
            DB::table('wallet_deduction_requests')->where('subject_type', 'charge')->where('subject_id', $c->id)->where('status', 'pending')->update(['status' => 'cancelled', 'decided_at' => now(), 'updated_at' => now()]);
            DB::table('charges')->where('id', $c->id)->update(['status' => 'void', 'updated_at' => now()]);
            $this->audit->record('finance.charge.voided', ['charge_id' => (string) $c->id, 'shipment_id' => $shipmentId]);
        }

        return $rows->count();
    }

    /** @return array<string, mixed> staff list */
    public function adminList(?string $status, ?string $shipmentId, ?string $source, int $limit): array
    {
        $q = DB::table('charges as c')->join('shipments as s', 's.id', '=', 'c.shipment_id')->leftJoin('services as sv', 'sv.id', '=', 'c.service_id')
            ->orderByDesc('c.created_at')->orderByDesc('c.id')->limit(max(1, min(100, $limit)));
        foreach (['c.status' => $status, 'c.shipment_id' => $shipmentId, 'c.source' => $source] as $col => $v) {
            if ($v !== null) {
                $q->where($col, $v);
            }
        }

        return ['charges' => $q->get(['c.*', 'sv.key as service_key', 's.tracking_number'])->map(fn ($c): array => $this->present($c) + ['tracking_number' => $c->tracking_number])->all()];
    }

    /** @return array<string, mixed> */
    public function present(object $c): array
    {
        $service = $c->service_key ?? ($c->service_id === null ? null : DB::table('services')->where('id', $c->service_id)->value('key'));
        $iso = fn ($v): ?string => $v === null ? null : Carbon::parse((string) $v)->toIso8601String();

        return [
            'id' => (string) $c->id, 'shipment_id' => (string) $c->shipment_id, 'service' => $service, 'source' => $c->source, 'description' => json_decode((string) $c->description, true),
            'amount_minor' => (int) $c->amount_minor, 'currency' => $c->currency_code, 'status' => $c->status, 'refunded_minor' => (int) $c->refunded_minor,
            'approved_at' => $iso($c->approved_at), 'paid_at' => $iso($c->paid_at),
        ];
    }

    private function lockOwn(int $uid, string $chargeId): object
    {
        $owned = Str::isUuid($chargeId) && DB::table('charges as c')->join('shipments as s', 's.id', '=', 'c.shipment_id')->where('c.id', $chargeId)->where('s.customer_id', $uid)->exists();
        $row = $owned ? DB::table('charges')->where('id', $chargeId)->lockForUpdate()->first() : null;
        if ($row === null) {
            throw new ApiDomainException('charge_not_found', 404, __('api.finance.charge_not_found'));
        }

        return $row;
    }
}
