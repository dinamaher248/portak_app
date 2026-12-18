<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Services;

use App\Modules\Notifications\Services\NotificationDispatcher;
use App\Modules\Roles\Authorization\ActingContext;
use App\Modules\Shipments\Support\Ownership;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * International tracking events (docs/14). MANUAL source first: staff record them; an `arrived` event moves the shipment
 * international_transit -> arrived through the lifecycle service (never directly). Append-only. Readable by the customer,
 * staff and the customs office assigned to the shipment; never by transport companies or China Partners.
 */
final class TrackingService
{
    public function __construct(
        private readonly ShipmentLifecycleService $lifecycle,
        private readonly NotificationDispatcher $notifications,
        private readonly AuditRecorder $audit,
    ) {
    }

    /**
     * @param  array{type: string, occurred_at: string, location?: string|null, eta?: string|null, note?: string|null}  $d
     * @return array<string, mixed>
     */
    public function record(int $actorId, string $shipmentId, array $d): array
    {
        return DB::transaction(function () use ($actorId, $shipmentId, $d): array {
            $shipment = Str::isUuid($shipmentId) ? DB::table('shipments')->where('id', $shipmentId)->lockForUpdate()->first() : null;
            if ($shipment === null) {
                throw new ApiDomainException('shipment_not_found', 404, __('api.shipments.shipment_not_found'));
            }
            $keys = DB::table('shipment_services as ss')->join('services as s', 's.id', '=', 'ss.service_id')->where('ss.shipment_id', $shipmentId)->pluck('s.key')->all();
            if (in_array($shipment->status, ShipmentLifecycleService::TERMINAL, true)
                || ! in_array('international_transit', $this->lifecycle->chain((string) $shipment->entry_path, $keys), true)) {
                throw new ApiDomainException('tracking_not_applicable', 409, __('api.tracking.tracking_not_applicable'));
            }
            $at = Carbon::parse($d['occurred_at']);
            if ($at->isFuture() && $at->gt(now()->addMinutes(5))) {
                throw new ApiDomainException('tracking_time_invalid', 422, __('api.tracking.tracking_time_invalid'));
            }
            if ($d['type'] === 'eta_changed' && empty($d['eta'])) {
                throw new ApiDomainException('tracking_eta_required', 422, __('api.tracking.tracking_eta_required'));
            }

            $id = DB::table('shipment_tracking_events')->insertGetId([
                'shipment_id' => $shipmentId, 'type' => $d['type'], 'location' => isset($d['location']) ? mb_substr((string) $d['location'], 0, 150) : null,
                'occurred_at' => $at, 'eta' => $d['type'] === 'eta_changed' ? $d['eta'] : null, 'note' => isset($d['note']) ? mb_substr((string) $d['note'], 0, 300) : null,
                'source' => 'manual', 'recorded_by' => $actorId, 'created_at' => now(),
            ]);
            $this->audit->record('tracking.recorded', ['actor_user_id' => $actorId, 'shipment_id' => $shipmentId, 'type' => $d['type']]);

            $moved = false;
            if ($d['type'] === 'arrived' && $shipment->status === 'international_transit') {
                $this->lifecycle->advanceBySystem($actorId, $shipmentId, 'arrived', 'tracking: arrived');
                $moved = true; // the lifecycle service already told the customer
            }
            $notify = (array) config('portak_sourcing.tracking.notify');
            if (isset($notify[$d['type']]) && ! $moved) {
                $this->notifications->notify((int) $shipment->customer_id, $notify[$d['type']], [
                    'tracking_number' => (string) $shipment->tracking_number, 'shipment_id' => $shipmentId, 'location' => (string) ($d['location'] ?? ''), 'eta' => (string) ($d['eta'] ?? ''),
                ], $shipment->organization_id === null ? null : (int) $shipment->organization_id);
            }

            return ['event' => $this->presentOne(DB::table('shipment_tracking_events')->where('id', $id)->first()), 'stage_moved' => $moved];
        });
    }

    /** @return array<string, mixed> */
    public function forStaff(string $shipmentId): array
    {
        if (! Str::isUuid($shipmentId) || ! DB::table('shipments')->where('id', $shipmentId)->exists()) {
            throw new ApiDomainException('shipment_not_found', 404, __('api.shipments.shipment_not_found'));
        }

        return $this->view($shipmentId);
    }

    /** @return array<string, mixed> */
    public function forCustomer(ActingContext $context, string $shipmentId): array
    {
        $s = Str::isUuid($shipmentId) ? DB::table('shipments')->where('id', $shipmentId)->first() : null;
        if ($s === null || ! Ownership::allows($s, $context)) {
            throw new ApiDomainException('shipment_not_found', 404, __('api.shipments.shipment_not_found'));
        }

        return $this->view($shipmentId);
    }

    /** @return array<string, mixed> the customs office reads the tracking of the shipment of ITS case */
    public function forOffice(int $orgId, string $caseId): array
    {
        $case = Str::isUuid($caseId) ? DB::table('clearance_cases')->where('id', $caseId)->where('organization_id', $orgId)->first() : null;
        if ($case === null) {
            throw new ApiDomainException('case_not_found', 404, __('api.clearance.case_not_found'));
        }

        return $this->view((string) $case->shipment_id);
    }

    /** @return array<string, mixed> */
    private function view(string $shipmentId): array
    {
        $events = DB::table('shipment_tracking_events')->where('shipment_id', $shipmentId)->orderBy('occurred_at')->orderBy('id')->get();
        $s = DB::table('shipments')->where('id', $shipmentId)->first();
        $bl = $s === null ? null : DB::table('bills_of_lading')->where('request_id', $s->request_id)->orderByDesc('version')->first();
        $eta = $events->where('type', 'eta_changed')->last()?->eta ?? $bl?->eta;

        return [
            'shipment_id' => $shipmentId, 'eta' => $eta === null ? null : Carbon::parse((string) $eta)->toDateString(),
            'bill_of_lading' => $bl === null || $bl->status !== 'verified' ? null : ['bl_number' => $bl->bl_number, 'carrier' => $bl->carrier, 'vessel' => $bl->vessel, 'voyage' => $bl->voyage],
            'events' => $events->map(fn ($e): array => $this->presentOne($e))->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentOne(object $e): array
    {
        return [
            'id' => (int) $e->id, 'type' => $e->type, 'location' => $e->location, 'occurred_at' => Carbon::parse((string) $e->occurred_at)->toIso8601String(),
            'eta' => $e->eta === null ? null : Carbon::parse((string) $e->eta)->toDateString(), 'note' => $e->note, 'source' => $e->source,
        ];
    }
}
