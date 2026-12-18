<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Services;

use App\Modules\Notifications\Services\NotificationDispatcher;
use App\Modules\Quotes\Services\QuoteService;
use App\Modules\Roles\Authorization\ActingContext;
use App\Modules\Services\Services\ServiceCatalogue;
use App\Modules\Shipments\Services\Intake\IntakeRegistry;
use App\Modules\Shipments\Support\Ownership;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use App\Support\Identifiers\Reference;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A customer's shipment request (D6-01..D6-05, settles O55 for requests).
 *
 * draft -> in_review (submit; the draft quote is built here) <-> awaiting_customer (staff ask) -> quoted -> accepted |
 * rejected | expired. cancelled by the customer, rejected by staff. The customer edits ONLY while draft or
 * awaiting_customer. A submitted form is never edited in place: the customer attaches a replacement submission
 * (the old link is dropped, the old submission stays as history). Once the request is in review the forms are locked.
 */
final class ShipmentRequestService
{
    public const EDITABLE = ['draft', 'awaiting_customer'];

    public function __construct(
        private readonly IntakeRegistry $intake,
        private readonly ServiceCatalogue $catalogue,
        private readonly QuoteService $quotes,
        private readonly NotificationDispatcher $notifications,
        private readonly AuditRecorder $audit,
    ) {
    }

    // ------------------------------------------------------------------ customer

    /** @return array<string, mixed> */
    public function create(ActingContext $context, string $path): array
    {
        $strategy = $this->intake->open($path);

        return DB::transaction(function () use ($context, $strategy): array {
            $id = (string) Str::uuid();
            DB::table('shipment_requests')->insert([
                'id' => $id, 'reference' => Reference::make('SR', 'shipment_requests', 'reference'), 'customer_id' => $context->user->getKey(),
                'organization_id' => $context->organization?->getKey(), 'country_code' => strtoupper((string) config('portak_forms.default_country')),
                'entry_path' => $strategy->path(), 'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record('shipments.request.created', ['actor_user_id' => $context->user->getKey(), 'request_id' => $id, 'entry_path' => $strategy->path()]);

            return $this->present($id);
        });
    }

    /**
     * Replaces the selected services. Each must be offered on the path (selectable or default_included), active and
     * have a published form; default_included services are always part of the selection.
     *
     * @param  list<string>  $keys
     */
    public function selectServices(ActingContext $context, string $id, array $keys): array
    {
        return DB::transaction(function () use ($context, $id, $keys): array {
            $request = $this->mine($context, $id, true);
            $this->assertEditable($request);
            $strategy = $this->intake->open((string) $request->entry_path);

            $offered = collect($this->catalogue->customerServices((string) $request->country_code, (string) $request->entry_path))->keyBy('key');
            $keys = array_values(array_unique($keys));
            foreach ($keys as $key) {
                if (! $offered->has($key)) {
                    throw new ApiDomainException('service_not_selectable', 422, __('api.shipments.service_not_selectable'));
                }
            }
            foreach ($offered as $key => $svc) {
                if (($svc['mode'] ?? null) === 'default_included' && ! in_array($key, $keys, true)) {
                    $keys[] = (string) $key;
                }
            }
            $strategy->assertSelection($keys);

            $ids = DB::table('services')->where('country_code', $request->country_code)->whereIn('key', $keys)->pluck('id', 'key');
            DB::table('shipment_request_services')->where('request_id', $id)->whereNotIn('service_id', $ids->values()->all() ?: [0])->delete();
            // A removed service takes its form link with it (the submission stays, unlinked).
            foreach (DB::table('shipment_request_forms')->where('request_id', $id)->where('role', 'service')->whereNotIn('service_id', $ids->values()->all() ?: [0])->get() as $link) {
                $this->unlink($link);
            }
            foreach ($ids as $serviceId) {
                DB::table('shipment_request_services')->insertOrIgnore(['request_id' => $id, 'service_id' => $serviceId, 'created_at' => now()]);
            }
            DB::table('shipment_requests')->where('id', $id)->update(['updated_at' => now()]);

            return $this->present($id);
        });
    }

    /** Attaches (or replaces) the submission that answers the root form (`$serviceKey` null) or one selected service. */
    public function attachForm(ActingContext $context, string $id, string $submissionId, ?string $serviceKey): array
    {
        return DB::transaction(function () use ($context, $id, $submissionId, $serviceKey): array {
            $request = $this->mine($context, $id, true);
            $this->assertEditable($request);
            $strategy = $this->intake->open((string) $request->entry_path);

            $key = $serviceKey ?? $strategy->rootServiceKey();
            $service = DB::table('services')->where('key', $key)->where('country_code', $request->country_code)->first();
            $selected = $serviceKey === null || ($service !== null && DB::table('shipment_request_services')->where('request_id', $id)->where('service_id', $service->id)->exists());
            if ($service === null || ! $selected) {
                throw new ApiDomainException('service_not_selectable', 422, __('api.shipments.service_not_selectable'));
            }

            $sub = Str::isUuid($submissionId) ? DB::table('form_submissions')->where('id', $submissionId)->lockForUpdate()->first() : null;
            if ($sub === null || ! ((int) $sub->submitted_by === (int) $context->user->getKey()
                || ($sub->organization_id !== null && $context->organization !== null && (int) $sub->organization_id === (int) $context->organization->getKey()))) {
                throw new ApiDomainException('submission_not_found', 404, __('api.forms.submission_not_found'));
            }
            if ((int) $sub->service_id !== (int) $service->id) {
                throw new ApiDomainException('form_wrong_service', 422, __('api.shipments.form_wrong_service'));
            }
            if ($sub->subject_id !== null && ! ($sub->subject_type === 'shipment_request' && $sub->subject_id === $id)) {
                throw new ApiDomainException('submission_locked', 409, __('api.shipments.submission_locked'));
            }

            $old = DB::table('shipment_request_forms')->where('request_id', $id)->where('service_id', $service->id)->first();
            if ($old !== null && $old->submission_id !== $submissionId) {
                $this->unlink($old);
            }
            if ($old === null || $old->submission_id !== $submissionId) {
                DB::table('shipment_request_forms')->insert([
                    'request_id' => $id, 'role' => $serviceKey === null ? 'root' : 'service', 'service_id' => $service->id, 'submission_id' => $submissionId,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('form_submissions')->where('id', $submissionId)->update(['subject_type' => 'shipment_request', 'subject_id' => $id]);
            }
            DB::table('shipment_requests')->where('id', $id)->update(['updated_at' => now()]);

            return $this->present($id);
        });
    }

    /** Submits (or, from awaiting_customer, resubmits) the request: all forms must be submitted and current. */
    public function submit(ActingContext $context, string $id): array
    {
        return DB::transaction(function () use ($context, $id): array {
            $request = $this->mine($context, $id, true);
            $this->assertEditable($request);
            $this->intake->open((string) $request->entry_path);

            $readiness = $this->readiness($id, (string) $request->entry_path);
            if ($readiness['missing'] !== []) {
                throw new ApiDomainException('request_incomplete', 409, __('api.shipments.request_incomplete'));
            }
            if ($readiness['outdated'] !== []) {
                throw new ApiDomainException('form_version_outdated', 409, __('api.forms.form_version_outdated'));
            }

            $first = $request->status === 'draft';
            DB::table('shipment_requests')->where('id', $id)->update([
                'status' => 'in_review', 'staff_message' => null, 'submitted_at' => $request->submitted_at ?? now(), 'updated_at' => now(),
            ]);
            $request = DB::table('shipment_requests')->where('id', $id)->first();
            $this->audit->record($first ? 'shipments.request.submitted' : 'shipments.request.resubmitted', ['actor_user_id' => $context->user->getKey(), 'request_id' => $id, 'entry_path' => (string) $request->entry_path]);

            if ($request->entry_path === 'already_shipped') {
                app(BillOfLadingService::class)->registerFromRequest($request);
            }

            $hasOpenQuote = DB::table('customer_quotes')->where('request_id', $id)->whereIn('status', ['draft', 'issued'])->exists();
            if (! $hasOpenQuote) {
                $quoteId = $this->quotes->buildDraft($request, null);
                if (config('portak_shipments.quote.auto_issue')) {
                    try {
                        $this->quotes->issueAsSystem($quoteId);
                    } catch (ApiDomainException $e) {
                        if (! in_array($e->errorCode, ['quote_incomplete', 'bl_not_verified', 'sourcing_quote_missing', 'sourcing_quote_expired', 'sourcing_line_missing'], true)) {
                            throw $e; // an incomplete draft simply waits for staff
                        }
                    }
                }
            }

            return $this->present($id);
        });
    }

    public function cancel(ActingContext $context, string $id, ?string $reason): array
    {
        return DB::transaction(function () use ($context, $id, $reason): array {
            $request = $this->mine($context, $id, true);
            if (! in_array($request->status, ['draft', 'in_review', 'awaiting_customer', 'quoted'], true)) {
                throw new ApiDomainException('request_not_cancellable', 409, __('api.shipments.request_not_cancellable'));
            }
            DB::table('customer_quotes')->where('request_id', $id)->where('status', 'issued')->update(['status' => 'withdrawn', 'updated_at' => now()]);
            DB::table('customer_quotes')->where('request_id', $id)->where('status', 'draft')->update(['status' => 'withdrawn', 'updated_at' => now()]);
            DB::table('shipment_requests')->where('id', $id)->update([
                'status' => 'cancelled', 'closing_reason' => $reason === null ? null : mb_substr($reason, 0, 200), 'decided_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record('shipments.request.cancelled', ['actor_user_id' => $context->user->getKey(), 'request_id' => $id, 'from' => $request->status]);

            return $this->present($id);
        });
    }

    /** @return array<string, mixed> */
    public function show(ActingContext $context, string $id): array
    {
        $this->mine($context, $id, false);

        return $this->present($id);
    }

    /** @return list<array<string, mixed>> */
    public function mineList(ActingContext $context, ?string $status, int $limit): array
    {
        return DB::table('shipment_requests')->where('customer_id', $context->user->getKey())
            ->when($status, fn ($q, $v) => $q->where('status', (string) $v))->orderByDesc('created_at')->limit($limit)->pluck('id')
            ->map(fn ($id): array => $this->present((string) $id))->all();
    }

    // ------------------------------------------------------------------ staff

    /** @return list<array<string, mixed>> */
    public function staffList(?string $status, int $limit): array
    {
        return DB::table('shipment_requests')->when($status, fn ($q, $v) => $q->where('status', (string) $v))
            ->orderByDesc('submitted_at')->orderByDesc('created_at')->limit($limit)->pluck('id')->map(fn ($id): array => $this->present((string) $id))->all();
    }

    /** @return array<string, mixed> */
    public function staffShow(string $id): array
    {
        if (! Str::isUuid($id) || ! DB::table('shipment_requests')->where('id', $id)->exists()) {
            throw new ApiDomainException('request_not_found', 404, __('api.shipments.request_not_found'));
        }

        return $this->present($id) + ['quotes' => $this->quotes->listForStaff($id)];
    }

    /** Staff need more from the customer: the forms unlock and the customer is told. */
    public function requestInfo(string $id, int $actorId, string $message): array
    {
        return DB::transaction(function () use ($id, $actorId, $message): array {
            $request = $this->lock($id);
            if ($request->status !== 'in_review') {
                throw new ApiDomainException('request_not_reviewable', 409, __('api.shipments.request_not_reviewable'));
            }
            DB::table('shipment_requests')->where('id', $id)->update(['status' => 'awaiting_customer', 'staff_message' => mb_substr($message, 0, 500), 'updated_at' => now()]);
            $this->audit->record('shipments.request.info_requested', ['actor_user_id' => $actorId, 'request_id' => $id]);
            $this->notifications->notify((int) $request->customer_id, 'request_info_needed', ['reference' => (string) $request->reference, 'request_id' => $id], $request->organization_id === null ? null : (int) $request->organization_id);

            return $this->present($id);
        });
    }

    public function staffReject(string $id, int $actorId, string $reason): array
    {
        return DB::transaction(function () use ($id, $actorId, $reason): array {
            $request = $this->lock($id);
            if (! in_array($request->status, ['in_review', 'awaiting_customer'], true)) {
                throw new ApiDomainException('request_not_reviewable', 409, __('api.shipments.request_not_reviewable'));
            }
            DB::table('customer_quotes')->where('request_id', $id)->where('status', 'draft')->update(['status' => 'withdrawn', 'updated_at' => now()]);
            DB::table('shipment_requests')->where('id', $id)->update(['status' => 'rejected', 'closing_reason' => mb_substr($reason, 0, 200), 'decided_at' => now(), 'updated_at' => now()]);
            $this->audit->record('shipments.request.rejected', ['actor_user_id' => $actorId, 'request_id' => $id]);

            return $this->present($id);
        });
    }

    // ------------------------------------------------------------------ internals

    /** @return array{missing: list<string>, outdated: list<string>} service keys (`root` for the request form) */
    private function readiness(string $id, string $path): array
    {
        $strategy = $this->intake->for($path);
        $needed = ['root' => $strategy->rootServiceKey()];
        foreach (DB::table('shipment_request_services as rs')->join('services as s', 's.id', '=', 'rs.service_id')->where('rs.request_id', $id)->pluck('s.key') as $k) {
            $needed[$k] = $k;
        }
        $missing = [];
        $outdated = [];
        if (count($needed) === 1 && $strategy->requiresServiceSelection()) {
            $missing[] = 'services'; // at least one fulfilment service (not on a path whose services are derived)
        }
        foreach ($needed as $label => $key) {
            $row = DB::table('shipment_request_forms as f')->join('services as s', 's.id', '=', 'f.service_id')->join('form_submissions as sub', 'sub.id', '=', 'f.submission_id')
                ->join('form_versions as v', 'v.id', '=', 'sub.form_version_id')->where('f.request_id', $id)->where('s.key', $key)
                ->first(['sub.status', 'v.status as version_status']);
            if ($row === null || $row->status !== 'submitted') {
                $missing[] = $label;
            } elseif ($row->version_status !== 'published') {
                $outdated[] = $label;
            }
        }

        return ['missing' => $missing, 'outdated' => $outdated];
    }

    private function unlink(object $link): void
    {
        DB::table('shipment_request_forms')->where('id', $link->id)->delete();
        DB::table('form_submissions')->where('id', $link->submission_id)->update(['subject_type' => null, 'subject_id' => null]);
    }

    private function mine(ActingContext $context, string $id, bool $lock): object
    {
        $query = DB::table('shipment_requests')->where('id', $id);
        $row = Str::isUuid($id) ? ($lock ? $query->lockForUpdate()->first() : $query->first()) : null;
        if ($row === null || ! Ownership::allows($row, $context)) {
            throw new ApiDomainException('request_not_found', 404, __('api.shipments.request_not_found'));
        }

        return $row;
    }

    private function lock(string $id): object
    {
        $row = Str::isUuid($id) ? DB::table('shipment_requests')->where('id', $id)->lockForUpdate()->first() : null;
        if ($row === null) {
            throw new ApiDomainException('request_not_found', 404, __('api.shipments.request_not_found'));
        }

        return $row;
    }

    private function assertEditable(object $request): void
    {
        if (! in_array($request->status, self::EDITABLE, true)) {
            throw new ApiDomainException('request_not_editable', 409, __('api.shipments.request_not_editable'));
        }
    }

    /** @return array<string, mixed> */
    private function present(string $id): array
    {
        $r = DB::table('shipment_requests')->where('id', $id)->first();
        $services = DB::table('shipment_request_services as rs')->join('services as s', 's.id', '=', 'rs.service_id')->where('rs.request_id', $id)->orderBy('s.sort')->orderBy('s.id')->pluck('s.key')->all();
        $forms = DB::table('shipment_request_forms as f')->join('services as s', 's.id', '=', 'f.service_id')->join('form_submissions as sub', 'sub.id', '=', 'f.submission_id')
            ->where('f.request_id', $id)->orderBy('f.id')->get(['f.role', 's.key', 'sub.id as submission_id', 'sub.status'])
            ->map(fn ($f): array => ['role' => $f->role, 'service' => $f->key, 'submission_id' => $f->submission_id, 'status' => $f->status])->all();
        $quote = DB::table('customer_quotes')->where('request_id', $id)->where('status', '<>', 'draft')->orderByDesc('version')->first();
        $shipment = DB::table('shipments')->where('request_id', $id)->first();
        $readiness = in_array($r->status, self::EDITABLE, true) && $this->intake->for((string) $r->entry_path)->isAvailable() ? $this->readiness($id, (string) $r->entry_path) : null;

        return [
            'id' => $r->id, 'reference' => $r->reference, 'status' => $r->status, 'entry_path' => $r->entry_path, 'country' => $r->country_code,
            'services' => $services, 'forms' => $forms, 'missing' => $readiness['missing'] ?? [], 'staff_message' => $r->staff_message, 'closing_reason' => $r->closing_reason,
            'quote' => $quote === null ? null : ['id' => $quote->id, 'status' => $quote->status, 'total_minor' => (int) $quote->total_minor, 'currency' => $quote->currency_code],
            'shipment' => $shipment === null ? null : ['id' => $shipment->id, 'tracking_number' => $shipment->tracking_number, 'status' => $shipment->status],
            'submitted_at' => $r->submitted_at === null ? null : Carbon::parse((string) $r->submitted_at)->toIso8601String(),
            'created_at' => Carbon::parse((string) $r->created_at)->toIso8601String(),
        ];
    }
}
