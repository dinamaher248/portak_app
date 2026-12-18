<?php

declare(strict_types=1);

namespace App\Modules\ChinaPartners\Services;

use App\Modules\Notifications\Services\NotificationDispatcher;
use App\Modules\Quotes\Services\FeeRuleService;
use App\Modules\Transport\Support\OrgUsers;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use App\Support\Identifiers\Reference;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Path 1 sourcing (docs/14). Staff assign a `new_importer` request to ONE China Partner; the partner reviews a snapshot of
 * the specification (never the customer's identity), exchanges questions through Portak and submits versioned quotations;
 * staff ADOPT one and set the customer price themselves. Lock order: shipment request, then assignment.
 *
 * Assignment: offered -> accepted -> quoted ; offered|accepted|quoted -> declined (partner) | withdrawn (staff) | closed (system).
 */
final class SourcingService
{
    public const ACTIVE = ['offered', 'accepted', 'quoted'];

    private const PARTNER_ROLES = ['china_partner_admin', 'china_partner_staff'];

    public function __construct(private readonly NotificationDispatcher $notifications, private readonly AuditRecorder $audit)
    {
    }

    // ------------------------------------------------------------------ staff

    /** @return list<array<string, mixed>> active China Partner organisations */
    public function partners(): array
    {
        return DB::table('organizations')->where('type', 'china_partner')->where('status', 'active')->orderBy('name')->get(['id', 'name'])
            ->map(fn ($o): array => ['id' => (int) $o->id, 'name' => $o->name])->all();
    }

    /** @return array<string, mixed> */
    public function assign(int $actorId, string $requestId, int $partnerOrganizationId): array
    {
        return DB::transaction(function () use ($actorId, $requestId, $partnerOrganizationId): array {
            $request = $this->lockRequest($requestId);
            if ($request->entry_path !== 'new_importer') {
                throw new ApiDomainException('sourcing_not_applicable', 409, __('api.sourcing.sourcing_not_applicable'));
            }
            if ($request->status !== 'in_review') {
                throw new ApiDomainException('request_not_reviewable', 409, __('api.shipments.request_not_reviewable'));
            }
            $partner = DB::table('organizations')->where('id', $partnerOrganizationId)->first();
            if ($partner === null || $partner->type !== 'china_partner' || $partner->status !== 'active') {
                throw new ApiDomainException('partner_not_eligible', 422, __('api.sourcing.partner_not_eligible'));
            }

            $sourcing = DB::table('sourcing_requests')->where('request_id', $requestId)->lockForUpdate()->first();
            if ($sourcing === null) {
                $id = (string) Str::uuid();
                [$spec, $files] = $this->snapshot($requestId);
                DB::table('sourcing_requests')->insert([
                    'id' => $id, 'reference' => Reference::make('SO', 'sourcing_requests', 'reference'), 'request_id' => $requestId,
                    'spec' => json_encode($spec, JSON_UNESCAPED_UNICODE), 'spec_revision' => 1, 'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->writeFiles($id, 1, $files);
                $sourcing = DB::table('sourcing_requests')->where('id', $id)->first();
            }
            if ($this->activeAssignment((string) $sourcing->id, true) !== null) {
                throw new ApiDomainException('assignment_exists', 409, __('api.sourcing.assignment_exists'));
            }

            $assignmentId = (string) Str::uuid();
            DB::table('sourcing_assignments')->insert([
                'id' => $assignmentId, 'sourcing_request_id' => $sourcing->id, 'partner_organization_id' => $partnerOrganizationId, 'status' => 'offered',
                'assigned_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record('sourcing.assigned', ['actor_user_id' => $actorId, 'request_id' => $requestId, 'assignment_id' => $assignmentId, 'target_organization_id' => $partnerOrganizationId]);
            $this->tellPartner($partnerOrganizationId, 'sourcing_assigned', ['reference' => (string) $sourcing->reference, 'job_id' => $assignmentId]);

            return $this->staffShow($requestId);
        });
    }

    public function withdraw(int $actorId, string $requestId, string $reason): array
    {
        return DB::transaction(function () use ($actorId, $requestId, $reason): array {
            $this->lockRequest($requestId);
            $sourcing = $this->sourcingOf($requestId);
            $active = $this->activeAssignment((string) $sourcing->id, true) ?? throw new ApiDomainException('no_active_assignment', 409, __('api.sourcing.no_active_assignment'));
            $this->releaseAdoption((string) $sourcing->id);
            DB::table('sourcing_assignments')->where('id', $active->id)->update(['status' => 'withdrawn', 'reason' => mb_substr($reason, 0, 300), 'responded_at' => now(), 'updated_at' => now()]);
            $this->audit->record('sourcing.withdrawn', ['actor_user_id' => $actorId, 'request_id' => $requestId, 'assignment_id' => (string) $active->id]);

            return $this->staffShow($requestId);
        });
    }

    /** The customer corrected the specification: the partner works from the new snapshot (a new revision). */
    public function refreshSpec(int $actorId, string $requestId): array
    {
        return DB::transaction(function () use ($actorId, $requestId): array {
            $this->lockRequest($requestId);
            $sourcing = DB::table('sourcing_requests')->where('request_id', $requestId)->lockForUpdate()->first() ?? throw new ApiDomainException('sourcing_not_found', 404, __('api.sourcing.sourcing_not_found'));
            if ($this->liveAdoption((string) $sourcing->id) !== null) {
                throw new ApiDomainException('quotation_adopted', 409, __('api.sourcing.quotation_adopted'));
            }
            [$spec, $files] = $this->snapshot($requestId);
            $rev = (int) $sourcing->spec_revision + 1;
            DB::table('sourcing_requests')->where('id', $sourcing->id)->update(['spec' => json_encode($spec, JSON_UNESCAPED_UNICODE), 'spec_revision' => $rev, 'updated_at' => now()]);
            $this->writeFiles((string) $sourcing->id, $rev, $files);
            $this->audit->record('sourcing.spec_refreshed', ['actor_user_id' => $actorId, 'request_id' => $requestId, 'count' => $rev]);

            return $this->staffShow($requestId);
        });
    }

    public function askPartner(int $actorId, string $requestId, string $message): array
    {
        return DB::transaction(function () use ($actorId, $requestId, $message): array {
            $this->lockRequest($requestId);
            $sourcing = $this->sourcingOf($requestId);
            $active = $this->activeAssignment((string) $sourcing->id, true) ?? throw new ApiDomainException('no_active_assignment', 409, __('api.sourcing.no_active_assignment'));
            DB::table('sourcing_clarifications')->insert([
                'sourcing_request_id' => $sourcing->id, 'assignment_id' => $active->id, 'direction' => 'portak_to_partner', 'author_user_id' => $actorId,
                'message' => mb_substr($message, 0, (int) config('portak_sourcing.clarification.max_length')), 'created_at' => now(),
            ]);
            $this->tellPartner((int) $active->partner_organization_id, 'sourcing_clarification_asked', ['reference' => (string) $sourcing->reference, 'job_id' => (string) $active->id]);
            $this->audit->record('sourcing.clarification_asked', ['actor_user_id' => $actorId, 'request_id' => $requestId, 'assignment_id' => (string) $active->id]);

            return $this->staffShow($requestId);
        });
    }

    /** Adopts a partner quotation and records the CUSTOMER price (set by Portak, never derived from the partner price). */
    public function adopt(int $actorId, string $requestId, string $quotationId, int $customerAmountMinor): array
    {
        return DB::transaction(function () use ($actorId, $requestId, $quotationId, $customerAmountMinor): array {
            $request = $this->lockRequest($requestId);
            if ($request->status !== 'in_review') {
                throw new ApiDomainException('request_not_reviewable', 409, __('api.shipments.request_not_reviewable'));
            }
            $sourcing = $this->sourcingOf($requestId);
            $sourcing = DB::table('sourcing_requests')->where('id', $sourcing->id)->lockForUpdate()->first();
            $active = $this->activeAssignment((string) $sourcing->id, true) ?? throw new ApiDomainException('no_active_assignment', 409, __('api.sourcing.no_active_assignment'));
            $q = Str::isUuid($quotationId) ? DB::table('sourcing_quotations')->where('id', $quotationId)->where('assignment_id', $active->id)->first() : null;
            if ($q === null || $q->status !== 'submitted' || $q->sealed_at === null) {
                throw new ApiDomainException('quotation_not_found', 404, __('api.sourcing.quotation_not_found'));
            }
            if ((int) $q->spec_revision !== (int) $sourcing->spec_revision) {
                throw new ApiDomainException('quotation_outdated', 409, __('api.sourcing.quotation_outdated'));
            }
            if (Carbon::parse((string) $q->valid_until)->endOfDay()->isPast()) {
                throw new ApiDomainException('sourcing_quote_expired', 409, __('api.sourcing.sourcing_quote_expired'));
            }
            if ($customerAmountMinor <= 0 || $customerAmountMinor > FeeRuleService::MAX_MINOR) {
                throw new ApiDomainException('amount_invalid', 422, __('api.finance.amount_invalid'));
            }
            $currency = (string) config('portak_shipments.country_currency.'.$request->country_code);

            DB::table('sourcing_adoptions')->where('sourcing_request_id', $sourcing->id)->whereNull('superseded_at')->update(['superseded_at' => now()]);
            DB::table('sourcing_requests')->where('id', $sourcing->id)->update(['adopted_quotation_id' => $quotationId, 'updated_at' => now()]);
            DB::table('sourcing_adoptions')->insert([
                'sourcing_request_id' => $sourcing->id, 'quotation_id' => $quotationId, 'currency_code' => $currency, 'customer_amount_minor' => $customerAmountMinor,
                'adopted_by' => $actorId, 'created_at' => now(),
            ]);
            $this->audit->record('sourcing.quotation_adopted', ['actor_user_id' => $actorId, 'request_id' => $requestId, 'assignment_id' => (string) $active->id, 'amount_minor' => $customerAmountMinor, 'currency_code' => $currency]);

            return $this->staffShow($requestId);
        });
    }

    public function unadopt(int $actorId, string $requestId): array
    {
        return DB::transaction(function () use ($actorId, $requestId): array {
            $request = $this->lockRequest($requestId);
            if ($request->status !== 'in_review') {
                throw new ApiDomainException('request_not_reviewable', 409, __('api.shipments.request_not_reviewable'));
            }
            $sourcing = $this->sourcingOf($requestId);
            if ($this->releaseAdoption((string) $sourcing->id) === 0) {
                throw new ApiDomainException('no_adoption', 409, __('api.sourcing.no_adoption'));
            }
            $this->audit->record('sourcing.adoption_released', ['actor_user_id' => $actorId, 'request_id' => $requestId]);

            return $this->staffShow($requestId);
        });
    }

    /** @return list<array<string, mixed>> */
    public function staffList(?string $status, int $limit): array
    {
        return DB::table('sourcing_requests as s')->join('shipment_requests as r', 'r.id', '=', 's.request_id')
            ->leftJoin('sourcing_assignments as a', fn ($j) => $j->on('a.sourcing_request_id', '=', 's.id')->whereIn('a.status', self::ACTIVE))
            ->when($status, fn ($q, $v) => $q->where('a.status', (string) $v))->orderByDesc('s.created_at')->limit($limit)->pluck('s.request_id')
            ->map(fn ($id): array => $this->staffShow((string) $id))->all();
    }

    /** @return array<string, mixed> everything staff see, including partner prices and the adoption */
    public function staffShow(string $requestId): array
    {
        if (! Str::isUuid($requestId) || ! DB::table('shipment_requests')->where('id', $requestId)->exists()) {
            throw new ApiDomainException('request_not_found', 404, __('api.shipments.request_not_found'));
        }
        $s = DB::table('sourcing_requests')->where('request_id', $requestId)->first();
        if ($s === null) {
            return ['request_id' => $requestId, 'sourcing' => null];
        }
        $assignments = DB::table('sourcing_assignments as a')->join('organizations as o', 'o.id', '=', 'a.partner_organization_id')->where('a.sourcing_request_id', $s->id)->orderBy('a.created_at')
            ->get(['a.*', 'o.name as partner_name'])->map(fn ($a): array => [
                'id' => $a->id, 'partner_organization_id' => (int) $a->partner_organization_id, 'partner' => $a->partner_name, 'status' => $a->status, 'reason' => $a->reason,
                'created_at' => $this->iso($a->created_at), 'responded_at' => $this->iso($a->responded_at),
            ])->all();
        $adoption = $this->liveAdoption((string) $s->id);

        return [
            'request_id' => $requestId,
            'sourcing' => [
                'id' => $s->id, 'reference' => $s->reference, 'spec' => json_decode((string) $s->spec, true), 'spec_revision' => (int) $s->spec_revision,
                'files' => $this->filesOf((string) $s->id, (int) $s->spec_revision), 'assignments' => $assignments,
                'clarifications' => $this->thread((string) $s->id),
                'quotations' => DB::table('sourcing_quotations as q')->join('sourcing_assignments as a', 'a.id', '=', 'q.assignment_id')->where('a.sourcing_request_id', $s->id)->orderBy('q.created_at')->orderBy('q.version')->pluck('q.id')
                    ->map(fn ($id): array => $this->quotation((string) $id))->all(),
                'adoption' => $adoption === null ? null : [
                    'quotation_id' => $adoption->quotation_id, 'currency' => $adoption->currency_code, 'customer_amount_minor' => (int) $adoption->customer_amount_minor, 'at' => $this->iso($adoption->created_at),
                ],
            ],
        ];
    }

    // ------------------------------------------------------------------ partner portal

    /** @return list<array<string, mixed>> */
    public function jobs(int $orgId, ?string $status, int $limit): array
    {
        return DB::table('sourcing_assignments')->where('partner_organization_id', $orgId)->when($status, fn ($q, $v) => $q->where('status', (string) $v))
            ->orderByDesc('created_at')->limit($limit)->pluck('id')->map(fn ($id): array => $this->job((string) $id, $orgId))->all();
    }

    /** @return array<string, mixed> */
    public function jobShow(int $orgId, string $id): array
    {
        $this->mineAssignment($orgId, $id, false);

        return $this->job($id, $orgId);
    }

    /** `advance` of the portal contract: the partner takes the job. */
    public function accept(int $userId, int $orgId, string $id): array
    {
        return DB::transaction(function () use ($userId, $orgId, $id): array {
            $a = $this->mineAssignment($orgId, $id, true);
            if ($a->status !== 'offered') {
                throw new ApiDomainException('job_not_actionable', 409, __('api.sourcing.job_not_actionable'));
            }
            DB::table('sourcing_assignments')->where('id', $id)->update(['status' => 'accepted', 'responded_at' => now(), 'updated_at' => now()]);
            $this->audit->record('sourcing.accepted', ['actor_user_id' => $userId, 'assignment_id' => $id]);

            return $this->job($id, $orgId);
        });
    }

    public function decline(int $userId, int $orgId, string $id, string $reason): array
    {
        return DB::transaction(function () use ($userId, $orgId, $id, $reason): array {
            $a = $this->mineAssignment($orgId, $id, true);
            if (! in_array($a->status, ['offered', 'accepted'], true)) {
                throw new ApiDomainException('job_not_actionable', 409, __('api.sourcing.job_not_actionable'));
            }
            DB::table('sourcing_assignments')->where('id', $id)->update(['status' => 'declined', 'reason' => mb_substr($reason, 0, 300), 'responded_at' => now(), 'updated_at' => now()]);
            $this->audit->record('sourcing.declined', ['actor_user_id' => $userId, 'assignment_id' => $id]);

            return $this->job($id, $orgId);
        });
    }

    public function partnerMessage(int $userId, int $orgId, string $id, string $message): array
    {
        return DB::transaction(function () use ($userId, $orgId, $id, $message): array {
            $a = $this->mineAssignment($orgId, $id, true);
            if (! in_array($a->status, self::ACTIVE, true)) {
                throw new ApiDomainException('job_not_actionable', 409, __('api.sourcing.job_not_actionable'));
            }
            DB::table('sourcing_clarifications')->insert([
                'sourcing_request_id' => $a->sourcing_request_id, 'assignment_id' => $id, 'direction' => 'partner_to_portak', 'author_user_id' => $userId,
                'message' => mb_substr($message, 0, (int) config('portak_sourcing.clarification.max_length')), 'created_at' => now(),
            ]);

            return $this->job($id, $orgId);
        });
    }

    /**
     * Submits a new quotation VERSION (the previous one is superseded). The price includes delivery to the customer (at least one
     * `goods` item). Refused while Portak has adopted a quotation (staff release the adoption first).
     *
     * @param  array{currency: string, valid_until: string, lead_time_days?: int|null, notes?: string|null, items: list<array{kind: string, description: string, amount_minor: int}>}  $d
     */
    public function submitQuotation(int $userId, int $orgId, string $id, array $d): array
    {
        return DB::transaction(function () use ($userId, $orgId, $id, $d): array {
            $a = $this->mineAssignment($orgId, $id, true);
            if (! in_array($a->status, ['accepted', 'quoted'], true)) {
                throw new ApiDomainException($a->status === 'offered' ? 'job_not_accepted' : 'job_not_actionable', 409, __('api.sourcing.'.($a->status === 'offered' ? 'job_not_accepted' : 'job_not_actionable')));
            }
            $sourcing = DB::table('sourcing_requests')->where('id', $a->sourcing_request_id)->first();
            if ($sourcing->adopted_quotation_id !== null) { // partners cannot read adoptions: they read the flag
                throw new ApiDomainException('quotation_adopted', 409, __('api.sourcing.quotation_adopted'));
            }
            $currency = strtoupper($d['currency']);
            $validUntil = Carbon::parse($d['valid_until'])->startOfDay();
            if (! in_array($currency, (array) config('portak_sourcing.quotation_currencies'), true)
                || $validUntil->lt(now()->startOfDay()) || $validUntil->gt(now()->startOfDay()->addDays((int) config('portak_sourcing.quotation.max_validity_days')))) {
                throw new ApiDomainException('quotation_invalid', 422, __('api.sourcing.quotation_invalid'));
            }
            $total = 0;
            $hasGoods = false;
            foreach ($d['items'] as $item) {
                $total += (int) $item['amount_minor'];
                $hasGoods = $hasGoods || $item['kind'] === 'goods';
            }
            if (! $hasGoods || $total <= 0 || $total > FeeRuleService::MAX_MINOR) {
                throw new ApiDomainException('quotation_invalid', 422, __('api.sourcing.quotation_invalid'));
            }

            DB::table('sourcing_quotations')->where('assignment_id', $id)->where('status', 'submitted')->update(['status' => 'superseded', 'updated_at' => now()]);
            $version = (int) DB::table('sourcing_quotations')->where('assignment_id', $id)->max('version') + 1;
            $qid = (string) Str::uuid();
            DB::table('sourcing_quotations')->insert([
                'id' => $qid, 'assignment_id' => $id, 'version' => $version, 'spec_revision' => $sourcing->spec_revision, 'status' => 'submitted', 'currency_code' => $currency,
                'total_minor' => 0, 'lead_time_days' => $d['lead_time_days'] ?? null, 'valid_until' => $validUntil->toDateString(), 'notes' => $d['notes'] ?? null,
                'submitted_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (array_values($d['items']) as $i => $item) {
                DB::table('sourcing_quotation_items')->insert([
                    'quotation_id' => $qid, 'position' => $i + 1, 'kind' => $item['kind'], 'description' => mb_substr($item['description'], 0, 200), 'amount_minor' => (int) $item['amount_minor'],
                ]);
            }
            DB::table('sourcing_quotations')->where('id', $qid)->update(['total_minor' => $total, 'sealed_at' => now(), 'updated_at' => now()]);
            DB::table('sourcing_assignments')->where('id', $id)->update(['status' => 'quoted', 'updated_at' => now()]);
            $this->audit->record('sourcing.quotation_submitted', ['actor_user_id' => $userId, 'assignment_id' => $id, 'version_no' => $version, 'amount_minor' => $total, 'currency_code' => $currency]);

            return $this->job($id, $orgId);
        });
    }

    /** System: closes the active assignment of a request that ended (cancelled, rejected, expired or accepted). @return int closed */
    public function closeEnded(): int
    {
        $ids = DB::table('sourcing_assignments as a')->join('sourcing_requests as s', 's.id', '=', 'a.sourcing_request_id')->join('shipment_requests as r', 'r.id', '=', 's.request_id')
            ->whereIn('a.status', self::ACTIVE)->whereIn('r.status', ['cancelled', 'rejected', 'expired', 'accepted'])->pluck('a.id');
        $n = 0;
        foreach ($ids as $id) {
            $n += DB::table('sourcing_assignments')->where('id', $id)->whereIn('status', self::ACTIVE)->update(['status' => 'closed', 'responded_at' => now(), 'updated_at' => now()]);
        }

        return $n;
    }

    // ------------------------------------------------------------------ internals

    /** @return array{0: array<string, mixed>, 1: list<object>} spec fields and file rows of the ROOT form submission */
    private function snapshot(string $requestId): array
    {
        $submissionId = DB::table('shipment_request_forms')->where('request_id', $requestId)->where('role', 'root')->value('submission_id');
        $sub = $submissionId === null ? null : DB::table('form_submissions')->where('id', $submissionId)->first();
        if ($sub === null || $sub->status !== 'submitted') {
            throw new ApiDomainException('request_incomplete', 409, __('api.shipments.request_incomplete'));
        }
        $answers = (array) json_decode((string) $sub->answers, true);
        $spec = [];
        foreach ((array) config('portak_sourcing.spec_fields') as $field) {
            $spec[$field] = $answers[$field] ?? null;
        }
        $files = DB::table('form_submission_files as f')->join('stored_files as sf', 'sf.id', '=', 'f.file_id')->where('f.submission_id', $submissionId)
            ->where('f.field_key', config('portak_sourcing.spec_file_field'))->where('sf.status', 'available')->get(['sf.id', 'sf.original_name', 'sf.mime', 'sf.size'])->all();

        return [$spec, $files];
    }

    /** @param list<object> $files */
    private function writeFiles(string $sourcingId, int $revision, array $files): void
    {
        foreach ($files as $f) {
            DB::table('sourcing_spec_files')->insert([
                'sourcing_request_id' => $sourcingId, 'spec_revision' => $revision, 'file_id' => $f->id, 'original_name' => mb_substr((string) $f->original_name, 0, 255),
                'mime' => $f->mime, 'size' => (int) $f->size, 'created_at' => now(),
            ]);
        }
    }

    /** @return list<array<string, mixed>> */
    private function filesOf(string $sourcingId, int $revision): array
    {
        return DB::table('sourcing_spec_files')->where('sourcing_request_id', $sourcingId)->where('spec_revision', $revision)->orderBy('id')->get()
            ->map(fn ($f): array => ['file_id' => $f->file_id, 'name' => $f->original_name, 'mime' => $f->mime, 'size' => (int) $f->size])->all();
    }

    /** @return list<array<string, mixed>> */
    private function thread(string $sourcingId, ?string $assignmentId = null): array
    {
        return DB::table('sourcing_clarifications')->where('sourcing_request_id', $sourcingId)->when($assignmentId, fn ($q, $v) => $q->where('assignment_id', $v))->orderBy('id')->get()
            ->map(fn ($c): array => ['id' => (int) $c->id, 'direction' => $c->direction, 'message' => $c->message, 'at' => $this->iso($c->created_at)])->all();
    }

    /** @return array<string, mixed> */
    private function quotation(string $id): array
    {
        $q = DB::table('sourcing_quotations')->where('id', $id)->first();
        $items = DB::table('sourcing_quotation_items')->where('quotation_id', $id)->orderBy('position')->get()
            ->map(fn ($i): array => ['kind' => $i->kind, 'description' => $i->description, 'amount_minor' => (int) $i->amount_minor])->all();

        return [
            'id' => $q->id, 'assignment_id' => $q->assignment_id, 'version' => (int) $q->version, 'status' => $q->status, 'spec_revision' => (int) $q->spec_revision,
            'currency' => $q->currency_code, 'total_minor' => (int) $q->total_minor, 'lead_time_days' => $q->lead_time_days === null ? null : (int) $q->lead_time_days,
            'valid_until' => Carbon::parse((string) $q->valid_until)->toDateString(), 'notes' => $q->notes, 'items' => $items, 'submitted_at' => $this->iso($q->created_at),
        ];
    }

    /** @return array<string, mixed> what a PARTNER sees: no customer, no request reference, no customer price */
    private function job(string $id, int $orgId): array
    {
        $a = DB::table('sourcing_assignments')->where('id', $id)->first();
        $s = DB::table('sourcing_requests')->where('id', $a->sourcing_request_id)->first();

        return [
            'id' => $a->id, 'reference' => $s->reference, 'status' => $a->status, 'reason' => $a->reason,
            'spec' => json_decode((string) $s->spec, true), 'spec_revision' => (int) $s->spec_revision, 'files' => $this->filesOf((string) $s->id, (int) $s->spec_revision),
            'clarifications' => $this->thread((string) $s->id, $id),
            'quotations' => DB::table('sourcing_quotations')->where('assignment_id', $id)->orderBy('version')->pluck('id')->map(fn ($q): array => $this->quotation((string) $q))->all(),
            'created_at' => $this->iso($a->created_at), 'responded_at' => $this->iso($a->responded_at),
        ];
    }

    private function mineAssignment(int $orgId, string $id, bool $lock): object
    {
        $q = DB::table('sourcing_assignments')->where('id', $id)->where('partner_organization_id', $orgId);
        $row = Str::isUuid($id) ? ($lock ? $q->lockForUpdate()->first() : $q->first()) : null;

        return $row ?? throw new ApiDomainException('job_not_found', 404, __('api.sourcing.job_not_found'));
    }

    private function activeAssignment(string $sourcingId, bool $lock): ?object
    {
        $q = DB::table('sourcing_assignments')->where('sourcing_request_id', $sourcingId)->whereIn('status', self::ACTIVE);

        return $lock ? $q->lockForUpdate()->first() : $q->first();
    }

    private function releaseAdoption(string $sourcingId): int
    {
        DB::table('sourcing_requests')->where('id', $sourcingId)->update(['adopted_quotation_id' => null, 'updated_at' => now()]);

        return DB::table('sourcing_adoptions')->where('sourcing_request_id', $sourcingId)->whereNull('superseded_at')->update(['superseded_at' => now()]);
    }

    private function liveAdoption(string $sourcingId): ?object
    {
        return DB::table('sourcing_adoptions')->where('sourcing_request_id', $sourcingId)->whereNull('superseded_at')->first();
    }

    private function sourcingOf(string $requestId): object
    {
        return DB::table('sourcing_requests')->where('request_id', $requestId)->first() ?? throw new ApiDomainException('sourcing_not_found', 404, __('api.sourcing.sourcing_not_found'));
    }

    private function lockRequest(string $id): object
    {
        $row = Str::isUuid($id) ? DB::table('shipment_requests')->where('id', $id)->lockForUpdate()->first() : null;

        return $row ?? throw new ApiDomainException('request_not_found', 404, __('api.shipments.request_not_found'));
    }

    /** @param array<string, mixed> $params */
    private function tellPartner(int $orgId, string $type, array $params): void
    {
        foreach (OrgUsers::withRoles($orgId, self::PARTNER_ROLES) as $uid) {
            $this->notifications->notify($uid, $type, $params, $orgId);
        }
    }

    private function iso(mixed $v): ?string
    {
        return $v === null ? null : Carbon::parse((string) $v)->toIso8601String();
    }
}
