<?php

declare(strict_types=1);

namespace App\Modules\Transport\Services;

use App\Modules\Notifications\Services\NotificationDispatcher;
use App\Modules\Transport\Support\OrgUsers;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Inland transport jobs (docs/12). One job per shipment with `inland_transport` in scope, created when staff move the
 * shipment into the warehouse. Staff offer it to ONE active transport company at a time (targeted, no bidding); the
 * company accepts (final, no counter price: money is Phase 4) and then has a deadline to assign a driver and vehicle.
 */
final class TransportJobService
{
    public const OFFERABLE = ['pending_offer', 'reassignment_required'];

    public function __construct(private readonly NotificationDispatcher $notifications, private readonly AuditRecorder $audit)
    {
    }

    public function minutes(): int
    {
        $row = DB::table('transport_settings')->where('id', 1)->first();

        return $row !== null ? (int) $row->driver_assignment_minutes : (int) config('portak_transport.default_assignment_minutes', 30);
    }

    /** @return array{driver_assignment_minutes: int} */
    public function settings(): array
    {
        return ['driver_assignment_minutes' => $this->minutes()];
    }

    /** @return array{driver_assignment_minutes: int} */
    public function updateSettings(int $actorId, int $minutes): array
    {
        $exists = DB::table('transport_settings')->where('id', 1)->exists();
        $exists
            ? DB::table('transport_settings')->where('id', 1)->update(['driver_assignment_minutes' => $minutes, 'updated_by' => $actorId, 'updated_at' => now()])
            : DB::table('transport_settings')->insert(['id' => 1, 'driver_assignment_minutes' => $minutes, 'updated_by' => $actorId, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit->record('transport.settings.updated', ['actor_user_id' => $actorId, 'minutes' => $minutes]);

        return $this->settings();
    }

    /** Idempotent. Called in the staff context when a shipment with inland transport reaches the warehouse. */
    public function createForShipment(string $shipmentId): void
    {
        if (DB::table('transport_jobs')->where('shipment_id', $shipmentId)->exists()) {
            return;
        }
        $id = (string) Str::uuid();
        DB::table('transport_jobs')->insert(['id' => $id, 'shipment_id' => $shipmentId, 'status' => 'pending_offer', 'created_at' => now(), 'updated_at' => now()]);
        $this->audit->record('transport.job.created', ['shipment_id' => $shipmentId, 'job_id' => $id]);
    }

    // ------------------------------------------------------------------ staff

    /** @return list<array<string, mixed>> */
    public function staffList(?string $status, int $limit): array
    {
        return DB::table('transport_jobs')->when($status, fn ($q, $v) => $q->where('status', (string) $v))->orderByDesc('created_at')->limit($limit)->pluck('id')
            ->map(fn ($id): array => $this->staffShow((string) $id))->all();
    }

    /** @return array<string, mixed> */
    public function staffShow(string $id): array
    {
        $job = $this->find($id);
        $offers = DB::table('transport_job_offers as o')->leftJoin('organizations as g', 'g.id', '=', 'o.organization_id')->where('o.job_id', $id)->orderBy('o.sequence_no')
            ->get(['o.*', 'g.name as organization_name'])->map(fn ($o): array => [
                'id' => (int) $o->id, 'sequence_no' => (int) $o->sequence_no, 'organization_id' => (int) $o->organization_id, 'organization_name' => $o->organization_name,
                'status' => $o->status, 'decline_reason' => $o->decline_reason, 'driver_assignment_deadline_at' => $this->iso($o->driver_assignment_deadline_at),
                'offered_at' => $this->iso($o->offered_at), 'responded_at' => $this->iso($o->responded_at),
            ])->all();

        return $this->present($job) + ['offers' => $offers, 'trips' => $this->tripsOf($id)];
    }

    public function offer(int $actorId, string $jobId, int $organizationId): array
    {
        return DB::transaction(function () use ($actorId, $jobId, $organizationId): array {
            $job = $this->lock($jobId);
            if (! in_array($job->status, self::OFFERABLE, true)) {
                throw new ApiDomainException('job_not_offerable', 409, __('api.transport.job_not_offerable'));
            }
            $shipment = DB::table('shipments')->where('id', $job->shipment_id)->first();
            if ($shipment->status !== 'in_warehouse') {
                throw new ApiDomainException('shipment_not_ready_for_transport', 409, __('api.transport.shipment_not_ready_for_transport'));
            }
            $org = DB::table('organizations')->where('id', $organizationId)->first();
            if ($org === null || $org->type !== 'transport_company' || $org->status !== 'active') {
                throw new ApiDomainException('company_not_eligible', 422, __('api.transport.company_not_eligible'));
            }
            if (DB::table('transport_job_offers')->where('job_id', $jobId)->where('organization_id', $organizationId)->whereIn('status', ['declined', 'expired', 'lapsed'])->exists()) {
                throw new ApiDomainException('company_already_tried', 409, __('api.transport.company_already_tried'));
            }
            $seq = (int) DB::table('transport_job_offers')->where('job_id', $jobId)->max('sequence_no') + 1;
            DB::table('transport_job_offers')->insert([
                'job_id' => $jobId, 'organization_id' => $organizationId, 'sequence_no' => $seq, 'status' => 'pending', 'offered_by' => $actorId,
                'offered_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('transport_jobs')->where('id', $jobId)->update(['status' => 'offered', 'driver_assignment_deadline_at' => null, 'updated_at' => now()]);
            $this->audit->record('transport.job.offered', ['actor_user_id' => $actorId, 'job_id' => $jobId, 'target_organization_id' => $organizationId]);
            foreach (OrgUsers::withRoles($organizationId, ['transport_owner', 'transport_dispatcher']) as $uid) {
                $this->notifications->notify($uid, 'transport_offer_received', ['tracking_number' => (string) $shipment->tracking_number, 'job_id' => $jobId], $organizationId);
            }

            return $this->staffShow($jobId);
        });
    }

    public function withdraw(int $actorId, string $jobId): array
    {
        return DB::transaction(function () use ($actorId, $jobId): array {
            $job = $this->lock($jobId);
            $offer = DB::table('transport_job_offers')->where('job_id', $jobId)->where('status', 'pending')->lockForUpdate()->first();
            if ($offer === null || $job->status !== 'offered') {
                throw new ApiDomainException('no_pending_offer', 409, __('api.transport.no_pending_offer'));
            }
            DB::table('transport_job_offers')->where('id', $offer->id)->update(['status' => 'withdrawn', 'responded_at' => now(), 'updated_at' => now()]);
            DB::table('transport_jobs')->where('id', $jobId)->update(['status' => 'pending_offer', 'updated_at' => now()]);
            $this->audit->record('transport.job.offer_withdrawn', ['actor_user_id' => $actorId, 'job_id' => $jobId, 'offer_id' => (int) $offer->id]);

            return $this->staffShow($jobId);
        });
    }

    // ------------------------------------------------------------------ company

    /** @return list<array<string, mixed>> */
    public function companyList(int $orgId, ?string $status): array
    {
        $ids = DB::table('transport_job_offers as o')->join('transport_jobs as j', 'j.id', '=', 'o.job_id')->where('o.organization_id', $orgId)
            ->whereIn('o.status', ['pending', 'company_accepted'])->when($status, fn ($q, $v) => $q->where('j.status', (string) $v))->orderByDesc('o.offered_at')->pluck('j.id');

        return $ids->map(fn ($id): array => $this->companyShow($orgId, (string) $id))->all();
    }

    /** @return array<string, mixed> */
    public function companyShow(int $orgId, string $id): array
    {
        $job = $this->find($id);
        $offer = DB::table('transport_job_offers')->where('job_id', $id)->where('organization_id', $orgId)->whereIn('status', ['pending', 'company_accepted'])->first();
        if ($offer === null) {
            throw new ApiDomainException('job_not_found', 404, __('api.transport.job_not_found'));
        }

        return $this->present($job) + [
            'offer' => ['id' => (int) $offer->id, 'status' => $offer->status, 'driver_assignment_deadline_at' => $this->iso($offer->driver_assignment_deadline_at)],
            'trips' => array_values(array_filter($this->tripsOf($id), fn (array $t): bool => $t['organization_id'] === $orgId)),
        ];
    }

    /** The company's answer: accept is final (no counter price) and starts the driver-assignment clock. */
    public function respond(int $actorId, int $orgId, string $jobId, bool $accept, ?string $reason): array
    {
        return DB::transaction(function () use ($actorId, $orgId, $jobId, $accept, $reason): array {
            $job = $this->lock($jobId);
            $offer = DB::table('transport_job_offers')->where('job_id', $jobId)->where('organization_id', $orgId)->where('status', 'pending')->lockForUpdate()->first();
            if ($offer === null || $job->status !== 'offered') {
                throw new ApiDomainException('offer_not_pending', 409, __('api.transport.offer_not_pending'));
            }
            if ($accept) {
                $deadline = now()->addMinutes($this->minutes());
                DB::table('transport_job_offers')->where('id', $offer->id)->update(['status' => 'company_accepted', 'responded_at' => now(), 'driver_assignment_deadline_at' => $deadline, 'updated_at' => now()]);
                DB::table('transport_jobs')->where('id', $jobId)->update(['status' => 'awaiting_driver_assignment', 'driver_assignment_deadline_at' => $deadline, 'updated_at' => now()]);
            } else {
                DB::table('transport_job_offers')->where('id', $offer->id)->update(['status' => 'declined', 'responded_at' => now(), 'decline_reason' => $reason === null ? null : mb_substr($reason, 0, 300), 'updated_at' => now()]);
                DB::table('transport_jobs')->where('id', $jobId)->update(['status' => 'pending_offer', 'updated_at' => now()]);
            }
            $this->audit->record($accept ? 'transport.job.accepted' : 'transport.job.declined', ['actor_user_id' => $actorId, 'job_id' => $jobId, 'offer_id' => (int) $offer->id]);

            return $this->companyShowAfter($orgId, $jobId);
        });
    }

    // ------------------------------------------------------------------ expiry (scheduler)

    /** Company accepted but did not assign a driver in time: the offer lapses and the job returns to the office queue. */
    public function expire(): int
    {
        $n = 0;
        $ids = DB::table('transport_jobs')->where('status', 'awaiting_driver_assignment')->where('driver_assignment_deadline_at', '<', now())->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id, &$n): void {
                $job = $this->lock((string) $id);
                if ($job->status !== 'awaiting_driver_assignment' || $job->driver_assignment_deadline_at === null || Carbon::parse((string) $job->driver_assignment_deadline_at)->isFuture()) {
                    return;
                }
                $offer = DB::table('transport_job_offers')->where('job_id', $id)->where('status', 'company_accepted')->lockForUpdate()->first();
                if ($offer !== null) {
                    DB::table('transport_job_offers')->where('id', $offer->id)->update(['status' => 'lapsed', 'updated_at' => now()]);
                }
                DB::table('transport_jobs')->where('id', $id)->update([
                    'status' => 'reassignment_required', 'driver_assignment_deadline_at' => null, 'reassignment_count' => DB::raw('reassignment_count + 1'), 'updated_at' => now(),
                ]);
                $this->audit->record('transport.job.lapsed', ['job_id' => (string) $id, 'offer_id' => $offer === null ? null : (int) $offer->id]);
                $n++;
            });
        }

        return $n;
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string, mixed> */
    private function companyShowAfter(int $orgId, string $jobId): array
    {
        $job = $this->find($jobId);
        $offer = DB::table('transport_job_offers')->where('job_id', $jobId)->where('organization_id', $orgId)->orderByDesc('sequence_no')->first();

        return $this->present($job) + ['offer' => ['id' => (int) $offer->id, 'status' => $offer->status, 'driver_assignment_deadline_at' => $this->iso($offer->driver_assignment_deadline_at)], 'trips' => []];
    }

    /** @return list<array<string, mixed>> */
    private function tripsOf(string $jobId): array
    {
        return DB::table('trips')->where('job_id', $jobId)->orderBy('created_at')->orderBy('id')->get()->map(fn ($t): array => [
            'id' => $t->id, 'organization_id' => (int) $t->organization_id, 'driver_id' => (int) $t->driver_id, 'vehicle_id' => (int) $t->vehicle_id, 'status' => $t->status,
            'started_at' => $this->iso($t->started_at), 'delivered_at' => $this->iso($t->delivered_at),
        ])->all();
    }

    /** @return array<string, mixed> */
    private function present(object $job): array
    {
        $s = DB::table('shipments')->where('id', $job->shipment_id)->first(['tracking_number', 'country_code', 'status']);

        return [
            'id' => $job->id, 'shipment_id' => $job->shipment_id, 'tracking_number' => $s?->tracking_number, 'country' => $s?->country_code, 'shipment_status' => $s?->status,
            'origin' => $job->origin, 'destination' => $job->destination, 'status' => $job->status,
            'driver_assignment_deadline_at' => $this->iso($job->driver_assignment_deadline_at), 'reassignment_count' => (int) $job->reassignment_count,
        ];
    }

    private function find(string $id): object
    {
        $row = Str::isUuid($id) ? DB::table('transport_jobs')->where('id', $id)->first() : null;

        return $row ?? throw new ApiDomainException('job_not_found', 404, __('api.transport.job_not_found'));
    }

    private function lock(string $id): object
    {
        $row = Str::isUuid($id) ? DB::table('transport_jobs')->where('id', $id)->lockForUpdate()->first() : null;

        return $row ?? throw new ApiDomainException('job_not_found', 404, __('api.transport.job_not_found'));
    }

    private function iso(mixed $v): ?string
    {
        return $v === null ? null : Carbon::parse((string) $v)->toIso8601String();
    }
}
