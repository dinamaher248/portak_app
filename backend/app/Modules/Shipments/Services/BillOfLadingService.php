<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Services;

use App\Modules\Notifications\Services\NotificationDispatcher;
use App\Modules\Roles\Authorization\ActingContext;
use App\Modules\Shipments\Support\Ownership;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Path 2 Bill of Lading (docs/14). Versioned: every customer submission with a NEW form submission creates version N+1;
 * rejected / superseded versions stay as history. The CURRENT version is the highest one; only a verified current B/L lets a
 * quote be issued. A rejected B/L sends the request back to the customer (awaiting_customer) with the reason.
 */
final class BillOfLadingService
{
    public function __construct(private readonly NotificationDispatcher $notifications, private readonly AuditRecorder $audit)
    {
    }

    /** Runs inside the customer's submit transaction. Idempotent per form submission. */
    public function registerFromRequest(object $request): void
    {
        $submissionId = DB::table('shipment_request_forms')->where('request_id', $request->id)->where('role', 'root')->value('submission_id');
        $sub = $submissionId === null ? null : DB::table('form_submissions')->where('id', $submissionId)->first();
        if ($sub === null) {
            throw new ApiDomainException('request_incomplete', 409, __('api.shipments.request_incomplete'));
        }
        $current = DB::table('bills_of_lading')->where('request_id', $request->id)->orderByDesc('version')->first();
        if ($current !== null && $current->submission_id === $submissionId) {
            if ($current->status === 'rejected') {
                throw new ApiDomainException('bl_unchanged', 409, __('api.bl.bl_unchanged')); // a rejected B/L must be corrected, not resent as is
            }

            return;
        }
        $answers = (array) json_decode((string) $sub->answers, true);
        $fileId = DB::table('form_submission_files')->where('submission_id', $submissionId)->where('field_key', config('portak_sourcing.bl.file_field'))->value('file_id');
        $number = trim((string) ($answers['bl_number'] ?? ''));
        if ($fileId === null || $number === '') {
            throw new ApiDomainException('request_incomplete', 409, __('api.shipments.request_incomplete'));
        }

        try {
            DB::transaction(function () use ($request, $current, $submissionId, $fileId, $number, $answers): void {
                if ($current !== null && in_array($current->status, ['uploaded', 'under_review'], true)) {
                    DB::table('bills_of_lading')->where('id', $current->id)->update(['status' => 'superseded', 'updated_at' => now()]);
                }
                $id = (string) Str::uuid();
                DB::table('bills_of_lading')->insert([
                    'id' => $id, 'request_id' => $request->id, 'version' => ($current === null ? 0 : (int) $current->version) + 1, 'customer_id' => $request->customer_id,
                    'organization_id' => $request->organization_id, 'submission_id' => $submissionId, 'file_id' => $fileId, 'bl_number' => mb_substr(strtoupper($number), 0, 60),
                    'port_of_loading' => $answers['port_of_loading'] ?? null, 'port_of_discharge' => $answers['port_of_discharge'] ?? null,
                    'eta' => $answers['expected_arrival'] ?? null, 'goods_description' => isset($answers['goods_description']) ? mb_substr((string) $answers['goods_description'], 0, 1000) : null,
                    'status' => 'uploaded', 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->audit->record('bl.uploaded', ['actor_user_id' => $request->customer_id, 'request_id' => (string) $request->id, 'document_id' => $id, 'file_id' => (string) $fileId]);
            });
        } catch (UniqueConstraintViolationException) {
            throw new ApiDomainException('bl_duplicate', 409, __('api.bl.bl_duplicate'));
        }
    }

    // ------------------------------------------------------------------ customer

    /** @return list<array<string, mixed>> versions, newest first */
    public function listForCustomer(ActingContext $context, string $requestId): array
    {
        $request = Str::isUuid($requestId) ? DB::table('shipment_requests')->where('id', $requestId)->first() : null;
        if ($request === null || ! Ownership::allows($request, $context)) {
            throw new ApiDomainException('request_not_found', 404, __('api.shipments.request_not_found'));
        }

        return DB::table('bills_of_lading')->where('request_id', $requestId)->orderByDesc('version')->pluck('id')->map(fn ($id): array => $this->present((string) $id))->all();
    }

    // ------------------------------------------------------------------ staff

    /** @return list<array<string, mixed>> */
    public function staffList(?string $status, ?string $requestId, int $limit): array
    {
        return DB::table('bills_of_lading')->when($status, fn ($q, $v) => $q->where('status', (string) $v))
            ->when($requestId, fn ($q, $v) => $q->where('request_id', (string) $v))->orderByDesc('created_at')->limit($limit)->pluck('id')
            ->map(fn ($id): array => $this->present((string) $id))->all();
    }

    /** @return array<string, mixed> */
    public function staffShow(string $id): array
    {
        if (! Str::isUuid($id) || ! DB::table('bills_of_lading')->where('id', $id)->exists()) {
            throw new ApiDomainException('bl_not_found', 404, __('api.bl.bl_not_found'));
        }

        return $this->present($id);
    }

    public function startReview(int $actorId, string $id): array
    {
        return DB::transaction(function () use ($actorId, $id): array {
            [, $bl] = $this->lockCurrent($id);
            if ($bl->status !== 'uploaded') {
                throw new ApiDomainException('bl_not_reviewable', 409, __('api.bl.bl_not_reviewable'));
            }
            DB::table('bills_of_lading')->where('id', $id)->update(['status' => 'under_review', 'reviewed_by' => $actorId, 'updated_at' => now()]);
            $this->audit->record('bl.review_started', ['actor_user_id' => $actorId, 'request_id' => (string) $bl->request_id, 'document_id' => $id]);

            return $this->present($id);
        });
    }

    /**
     * Operations confirm the B/L (and correct its data). The carrier is required; with the B/L number it must be unique among live versions.
     *
     * @param  array<string, mixed>  $d  carrier, vessel, voyage, port_of_loading, port_of_discharge, etd, eta, consignee, containers[]
     */
    public function verify(int $actorId, string $id, array $d): array
    {
        return DB::transaction(function () use ($actorId, $id, $d): array {
            [$request, $bl] = $this->lockCurrent($id);
            $this->assertReviewable($request, $bl);
            $set = ['carrier' => mb_substr(trim((string) $d['carrier']), 0, 100)];
            foreach (['vessel' => 100, 'voyage' => 60, 'port_of_loading' => 100, 'port_of_discharge' => 100, 'consignee' => 150] as $col => $max) {
                if (array_key_exists($col, $d)) {
                    $set[$col] = $d[$col] === null ? null : mb_substr((string) $d[$col], 0, $max);
                }
            }
            foreach (['etd', 'eta'] as $col) {
                if (array_key_exists($col, $d)) {
                    $set[$col] = $d[$col];
                }
            }
            $containers = array_values((array) ($d['containers'] ?? []));
            if (count($containers) > (int) config('portak_sourcing.bl.max_containers')) {
                throw new ApiDomainException('bl_invalid', 422, __('api.bl.bl_invalid'));
            }

            try {
                DB::transaction(function () use ($id, $set, $containers, $actorId): void {
                    DB::table('bl_containers')->where('bill_of_lading_id', $id)->delete();
                    foreach ($containers as $c) {
                        DB::table('bl_containers')->insert([
                            'bill_of_lading_id' => $id, 'container_number' => strtoupper((string) $c['number']), 'container_type' => $c['type'] ?? null,
                            'seal_number' => $c['seal'] ?? null, 'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                    DB::table('bills_of_lading')->where('id', $id)->update($set + ['status' => 'verified', 'rejection_reason' => null, 'reviewed_by' => $actorId, 'reviewed_at' => now(), 'updated_at' => now()]);
                });
            } catch (UniqueConstraintViolationException) {
                throw new ApiDomainException('bl_duplicate', 409, __('api.bl.bl_duplicate'));
            }
            $this->audit->record('bl.verified', ['actor_user_id' => $actorId, 'request_id' => (string) $bl->request_id, 'document_id' => $id]);
            $this->notifications->notify((int) $bl->customer_id, 'bl_verified', ['reference' => (string) $request->reference, 'request_id' => (string) $request->id], $bl->organization_id === null ? null : (int) $bl->organization_id);

            return $this->present($id);
        });
    }

    /** Rejects the B/L and returns the request to the customer with the reason (they correct and resubmit: a new version). */
    public function reject(int $actorId, string $id, string $reason): array
    {
        return DB::transaction(function () use ($actorId, $id, $reason): array {
            [$request, $bl] = $this->lockCurrent($id);
            $this->assertReviewable($request, $bl);
            DB::table('bills_of_lading')->where('id', $id)->update(['status' => 'rejected', 'rejection_reason' => mb_substr($reason, 0, 300), 'reviewed_by' => $actorId, 'reviewed_at' => now(), 'updated_at' => now()]);
            DB::table('shipment_requests')->where('id', $request->id)->update(['status' => 'awaiting_customer', 'staff_message' => mb_substr($reason, 0, 500), 'updated_at' => now()]);
            DB::table('customer_quotes')->where('request_id', $request->id)->where('status', 'draft')->update(['status' => 'withdrawn', 'updated_at' => now()]);
            $this->audit->record('bl.rejected', ['actor_user_id' => $actorId, 'request_id' => (string) $request->id, 'document_id' => $id]);
            $this->notifications->notify((int) $bl->customer_id, 'bl_rejected', ['reference' => (string) $request->reference, 'request_id' => (string) $request->id], $bl->organization_id === null ? null : (int) $bl->organization_id);

            return $this->present($id);
        });
    }

    // ------------------------------------------------------------------ internals

    /** @return array{0: object, 1: object} request, B/L (both locked); only the CURRENT version can be reviewed */
    private function lockCurrent(string $id): array
    {
        $head = Str::isUuid($id) ? DB::table('bills_of_lading')->where('id', $id)->first() : null;
        if ($head === null) {
            throw new ApiDomainException('bl_not_found', 404, __('api.bl.bl_not_found'));
        }
        $request = DB::table('shipment_requests')->where('id', $head->request_id)->lockForUpdate()->first();
        $bl = DB::table('bills_of_lading')->where('id', $id)->lockForUpdate()->first();
        if ((int) $bl->version !== (int) DB::table('bills_of_lading')->where('request_id', $bl->request_id)->max('version')) {
            throw new ApiDomainException('bl_not_reviewable', 409, __('api.bl.bl_not_reviewable'));
        }

        return [$request, $bl];
    }

    private function assertReviewable(object $request, object $bl): void
    {
        if (! in_array($bl->status, ['uploaded', 'under_review'], true) || $request->status !== 'in_review') {
            throw new ApiDomainException('bl_not_reviewable', 409, __('api.bl.bl_not_reviewable'));
        }
    }

    /** @return array<string, mixed> */
    private function present(string $id): array
    {
        $b = DB::table('bills_of_lading')->where('id', $id)->first();
        $containers = DB::table('bl_containers')->where('bill_of_lading_id', $id)->orderBy('id')->get()
            ->map(fn ($c): array => ['number' => $c->container_number, 'type' => $c->container_type, 'seal' => $c->seal_number])->all();

        return [
            'id' => $b->id, 'request_id' => $b->request_id, 'version' => (int) $b->version, 'status' => $b->status, 'file_id' => $b->file_id,
            'bl_number' => $b->bl_number, 'carrier' => $b->carrier === '' ? null : $b->carrier, 'vessel' => $b->vessel, 'voyage' => $b->voyage,
            'port_of_loading' => $b->port_of_loading, 'port_of_discharge' => $b->port_of_discharge,
            'etd' => $b->etd === null ? null : Carbon::parse((string) $b->etd)->toDateString(), 'eta' => $b->eta === null ? null : Carbon::parse((string) $b->eta)->toDateString(),
            'consignee' => $b->consignee, 'goods_description' => $b->goods_description, 'rejection_reason' => $b->rejection_reason, 'containers' => $containers,
            'reviewed_at' => $b->reviewed_at === null ? null : Carbon::parse((string) $b->reviewed_at)->toIso8601String(),
            'created_at' => Carbon::parse((string) $b->created_at)->toIso8601String(),
        ];
    }
}
