<?php

declare(strict_types=1);

namespace App\Modules\Brokers\Services;

use App\Modules\Notifications\Services\NotificationDispatcher;
use App\Modules\Shipments\Services\ShipmentLifecycleService;
use App\Modules\Transport\Support\OrgUsers;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Customs clearance (docs/12). The case follows the document review of the customs office; duties are RECORDED only
 * (no charge, no money: Phase 4). The shipment's customs stages are written here through the lifecycle service.
 *
 * Case: awaiting_assignment -> awaiting_documents -> in_review <-> awaiting_customer -> docs_accepted -> duties_assessed -> cleared
 */
final class ClearanceService
{
    public function __construct(
        private readonly NotificationDispatcher $notifications,
        private readonly ShipmentLifecycleService $lifecycle,
        private readonly AuditRecorder $audit,
    ) {
    }

    /** Runs inside the acceptance transaction (customer context): one case per shipment. */
    public function createForShipment(object $shipment, ?int $customerOrganizationId): void
    {
        if (DB::table('clearance_cases')->where('shipment_id', $shipment->id)->exists()) {
            return;
        }
        $id = (string) Str::uuid();
        DB::table('clearance_cases')->insert([
            'id' => $id, 'shipment_id' => $shipment->id, 'customer_id' => $shipment->customer_id, 'customer_organization_id' => $customerOrganizationId,
            'status' => 'awaiting_assignment', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit->record('clearance.case.created', ['case_id' => $id, 'shipment_id' => (string) $shipment->id]);
    }

    // ------------------------------------------------------------------ licences & eligibility (staff)

    /** @param array<string, mixed> $d */
    public function createLicence(int $actorId, array $d): array
    {
        $org = DB::table('organizations')->where('id', $d['organization_id'])->first();
        if ($org === null || $org->type !== 'customs_office') {
            throw new ApiDomainException('not_a_customs_office', 422, __('api.clearance.not_a_customs_office'));
        }
        if (DB::table('customs_licences')->where('country_code', $d['country_code'])->where('licence_no', $d['licence_no'])->exists()) {
            throw new ApiDomainException('licence_exists', 409, __('api.clearance.licence_exists'));
        }
        $id = DB::table('customs_licences')->insertGetId([
            'organization_id' => $org->id, 'holder_user_id' => $d['holder_user_id'], 'licence_no' => $d['licence_no'], 'issuing_authority' => $d['issuing_authority'],
            'country_code' => $d['country_code'], 'valid_from' => $d['valid_from'], 'valid_to' => $d['valid_to'], 'status' => 'pending',
            'source' => $d['source'] ?? 'own', 'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit->record('clearance.licence.created', ['actor_user_id' => $actorId, 'licence_id' => $id]);

        return $this->licence($id);
    }

    public function setLicenceStatus(int $actorId, int $id, string $status): array
    {
        $row = DB::table('customs_licences')->where('id', $id)->first() ?? throw new ApiDomainException('licence_not_found', 404, __('api.clearance.licence_not_found'));
        if ($status === 'active' && Carbon::parse((string) $row->valid_to)->endOfDay()->isPast()) {
            throw new ApiDomainException('licence_expired', 409, __('api.clearance.licence_expired'));
        }
        DB::table('customs_licences')->where('id', $id)->update(['status' => $status, 'updated_at' => now()]);
        $this->audit->record('clearance.licence.status_changed', ['actor_user_id' => $actorId, 'licence_id' => $id, 'to' => $status]);

        return $this->licence($id);
    }

    /** @return list<array<string, mixed>> */
    public function licences(?int $organizationId): array
    {
        return DB::table('customs_licences')->when($organizationId, fn ($q, $v) => $q->where('organization_id', (int) $v))->orderBy('id')->pluck('id')->map(fn ($id): array => $this->licence((int) $id))->all();
    }

    /** Active office + an active, in-period licence for the shipment's country. */
    public function isEligible(int $organizationId, string $countryCode): bool
    {
        $org = DB::table('organizations')->where('id', $organizationId)->first();
        if ($org === null || $org->type !== 'customs_office' || $org->status !== 'active') {
            return false;
        }

        return DB::table('customs_licences')->where('organization_id', $organizationId)->where('country_code', $countryCode)->where('status', 'active')
            ->whereDate('valid_from', '<=', now()->toDateString())->whereDate('valid_to', '>=', now()->toDateString())->exists();
    }

    // ------------------------------------------------------------------ staff

    /** @return list<array<string, mixed>> */
    public function staffList(?string $status, int $limit): array
    {
        return DB::table('clearance_cases')->when($status, fn ($q, $v) => $q->where('status', (string) $v))->orderByDesc('created_at')->limit($limit)->pluck('id')
            ->map(fn ($id): array => $this->present((string) $id))->all();
    }

    public function staffShow(string $id): array
    {
        return $this->present($this->find($id)->id);
    }

    public function assign(int $actorId, string $caseId, int $organizationId): array
    {
        return DB::transaction(function () use ($actorId, $caseId, $organizationId): array {
            $case = $this->lock($caseId);
            if ($case->status !== 'awaiting_assignment') {
                throw new ApiDomainException('case_not_assignable', 409, __('api.clearance.case_not_assignable'));
            }
            $shipment = DB::table('shipments')->where('id', $case->shipment_id)->first();
            if (! $this->isEligible($organizationId, (string) $shipment->country_code)) {
                throw new ApiDomainException('office_not_eligible', 422, __('api.clearance.office_not_eligible'));
            }
            DB::table('clearance_cases')->where('id', $caseId)->update(['organization_id' => $organizationId, 'status' => 'awaiting_documents', 'assigned_by' => $actorId, 'assigned_at' => now(), 'updated_at' => now()]);
            $this->audit->record('clearance.case.assigned', ['actor_user_id' => $actorId, 'case_id' => $caseId, 'target_organization_id' => $organizationId]);
            $params = ['tracking_number' => (string) $shipment->tracking_number, 'shipment_id' => (string) $shipment->id];
            $this->notifications->notify((int) $case->customer_id, 'clearance_documents_needed', $params, $case->customer_organization_id === null ? null : (int) $case->customer_organization_id);
            foreach (OrgUsers::withRoles($organizationId, ['customs_broker', 'customs_staff']) as $uid) {
                $this->notifications->notify($uid, 'clearance_case_assigned', $params + ['case_id' => $caseId], $organizationId);
            }

            return $this->present($caseId);
        });
    }

    // ------------------------------------------------------------------ customer

    /** @return array<string, mixed>|null */
    public function forShipment(string $shipmentId): ?array
    {
        $id = Str::isUuid($shipmentId) ? DB::table('clearance_cases')->where('shipment_id', $shipmentId)->value('id') : null;

        return $id === null ? null : $this->present((string) $id, false);
    }

    public function uploadDocument(int $userId, string $shipmentId, string $kind, string $fileId): array
    {
        return DB::transaction(function () use ($userId, $shipmentId, $kind, $fileId): array {
            $case = Str::isUuid($shipmentId) ? DB::table('clearance_cases')->where('shipment_id', $shipmentId)->lockForUpdate()->first() : null;
            if ($case === null) {
                throw new ApiDomainException('case_not_found', 404, __('api.clearance.case_not_found'));
            }
            if (! in_array($case->status, ['awaiting_documents', 'awaiting_customer', 'in_review'], true)) {
                throw new ApiDomainException('case_not_accepting_documents', 409, __('api.clearance.case_not_accepting_documents'));
            }
            $file = Str::isUuid($fileId) ? DB::table('stored_files')->where('id', $fileId)->first() : null;
            if ($file === null || $file->purpose !== 'clearance_document' || $file->status !== 'available' || (int) $file->owner_user_id !== $userId
                || DB::table('clearance_documents')->where('file_id', $fileId)->exists()) {
                throw new ApiDomainException('document_file_invalid', 422, __('api.clearance.document_file_invalid'));
            }
            // A new upload of a kind replaces a still-pending one (superseded); rejected/accepted rows stay as history.
            DB::table('clearance_documents')->where('case_id', $case->id)->where('kind', $kind)->where('status', 'pending')->update(['status' => 'superseded', 'updated_at' => now()]);
            DB::table('clearance_documents')->insert(['case_id' => $case->id, 'kind' => $kind, 'file_id' => $fileId, 'status' => 'pending', 'uploaded_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record('clearance.document.uploaded', ['actor_user_id' => $userId, 'case_id' => (string) $case->id]);

            if (in_array($case->status, ['awaiting_documents', 'awaiting_customer'], true) && $this->allRequiredPresent((string) $case->id)) {
                DB::table('clearance_cases')->where('id', $case->id)->update(['status' => 'in_review', 'updated_at' => now()]);
            }

            return $this->present((string) $case->id, false);
        });
    }

    // ------------------------------------------------------------------ customs office

    /** @return list<array<string, mixed>> */
    public function officeList(int $orgId, ?string $status, int $limit): array
    {
        return DB::table('clearance_cases')->where('organization_id', $orgId)->when($status, fn ($q, $v) => $q->where('status', (string) $v))->orderByDesc('created_at')->limit($limit)->pluck('id')
            ->map(fn ($id): array => $this->present((string) $id))->all();
    }

    public function officeShow(int $orgId, string $caseId): array
    {
        return $this->present($this->mine($orgId, $caseId)->id);
    }

    public function reviewDocument(int $actorId, int $orgId, string $caseId, int $documentId, bool $accept, ?string $reason): array
    {
        return DB::transaction(function () use ($actorId, $orgId, $caseId, $documentId, $accept, $reason): array {
            $case = $this->mine($orgId, $caseId, true);
            if ($case->status !== 'in_review') {
                throw new ApiDomainException('case_not_in_review', 409, __('api.clearance.case_not_in_review'));
            }
            $doc = DB::table('clearance_documents')->where('id', $documentId)->where('case_id', $caseId)->lockForUpdate()->first();
            if ($doc === null) {
                throw new ApiDomainException('document_not_found', 404, __('api.clearance.document_not_found'));
            }
            if ($doc->status !== 'pending') {
                throw new ApiDomainException('document_not_pending', 409, __('api.clearance.document_not_pending'));
            }
            DB::table('clearance_documents')->where('id', $documentId)->update([
                'status' => $accept ? 'accepted' : 'rejected', 'reviewed_by' => $actorId, 'reviewed_at' => now(),
                'reject_reason' => $accept ? null : mb_substr((string) $reason, 0, 300), 'updated_at' => now(),
            ]);
            $this->audit->record($accept ? 'clearance.document.accepted' : 'clearance.document.rejected', ['actor_user_id' => $actorId, 'case_id' => $caseId, 'document_id' => $documentId]);
            $shipment = DB::table('shipments')->where('id', $case->shipment_id)->first();
            $params = ['tracking_number' => (string) $shipment->tracking_number, 'shipment_id' => (string) $shipment->id];
            $custOrg = $case->customer_organization_id === null ? null : (int) $case->customer_organization_id;

            if (! $accept) { // a rejected document returns the case to the customer
                DB::table('clearance_cases')->where('id', $caseId)->update(['status' => 'awaiting_customer', 'updated_at' => now()]);
                $this->notifications->notify((int) $case->customer_id, 'clearance_documents_needed', $params, $custOrg);
            } elseif ($this->allRequiredAccepted($caseId)) {
                DB::table('clearance_cases')->where('id', $caseId)->update(['status' => 'docs_accepted', 'updated_at' => now()]);
            }

            return $this->present($caseId);
        });
    }

    /**
     * @param  list<array{label: string, amount_minor: int}>  $lines
     */
    public function assessDuties(int $actorId, int $orgId, string $caseId, string $currency, array $lines): array
    {
        return DB::transaction(function () use ($actorId, $orgId, $caseId, $currency, $lines): array {
            $case = $this->mine($orgId, $caseId, true);
            if (! in_array($case->status, ['docs_accepted', 'duties_assessed'], true)) { // only after EVERY document is accepted
                throw new ApiDomainException('documents_not_accepted', 409, __('api.clearance.documents_not_accepted'));
            }
            if (! DB::table('currencies')->where('code', $currency)->exists()) {
                throw new ApiDomainException('currency_unavailable', 422, __('api.shipments.currency_unavailable'));
            }
            $total = array_sum(array_map(fn (array $l): int => (int) $l['amount_minor'], $lines));
            $assessmentId = (int) DB::table('clearance_duty_assessments')->insertGetId([
                'case_id' => $caseId, 'currency_code' => $currency, 'total_minor' => $total,
                'breakdown' => json_encode(array_map(fn (array $l): array => ['label' => (string) $l['label'], 'amount_minor' => (int) $l['amount_minor']], $lines), JSON_UNESCAPED_UNICODE),
                'assessed_by' => $actorId, 'created_at' => now(),
            ]);
            DB::table('clearance_cases')->where('id', $caseId)->update(['status' => 'duties_assessed', 'updated_at' => now()]);
            // The assessment becomes the shipment's duties charge (proposed: the customer approves, then pays from the wallet).
            app(\App\Modules\Finance\Services\ChargeService::class)->syncDutiesCharge((string) $case->shipment_id, $assessmentId, $currency, $total);
            $this->audit->record('clearance.duties.assessed', ['actor_user_id' => $actorId, 'case_id' => $caseId, 'total_minor' => $total, 'currency_code' => $currency]);
            $shipment = DB::table('shipments')->where('id', $case->shipment_id)->first();
            $this->notifications->notify((int) $case->customer_id, 'clearance_duties_assessed', ['tracking_number' => (string) $shipment->tracking_number, 'shipment_id' => (string) $shipment->id],
                $case->customer_organization_id === null ? null : (int) $case->customer_organization_id);

            return $this->present($caseId);
        });
    }

    public function hold(int $actorId, int $orgId, string $caseId, string $reason): array
    {
        return DB::transaction(function () use ($actorId, $orgId, $caseId, $reason): array {
            $case = $this->mine($orgId, $caseId, true);
            $this->requireOpen($case);
            $this->lifecycle->advanceBySystem($actorId, (string) $case->shipment_id, 'customs_hold', $reason);
            DB::table('clearance_cases')->where('id', $caseId)->update(['hold_reason' => mb_substr($reason, 0, 300), 'updated_at' => now()]);
            $this->audit->record('clearance.case.held', ['actor_user_id' => $actorId, 'case_id' => $caseId]);

            return $this->present($caseId);
        });
    }

    public function resume(int $actorId, int $orgId, string $caseId): array
    {
        return DB::transaction(function () use ($actorId, $orgId, $caseId): array {
            $case = $this->mine($orgId, $caseId, true);
            $this->requireOpen($case);
            $this->lifecycle->advanceBySystem($actorId, (string) $case->shipment_id, 'in_clearance', null);
            DB::table('clearance_cases')->where('id', $caseId)->update(['hold_reason' => null, 'updated_at' => now()]);
            $this->audit->record('clearance.case.resumed', ['actor_user_id' => $actorId, 'case_id' => $caseId]);

            return $this->present($caseId);
        });
    }

    /** Requires duties_assessed and a shipment that is in clearance; releases the shipment to the warehouse leg. */
    public function clear(int $actorId, int $orgId, string $caseId): array
    {
        return DB::transaction(function () use ($actorId, $orgId, $caseId): array {
            $case = $this->mine($orgId, $caseId, true);
            if ($case->status !== 'duties_assessed') {
                throw new ApiDomainException('duties_not_assessed', 409, __('api.clearance.duties_not_assessed'));
            }
            $this->lifecycle->advanceBySystem($actorId, (string) $case->shipment_id, 'customs_released', null);
            DB::table('clearance_cases')->where('id', $caseId)->update(['status' => 'cleared', 'cleared_at' => now(), 'updated_at' => now()]);
            $this->audit->record('clearance.case.cleared', ['actor_user_id' => $actorId, 'case_id' => $caseId]);

            return $this->present($caseId);
        });
    }

    // ------------------------------------------------------------------ helpers

    private function requireOpen(object $case): void
    {
        if (in_array($case->status, ['cleared', 'cancelled', 'awaiting_assignment'], true)) {
            throw new ApiDomainException('case_not_open', 409, __('api.clearance.case_not_open'));
        }
    }

    /** Latest non-superseded document per kind. @return array<string, object> */
    private function current(string $caseId): array
    {
        $out = [];
        foreach (DB::table('clearance_documents')->where('case_id', $caseId)->where('status', '<>', 'superseded')->orderBy('id')->get() as $d) {
            $out[$d->kind] = $d;
        }

        return $out;
    }

    private function allRequiredPresent(string $caseId): bool
    {
        $cur = $this->current($caseId);
        foreach ((array) config('portak_clearance.required_kinds') as $k) {
            if (! isset($cur[$k]) || $cur[$k]->status === 'rejected') {
                return false;
            }
        }

        return true;
    }

    private function allRequiredAccepted(string $caseId): bool
    {
        $cur = $this->current($caseId);
        foreach ((array) config('portak_clearance.required_kinds') as $k) {
            if (! isset($cur[$k]) || $cur[$k]->status !== 'accepted') {
                return false;
            }
        }
        foreach ($cur as $d) { // any other current document must also be settled
            if ($d->status !== 'accepted') {
                return false;
            }
        }

        return true;
    }

    private function find(string $id): object
    {
        $row = Str::isUuid($id) ? DB::table('clearance_cases')->where('id', $id)->first() : null;

        return $row ?? throw new ApiDomainException('case_not_found', 404, __('api.clearance.case_not_found'));
    }

    private function lock(string $id): object
    {
        $row = Str::isUuid($id) ? DB::table('clearance_cases')->where('id', $id)->lockForUpdate()->first() : null;

        return $row ?? throw new ApiDomainException('case_not_found', 404, __('api.clearance.case_not_found'));
    }

    private function mine(int $orgId, string $id, bool $lock = false): object
    {
        $q = Str::isUuid($id) ? DB::table('clearance_cases')->where('id', $id)->where('organization_id', $orgId) : null;
        $row = $q === null ? null : ($lock ? $q->lockForUpdate()->first() : $q->first());

        return $row ?? throw new ApiDomainException('case_not_found', 404, __('api.clearance.case_not_found'));
    }

    /** @return array<string, mixed> */
    private function licence(int $id): array
    {
        $l = DB::table('customs_licences')->where('id', $id)->first();

        return [
            'id' => (int) $l->id, 'organization_id' => (int) $l->organization_id, 'holder_user_id' => (int) $l->holder_user_id, 'licence_no' => $l->licence_no,
            'issuing_authority' => $l->issuing_authority, 'country' => $l->country_code, 'valid_from' => (string) $l->valid_from, 'valid_to' => (string) $l->valid_to,
            'status' => $l->status, 'source' => $l->source,
        ];
    }

    /** @return array<string, mixed> */
    private function present(string $caseId, bool $withParties = true): array
    {
        $c = DB::table('clearance_cases')->where('id', $caseId)->first();
        $s = DB::table('shipments')->where('id', $c->shipment_id)->first(['id', 'tracking_number', 'country_code', 'status']);
        $iso = fn ($x): ?string => $x === null ? null : Carbon::parse((string) $x)->toIso8601String();
        $docs = DB::table('clearance_documents')->where('case_id', $caseId)->where('status', '<>', 'superseded')->orderBy('id')->get()->map(fn ($d): array => [
            'id' => (int) $d->id, 'kind' => $d->kind, 'file_id' => $d->file_id, 'status' => $d->status, 'reject_reason' => $d->reject_reason, 'reviewed_at' => $iso($d->reviewed_at),
        ])->all();
        $a = DB::table('clearance_duty_assessments')->where('case_id', $caseId)->orderByDesc('id')->first();

        return [
            'id' => $c->id, 'status' => $c->status, 'hold_reason' => $c->hold_reason, 'cleared_at' => $iso($c->cleared_at),
            'shipment' => ['id' => $s?->id, 'tracking_number' => $s?->tracking_number, 'country' => $s?->country_code, 'status' => $s?->status],
            'office_id' => $c->organization_id === null ? null : (int) $c->organization_id,
            'required_kinds' => array_values((array) config('portak_clearance.required_kinds')),
            'documents' => $docs,
            'duties' => $a === null ? null : ['currency' => $a->currency_code, 'total_minor' => (int) $a->total_minor, 'breakdown' => json_decode((string) $a->breakdown, true), 'assessed_at' => $iso($a->created_at)],
        ] + ($withParties ? ['customer_id' => (int) $c->customer_id] : []);
    }
}
