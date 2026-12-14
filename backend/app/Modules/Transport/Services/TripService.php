<?php

declare(strict_types=1);

namespace App\Modules\Transport\Services;

use App\Modules\Notifications\Services\NotificationDispatcher;
use App\Modules\Shipments\Services\ShipmentLifecycleService;
use App\Modules\Transport\Support\OrgUsers;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A trip = one driver + one vehicle of the accepting company for one job. Assigning is NOT accepting: the driver
 * answers. A rejection returns the job to the company (deadline unchanged); a deadline lapse returns it to the office.
 * The shipment stages transport_assigned / inland_in_transit / delivered are written here, through the lifecycle service.
 */
final class TripService
{
    public function __construct(
        private readonly NotificationDispatcher $notifications,
        private readonly ShipmentLifecycleService $lifecycle,
        private readonly AuditRecorder $audit,
    ) {
    }

    public function assign(int $actorId, int $orgId, string $jobId, int $driverId, int $vehicleId): array
    {
        return DB::transaction(function () use ($actorId, $orgId, $jobId, $driverId, $vehicleId): array {
            $job = Str::isUuid($jobId) ? DB::table('transport_jobs')->where('id', $jobId)->lockForUpdate()->first() : null;
            $offer = $job === null ? null : DB::table('transport_job_offers')->where('job_id', $jobId)->where('organization_id', $orgId)->where('status', 'company_accepted')->first();
            if ($job === null || $offer === null) {
                throw new ApiDomainException('job_not_found', 404, __('api.transport.job_not_found'));
            }
            if ($job->status !== 'awaiting_driver_assignment') {
                throw new ApiDomainException('job_not_assignable', 409, __('api.transport.job_not_assignable'));
            }
            if ($job->driver_assignment_deadline_at !== null && Carbon::parse((string) $job->driver_assignment_deadline_at)->isPast()) {
                throw new ApiDomainException('assignment_deadline_passed', 409, __('api.transport.assignment_deadline_passed'));
            }
            $driver = DB::table('transport_drivers')->where('id', $driverId)->where('organization_id', $orgId)->where('status', 'active')->first();
            $vehicle = DB::table('vehicles')->where('id', $vehicleId)->where('organization_id', $orgId)->where('status', 'active')->first();
            if ($driver === null || $vehicle === null) {
                throw new ApiDomainException('driver_or_vehicle_not_available', 422, __('api.transport.driver_or_vehicle_not_available'));
            }
            if ($driver->licence_expiry !== null && Carbon::parse((string) $driver->licence_expiry)->endOfDay()->isPast()) {
                throw new ApiDomainException('driver_licence_expired', 422, __('api.transport.driver_licence_expired'));
            }
            $tripId = (string) Str::uuid();
            DB::table('trips')->insert([
                'id' => $tripId, 'organization_id' => $orgId, 'job_id' => $jobId, 'offer_id' => $offer->id, 'vehicle_id' => $vehicleId, 'driver_id' => $driverId,
                'status' => 'pending_driver_response', 'assigned_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('transport_jobs')->where('id', $jobId)->update(['status' => 'awaiting_driver_response', 'updated_at' => now()]);
            $this->audit->record('transport.trip.assigned', ['actor_user_id' => $actorId, 'job_id' => $jobId, 'trip_id' => $tripId, 'driver_id' => $driverId, 'vehicle_id' => $vehicleId]);
            $tracking = (string) DB::table('shipments')->where('id', $job->shipment_id)->value('tracking_number');
            $this->notifications->notify((int) $driver->user_id, 'transport_trip_assigned', ['tracking_number' => $tracking, 'trip_id' => $tripId], $orgId);

            return $this->present($tripId);
        });
    }

    public function respond(int $userId, string $tripId, bool $accept, ?string $reason): array
    {
        return DB::transaction(function () use ($userId, $tripId, $accept, $reason): array {
            [$trip, $job, $driver] = $this->mine($userId, $tripId, true);
            if ($trip->status !== 'pending_driver_response') {
                throw new ApiDomainException('trip_not_awaiting_response', 409, __('api.transport.trip_not_awaiting_response'));
            }
            DB::table('trip_driver_responses')->insert([
                'trip_id' => $tripId, 'driver_id' => $driver->id, 'response' => $accept ? 'accepted' : 'rejected',
                'reason' => $reason === null ? null : mb_substr($reason, 0, 300), 'created_at' => now(),
            ]);
            if ($accept) {
                DB::table('trips')->where('id', $tripId)->update(['status' => 'driver_accepted', 'updated_at' => now()]);
                DB::table('transport_jobs')->where('id', $job->id)->update(['status' => 'driver_confirmed', 'updated_at' => now()]);
                $this->lifecycle->advanceBySystem($userId, (string) $job->shipment_id, 'transport_assigned', null);
            } else {
                DB::table('trips')->where('id', $tripId)->update(['status' => 'driver_rejected', 'updated_at' => now()]);
                // Back to the company, deadline unchanged (O41): it picks another driver while the clock runs.
                DB::table('transport_jobs')->where('id', $job->id)->update(['status' => 'awaiting_driver_assignment', 'updated_at' => now()]);
                $tracking = (string) DB::table('shipments')->where('id', $job->shipment_id)->value('tracking_number');
                foreach (OrgUsers::withRoles((int) $trip->organization_id, ['transport_owner', 'transport_dispatcher']) as $uid) {
                    $this->notifications->notify($uid, 'transport_trip_rejected', ['tracking_number' => $tracking, 'trip_id' => $tripId], (int) $trip->organization_id);
                }
            }
            $this->audit->record($accept ? 'transport.trip.accepted' : 'transport.trip.rejected', ['actor_user_id' => $userId, 'trip_id' => $tripId, 'job_id' => (string) $job->id]);

            return $this->present($tripId);
        });
    }

    public function start(int $userId, string $tripId): array
    {
        return DB::transaction(function () use ($userId, $tripId): array {
            [$trip, $job] = $this->mine($userId, $tripId, true);
            if ($trip->status !== 'driver_accepted') {
                throw new ApiDomainException('trip_not_startable', 409, __('api.transport.trip_not_startable'));
            }
            DB::table('trips')->where('id', $tripId)->update(['status' => 'in_transit', 'started_at' => now(), 'updated_at' => now()]);
            DB::table('transport_jobs')->where('id', $job->id)->update(['status' => 'in_transit', 'updated_at' => now()]);
            $this->lifecycle->advanceBySystem($userId, (string) $job->shipment_id, 'inland_in_transit', null);
            $this->audit->record('transport.trip.started', ['actor_user_id' => $userId, 'trip_id' => $tripId, 'job_id' => (string) $job->id]);

            return $this->present($tripId);
        });
    }

    /** Delivery needs a proof: the recipient's name is required; a note and a photo are optional (Flutter DeliveryProof). */
    public function deliver(int $userId, string $tripId, string $recipient, ?string $note, ?string $proofFileId): array
    {
        return DB::transaction(function () use ($userId, $tripId, $recipient, $note, $proofFileId): array {
            [$trip, $job, $driver] = $this->mine($userId, $tripId, true);
            if ($trip->status !== 'in_transit') {
                throw new ApiDomainException('trip_not_deliverable', 409, __('api.transport.trip_not_deliverable'));
            }
            if ($proofFileId !== null) {
                $file = Str::isUuid($proofFileId) ? DB::table('stored_files')->where('id', $proofFileId)->first() : null;
                if ($file === null || $file->purpose !== 'delivery_proof' || $file->status !== 'available' || (int) $file->owner_user_id !== $userId
                    || DB::table('delivery_confirmations')->where('proof_file_id', $proofFileId)->exists()) {
                    throw new ApiDomainException('proof_file_invalid', 422, __('api.transport.proof_file_invalid'));
                }
            }
            DB::table('delivery_confirmations')->insert([
                'trip_id' => $tripId, 'shipment_id' => $job->shipment_id, 'confirmed_by_driver_id' => $driver->id, 'recipient_name' => mb_substr(trim($recipient), 0, 120),
                'note' => $note === null ? null : mb_substr($note, 0, 500), 'proof_file_id' => $proofFileId, 'confirmed_at' => now(),
            ]);
            DB::table('trips')->where('id', $tripId)->update(['status' => 'delivered', 'delivered_at' => now(), 'updated_at' => now()]);
            DB::table('transport_jobs')->where('id', $job->id)->update(['status' => 'delivered', 'updated_at' => now()]);
            $this->lifecycle->advanceBySystem($userId, (string) $job->shipment_id, 'delivered', null);
            $this->audit->record('transport.trip.delivered', ['actor_user_id' => $userId, 'trip_id' => $tripId, 'job_id' => (string) $job->id]);

            return $this->present($tripId);
        });
    }

    /** @return list<array<string, mixed>> the driver's own trips (Flutter TripRepository.trips(driverId)) */
    public function driverTrips(int $userId, ?string $status): array
    {
        $driver = DB::table('transport_drivers')->where('user_id', $userId)->first();
        if ($driver === null) {
            return [];
        }

        return DB::table('trips')->where('driver_id', $driver->id)->when($status, fn ($q, $v) => $q->where('status', (string) $v))->orderByDesc('created_at')->pluck('id')
            ->map(fn ($id): array => $this->present((string) $id))->all();
    }

    public function driverTrip(int $userId, string $tripId): array
    {
        $this->mine($userId, $tripId, false);

        return $this->present($tripId);
    }

    /** @return list<array<string, mixed>> */
    public function companyTrips(int $orgId, ?string $status): array
    {
        return DB::table('trips')->where('organization_id', $orgId)->when($status, fn ($q, $v) => $q->where('status', (string) $v))->orderByDesc('created_at')->pluck('id')
            ->map(fn ($id): array => $this->present((string) $id))->all();
    }

    // ------------------------------------------------------------------ helpers

    /** @return array{0: object, 1: object, 2: object} trip, job, driver — the trip must belong to this driver */
    private function mine(int $userId, string $tripId, bool $lock): array
    {
        $q = Str::isUuid($tripId) ? DB::table('trips')->where('id', $tripId) : null;
        $trip = $q === null ? null : ($lock ? $q->lockForUpdate()->first() : $q->first());
        $driver = DB::table('transport_drivers')->where('user_id', $userId)->first();
        if ($trip === null || $driver === null || (int) $trip->driver_id !== (int) $driver->id) {
            throw new ApiDomainException('trip_not_found', 404, __('api.transport.trip_not_found'));
        }
        $job = DB::table('transport_jobs')->where('id', $trip->job_id)->first();

        return [$trip, $job, $driver];
    }

    /** @return array<string, mixed> */
    private function present(string $tripId): array
    {
        $t = DB::table('trips')->where('id', $tripId)->first();
        $job = DB::table('transport_jobs')->where('id', $t->job_id)->first();
        $s = DB::table('shipments')->where('id', $job->shipment_id)->first(['id', 'tracking_number', 'status']);
        $v = DB::table('vehicles')->where('id', $t->vehicle_id)->first();
        $d = DB::table('transport_drivers')->where('id', $t->driver_id)->first();
        $c = DB::table('delivery_confirmations')->where('trip_id', $tripId)->first();
        $iso = fn ($x): ?string => $x === null ? null : Carbon::parse((string) $x)->toIso8601String();

        return [
            'id' => $t->id, 'status' => $t->status, 'job_id' => $job->id, 'job_status' => $job->status,
            'shipment' => ['id' => $s?->id, 'tracking_number' => $s?->tracking_number, 'status' => $s?->status],
            'origin' => $job->origin, 'destination' => $job->destination,
            'driver' => ['id' => (int) $d->id, 'user_id' => (int) $d->user_id], 'vehicle' => ['id' => (int) $v->id, 'plate_number' => $v->plate_number, 'type' => $v->type],
            'started_at' => $iso($t->started_at), 'delivered_at' => $iso($t->delivered_at),
            'delivery' => $c === null ? null : ['recipient_name' => $c->recipient_name, 'note' => $c->note, 'proof_file_id' => $c->proof_file_id, 'confirmed_at' => $iso($c->confirmed_at)],
            'responses' => DB::table('trip_driver_responses')->where('trip_id', $tripId)->orderBy('id')->get()->map(fn ($r): array => ['response' => $r->response, 'reason' => $r->reason, 'at' => $iso($r->created_at)])->all(),
        ];
    }
}
