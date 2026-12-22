<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Services;

use App\Modules\Notifications\Services\NotificationDispatcher;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use App\Modules\Shipments\Events\ShipmentStageChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/**
 * The ONLY writer of shipments.status (docs/06). The applicable chain of stages is computed from the services in the
 * shipment's scope; a shipment moves to the NEXT applicable stage only (plus customs_hold <-> in_clearance). Stages
 * whose owning module does not exist yet are refused (config gated_stages), never faked. Every change appends a
 * history row, is audited and tells the customer.
 */
final class ShipmentLifecycleService
{
    /** Full order of the shared stages; `customs_hold` is a side state of `in_clearance`. */
    public const ORDER = [
        'accepted', 'procurement', 'international_transit', 'arrived', 'in_clearance', 'customs_released', 'in_warehouse',
        'transport_assigned', 'inland_in_transit', 'delivered', 'closed',
    ];

    public const TERMINAL = ['closed', 'cancelled'];

    public function __construct(private readonly NotificationDispatcher $notifications, private readonly AuditRecorder $audit)
    {
    }

    /**
     * Stages that apply to a shipment with these service keys on this path, in order.
     *
     * @param  list<string>  $serviceKeys
     * @return list<string>
     */
    public function chain(string $entryPath, array $serviceKeys): array
    {
        $owners = (array) config('portak_shipments.stage_owners');
        $chain = [];
        foreach (self::ORDER as $stage) {
            $applies = match (true) {
                $stage === 'procurement' => $entryPath === 'new_importer',
                // Path 2: the goods are already at sea, so the sea leg is always tracked (D9-18), whatever services were chosen.
                in_array($stage, ['international_transit', 'arrived'], true) && $entryPath === 'already_shipped' => true,
                isset($owners[$stage]) => array_intersect($owners[$stage], $serviceKeys) !== [],
                default => true, // accepted, closed
            };
            if ($applies) {
                $chain[] = $stage;
            }
        }

        return $chain;
    }

    /** @return list<string> the stages the staff may move to right now */
    public function allowedNext(object $shipment, array $serviceKeys): array
    {
        if (in_array($shipment->status, self::TERMINAL, true)) {
            return [];
        }
        if ($shipment->status === 'customs_hold') {
            return ['in_clearance'];
        }
        $chain = $this->chain((string) $shipment->entry_path, $serviceKeys);
        $i = array_search($shipment->status, $chain, true);
        $next = $i === false ? null : ($chain[$i + 1] ?? null);
        $out = $next === null ? [] : [$next];
        if ($shipment->status === 'in_clearance') {
            $out[] = 'customs_hold';
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function advance(int $actorId, string $shipmentId, string $to, ?string $reason): array
    {
        return DB::transaction(function () use ($actorId, $shipmentId, $to, $reason): array {
            $shipment = $this->lock($shipmentId);
            $keys = $this->serviceKeys($shipmentId);
            if (in_array($shipment->status, self::TERMINAL, true)) {
                throw new ApiDomainException('shipment_closed', 409, __('api.shipments.shipment_closed'));
            }
            if (! in_array($to, $this->allowedNext($shipment, $keys), true)) {
                throw new ApiDomainException('stage_not_applicable', 409, __('api.shipments.stage_not_applicable'));
            }
            // Stages owned by a module (transport trips, customs clearance) are written by that module only (D7-04).
            if (in_array($to, (array) config('portak_shipments.module_stages'), true) || $shipment->status === 'customs_hold') {
                throw new ApiDomainException('stage_managed_by_module', 409, __('api.shipments.stage_managed_by_module'));
            }
            if (in_array($to, (array) config('portak_shipments.gated_stages'), true)) {
                throw new ApiDomainException('stage_requires_module', 409, __('api.shipments.stage_requires_module'));
            }
            // A shipment closes only when every charge is settled: paid or voided (D8-19).
            if ($to === 'closed' && DB::table('charges')->where('shipment_id', $shipmentId)->whereIn('status', ['proposed', 'approved'])->exists()) {
                throw new ApiDomainException('charges_outstanding', 409, __('api.finance.charges_outstanding'));
            }
            // Clearance cannot start before staff assigned an eligible customs office (D7-16).
            if ($to === 'in_clearance' && DB::table('clearance_cases')->where('shipment_id', $shipmentId)->whereNull('organization_id')->exists()) {
                throw new ApiDomainException('clearance_not_assigned', 409, __('api.shipments.clearance_not_assigned'));
            }
            $this->move($shipment, $to, $actorId, $reason, 'shipments.shipment.status_changed');

            return $this->show($shipmentId);
        });
    }

    /**
     * The owning module moves the shipment (driver accepted, trip started, delivery confirmed, customs held/released).
     * Same chain rules as staff, minus the module-ownership refusal. Runs inside the caller's transaction.
     */
    public function advanceBySystem(int $actorId, string $shipmentId, string $to, ?string $reason = null): void
    {
        DB::transaction(function () use ($actorId, $shipmentId, $to, $reason): void {
            $shipment = $this->lock($shipmentId);
            if (in_array($shipment->status, self::TERMINAL, true)) {
                throw new ApiDomainException('shipment_closed', 409, __('api.shipments.shipment_closed'));
            }
            if (! in_array($to, $this->allowedNext($shipment, $this->serviceKeys($shipmentId)), true)) {
                throw new ApiDomainException('stage_not_applicable', 409, __('api.shipments.stage_not_applicable'));
            }
            $this->move($shipment, $to, $actorId, $reason, 'shipments.shipment.status_changed');
        });
    }

    public function cancel(int $actorId, string $shipmentId, string $reason): array
    {
        return DB::transaction(function () use ($actorId, $shipmentId, $reason): array {
            $shipment = $this->lock($shipmentId);
            if (in_array($shipment->status, ['delivered', 'closed', 'cancelled'], true)) {
                throw new ApiDomainException('shipment_closed', 409, __('api.shipments.shipment_closed'));
            }
            $this->move($shipment, 'cancelled', $actorId, $reason, 'shipments.shipment.cancelled');
            app(\App\Modules\Finance\Services\ChargeService::class)->voidUnpaidForShipment($shipmentId); // paid ones need a refund request (O75)
            DB::table('shipments')->where('id', $shipmentId)->update(['closing_reason' => mb_substr($reason, 0, 200)]);

            return $this->show($shipmentId);
        });
    }

    /** Recomputes each service's pending/active/done/cancelled from the current stage. */
    public function syncServiceStatuses(string $shipmentId, string $stage): void
    {
        $shipment = DB::table('shipments')->where('id', $shipmentId)->first();
        $keys = $this->serviceKeys($shipmentId);
        $chain = $this->chain((string) $shipment->entry_path, $keys);
        $owners = (array) config('portak_shipments.stage_owners');
        $pos = array_search($stage === 'customs_hold' ? 'in_clearance' : $stage, $chain, true);

        foreach (DB::table('shipment_services as ss')->join('services as s', 's.id', '=', 'ss.service_id')->where('ss.shipment_id', $shipmentId)->select('ss.id', 's.key')->get() as $row) {
            if ($stage === 'cancelled') {
                $status = 'cancelled';
            } else {
                $owned = array_values(array_filter($chain, fn (string $st): bool => in_array($row->key, $owners[$st] ?? [], true)));
                if ($owned === []) { // overlay service (insurance): active while the shipment lives, done when closed
                    $status = $stage === 'closed' ? 'done' : 'active';
                } else {
                    $first = array_search($owned[0], $chain, true);
                    $last = array_search(end($owned), $chain, true);
                    $status = $pos === false || $pos < $first ? 'pending' : ($pos > $last ? 'done' : 'active');
                }
            }
            DB::table('shipment_services')->where('id', $row->id)->update(['status' => $status, 'updated_at' => now()]);
        }
    }

    // ------------------------------------------------------------------ reads

    /** @return array<string, mixed> */
    public function show(string $shipmentId): array
    {
        $one = $this->showMany([$shipmentId]);
        if ($one === []) {
            throw new ApiDomainException('shipment_not_found', 404, __('api.shipments.shipment_not_found'));
        }

        return $one[0];
    }

    /**
     * Same documents as show(), built with 4 queries for the whole page instead of ~8 per shipment (the
     * staff list used to cost 424 statements for 50 rows). Unknown ids are skipped; input order is kept.
     *
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    public function showMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = DB::table('shipments')->whereIn('id', $ids)->get()->keyBy('id');
        $services = DB::table('shipment_services as ss')->join('services as sv', 'sv.id', '=', 'ss.service_id')->whereIn('ss.shipment_id', $ids)->orderBy('sv.sort')->orderBy('sv.id')
            ->get(['ss.shipment_id', 'sv.key', 'ss.status'])->groupBy('shipment_id');
        $history = DB::table('shipment_status_history')->whereIn('shipment_id', $ids)->orderBy('id')->get()->groupBy('shipment_id');
        $charges = DB::table('charges as c')->leftJoin('services as sv', 'sv.id', '=', 'c.service_id')->whereIn('c.shipment_id', $ids)->orderBy('c.created_at')->orderBy('c.id')
            ->get(['c.*', 'sv.key as service_key'])->groupBy('shipment_id');
        $chargeService = app(\App\Modules\Finance\Services\ChargeService::class);

        $out = [];
        foreach ($ids as $id) {
            $s = $rows->get($id);
            if ($s === null) {
                continue;
            }
            $svc = ($services->get($id) ?? collect())->map(fn ($r): array => ['service' => $r->key, 'status' => $r->status])->values()->all();
            $out[] = [
                'id' => $s->id, 'tracking_number' => $s->tracking_number, 'request_id' => $s->request_id, 'quote_id' => $s->quote_id,
                'status' => $s->status, 'entry_path' => $s->entry_path, 'country' => $s->country_code, 'currency' => $s->currency_code, 'total_minor' => (int) $s->total_minor,
                'closing_reason' => $s->closing_reason, 'services' => $svc,
                'charges' => ($charges->get($id) ?? collect())->map(fn ($c): array => $chargeService->present($c))->values()->all(),
                'history' => ($history->get($id) ?? collect())->map(fn ($h): array => [
                    'from' => $h->from_status, 'to' => $h->to_status, 'reason' => $h->reason, 'at' => \Illuminate\Support\Carbon::parse((string) $h->created_at)->toIso8601String(),
                ])->values()->all(),
                'next_stages' => $this->allowedNext($s, array_column($svc, 'service')),
                'created_at' => \Illuminate\Support\Carbon::parse((string) $s->created_at)->toIso8601String(),
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------------ internals

    private function move(object $shipment, string $to, int $actorId, ?string $reason, string $event): void
    {
        DB::table('shipments')->where('id', $shipment->id)->update(['status' => $to, 'updated_at' => now()]);
        DB::table('shipment_status_history')->insert([
            'shipment_id' => $shipment->id, 'from_status' => $shipment->status, 'to_status' => $to, 'changed_by' => $actorId,
            'reason' => $reason === null ? null : mb_substr($reason, 0, 200), 'created_at' => now(),
        ]);
        $this->syncServiceStatuses((string) $shipment->id, $to);
        Event::dispatch(new ShipmentStageChanged((string) $shipment->id, (string) $shipment->status, $to));
        $this->audit->record($event, ['actor_user_id' => $actorId, 'shipment_id' => (string) $shipment->id, 'from' => $shipment->status, 'to' => $to]);
        $this->notifications->notify((int) $shipment->customer_id, 'shipment_status_changed', [
            'tracking_number' => (string) $shipment->tracking_number, 'status' => $to, 'shipment_id' => (string) $shipment->id,
        ], $shipment->organization_id === null ? null : (int) $shipment->organization_id);
    }

    private function lock(string $id): object
    {
        $row = Str::isUuid($id) ? DB::table('shipments')->where('id', $id)->lockForUpdate()->first() : null;
        if ($row === null) {
            throw new ApiDomainException('shipment_not_found', 404, __('api.shipments.shipment_not_found'));
        }

        return $row;
    }

    /** @return list<string> */
    private function serviceKeys(string $shipmentId): array
    {
        return DB::table('shipment_services as ss')->join('services as s', 's.id', '=', 'ss.service_id')->where('ss.shipment_id', $shipmentId)->pluck('s.key')->all();
    }
}
