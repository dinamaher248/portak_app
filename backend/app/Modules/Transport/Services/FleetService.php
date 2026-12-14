<?php

declare(strict_types=1);

namespace App\Modules\Transport\Services;

use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Facades\DB;

/** A transport company's own vehicles and registered drivers (RLS: the company only). */
final class FleetService
{
    public function __construct(private readonly AuditRecorder $audit)
    {
    }

    /** @return list<array<string, mixed>> */
    public function vehicles(int $orgId): array
    {
        return DB::table('vehicles')->where('organization_id', $orgId)->orderBy('plate_number')->get()->map(fn ($v): array => $this->vehicle($v))->all();
    }

    /** @param array<string, mixed> $d */
    public function createVehicle(int $actorId, int $orgId, array $d): array
    {
        if (DB::table('vehicles')->where('organization_id', $orgId)->where('plate_number', $d['plate_number'])->exists()) {
            throw new ApiDomainException('vehicle_exists', 409, __('api.transport.vehicle_exists'));
        }
        $id = DB::table('vehicles')->insertGetId([
            'organization_id' => $orgId, 'plate_number' => $d['plate_number'], 'type' => $d['type'], 'capacity_kg' => $d['capacity_kg'] ?? null,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit->record('transport.vehicle.created', ['actor_user_id' => $actorId, 'vehicle_id' => $id]);

        return $this->vehicle(DB::table('vehicles')->where('id', $id)->first());
    }

    /** @param array<string, mixed> $d */
    public function updateVehicle(int $actorId, int $orgId, int $id, array $d): array
    {
        $row = DB::table('vehicles')->where('id', $id)->where('organization_id', $orgId)->first() ?? throw new ApiDomainException('vehicle_not_found', 404, __('api.transport.vehicle_not_found'));
        $patch = array_intersect_key($d, array_flip(['type', 'capacity_kg', 'status']));
        if ($patch !== []) {
            DB::table('vehicles')->where('id', $row->id)->update($patch + ['updated_at' => now()]);
            $this->audit->record('transport.vehicle.updated', ['actor_user_id' => $actorId, 'vehicle_id' => $id]);
        }

        return $this->vehicle(DB::table('vehicles')->where('id', $id)->first());
    }

    /** @return list<array<string, mixed>> */
    public function drivers(int $orgId): array
    {
        return DB::table('transport_drivers as d')->leftJoin('users as u', 'u.id', '=', 'd.user_id')->where('d.organization_id', $orgId)->orderBy('d.id')
            ->get(['d.*', 'u.name as user_name'])->map(fn ($d): array => $this->driver($d))->all();
    }

    /** @param array<string, mixed> $d */
    public function registerDriver(int $actorId, int $orgId, array $d): array
    {
        $userId = (int) $d['user_id'];
        // The person must already hold an ACTIVE `driver` membership in this company (granted through Organizations).
        $isDriver = DB::table('organization_memberships as m')->join('roles as r', 'r.id', '=', 'm.role_id')
            ->where('m.organization_id', $orgId)->where('m.user_id', $userId)->where('m.status', 'active')->where('r.key', 'driver')->exists();
        if (! $isDriver) {
            throw new ApiDomainException('driver_not_a_member', 422, __('api.transport.driver_not_a_member'));
        }
        if (DB::table('transport_drivers')->where('user_id', $userId)->exists()) {
            throw new ApiDomainException('driver_exists', 409, __('api.transport.driver_exists'));
        }
        $id = DB::table('transport_drivers')->insertGetId([
            'organization_id' => $orgId, 'user_id' => $userId, 'licence_no' => $d['licence_no'] ?? null, 'licence_expiry' => $d['licence_expiry'] ?? null,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit->record('transport.driver.registered', ['actor_user_id' => $actorId, 'driver_id' => $id]);

        return $this->driver(DB::table('transport_drivers as d')->leftJoin('users as u', 'u.id', '=', 'd.user_id')->where('d.id', $id)->first(['d.*', 'u.name as user_name']));
    }

    /** @param array<string, mixed> $d */
    public function updateDriver(int $actorId, int $orgId, int $id, array $d): array
    {
        $row = DB::table('transport_drivers')->where('id', $id)->where('organization_id', $orgId)->first() ?? throw new ApiDomainException('driver_not_found', 404, __('api.transport.driver_not_found'));
        $patch = array_intersect_key($d, array_flip(['licence_no', 'licence_expiry', 'status']));
        if ($patch !== []) {
            DB::table('transport_drivers')->where('id', $row->id)->update($patch + ['updated_at' => now()]);
            $this->audit->record('transport.driver.updated', ['actor_user_id' => $actorId, 'driver_id' => $id]);
        }

        return $this->driver(DB::table('transport_drivers as d')->leftJoin('users as u', 'u.id', '=', 'd.user_id')->where('d.id', $id)->first(['d.*', 'u.name as user_name']));
    }

    private function vehicle(object $v): array
    {
        return ['id' => (int) $v->id, 'plate_number' => $v->plate_number, 'type' => $v->type, 'capacity_kg' => $v->capacity_kg === null ? null : (int) $v->capacity_kg, 'status' => $v->status];
    }

    private function driver(object $d): array
    {
        return ['id' => (int) $d->id, 'user_id' => (int) $d->user_id, 'name' => $d->user_name ?? null, 'licence_no' => $d->licence_no, 'licence_expiry' => $d->licence_expiry, 'status' => $d->status];
    }
}
