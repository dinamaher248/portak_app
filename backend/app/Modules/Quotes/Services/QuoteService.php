<?php

declare(strict_types=1);

namespace App\Modules\Quotes\Services;

use App\Modules\Notifications\Services\NotificationDispatcher;
use App\Modules\Quotes\Contracts\QuoteLineSource;
use App\Modules\Roles\Authorization\ActingContext;
use App\Modules\Shipments\Services\ShipmentConvergenceService;
use App\Modules\Shipments\Support\Ownership;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use App\Support\Identifiers\Reference;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Quotation engine (D6-06..D6-14).
 *
 * Lifecycle: draft -> issued -> accepted | rejected | expired | superseded | withdrawn. Only a DRAFT has editable
 * lines; ISSUING freezes lines, total, currency and validity (also enforced by a PostgreSQL trigger). Accepting is a
 * customer decision about the PRICE only: it moves no money and approves no charge (docs/06, three separate decisions).
 * Customers never see a draft.
 *
 * Lock order everywhere: request row, then quote row.
 */
final class QuoteService
{
    /** @param iterable<QuoteLineSource> $sources */
    public function __construct(
        private readonly iterable $sources,
        private readonly ShipmentConvergenceService $convergence,
        private readonly NotificationDispatcher $notifications,
        private readonly AuditRecorder $audit,
    ) {
    }

    // ------------------------------------------------------------------ building (system / staff)

    /** Builds version N+1 as a draft from every line source. Called by the request service on submission. */
    public function buildDraft(object $request, ?int $actorId): string
    {
        $currency = $this->currencyFor((string) $request->country_code);
        $serviceIds = $this->requestServiceIds((string) $request->id);

        $lines = [];
        foreach ($this->sources as $source) {
            array_push($lines, ...$source->linesFor($request, $serviceIds, $currency));
        }

        return $this->insertDraft($request, $currency, $lines, $actorId);
    }

    /**
     * Staff start a new version. A draft is returned as is; an ISSUED quote is superseded (the customer can no longer
     * accept it) and its lines are copied into the new draft.
     *
     * @return array<string, mixed>
     */
    public function newVersion(string $requestId, int $actorId): array
    {
        return DB::transaction(function () use ($requestId, $actorId): array {
            $request = $this->lockRequest($requestId);
            if (! in_array($request->status, ['in_review', 'awaiting_customer', 'quoted'], true)) {
                throw new ApiDomainException('request_not_reviewable', 409, __('api.shipments.request_not_reviewable'));
            }
            $open = DB::table('customer_quotes')->where('request_id', $requestId)->whereIn('status', ['draft', 'issued'])->lockForUpdate()->first();
            if ($open !== null && $open->status === 'draft') {
                return $this->present((string) $open->id, true);
            }

            $lines = [];
            $currency = $this->currencyFor((string) $request->country_code);
            if ($open !== null) {
                $currency = (string) $open->currency_code;
                $lines = DB::table('customer_quote_lines')->where('quote_id', $open->id)->orderBy('position')->get()->map(fn ($l): array => [
                    'service_id' => $l->service_id === null ? null : (int) $l->service_id, 'fee_rule_id' => $l->fee_rule_id === null ? null : (int) $l->fee_rule_id,
                    'source' => $l->source, 'description' => json_decode((string) $l->description, true), 'amount_minor' => (int) $l->amount_minor,
                ])->all();
                DB::table('customer_quotes')->where('id', $open->id)->update(['status' => 'superseded', 'updated_at' => now()]);
                $this->audit->record('quotes.quote.superseded', ['actor_user_id' => $actorId, 'request_id' => $requestId, 'quote_id' => (string) $open->id]);
            }
            $id = $this->insertDraft($request, $currency, $lines, $actorId);
            if ($request->status === 'quoted') {
                DB::table('shipment_requests')->where('id', $requestId)->update(['status' => 'in_review', 'updated_at' => now()]);
            }

            return $this->present($id, true);
        });
    }

    /**
     * Replaces ALL lines of a draft (manual lines). `service` is a fulfilment service key of THIS request or null
     * (a general line): a line for a service the customer did not request is refused (scope guard, docs/06).
     *
     * @param  list<array{service?: string|null, description: array<string, string>, amount_minor: int}>  $lines
     */
    public function replaceLines(string $quoteId, array $lines, int $actorId): array
    {
        return DB::transaction(function () use ($quoteId, $lines, $actorId): array {
            [$request, $quote] = $this->lockForStaff($quoteId);
            $this->assertDraft($quote);
            if (count($lines) > (int) config('portak_shipments.quote.max_lines')) {
                throw ValidationException::withMessages(['lines' => [(string) __('validation.max.array', ['attribute' => 'lines', 'max' => config('portak_shipments.quote.max_lines')])]]);
            }

            $byKey = DB::table('shipment_request_services as rs')->join('services as s', 's.id', '=', 'rs.service_id')->where('rs.request_id', $request->id)->pluck('s.id', 's.key');
            $rows = [];
            foreach (array_values($lines) as $i => $line) {
                $key = $line['service'] ?? null;
                if ($key !== null && ! isset($byKey[$key])) {
                    throw new ApiDomainException('quote_out_of_scope', 422, __('api.shipments.quote_out_of_scope'));
                }
                $rows[] = [
                    'service_id' => $key === null ? null : (int) $byKey[$key], 'fee_rule_id' => null, 'source' => 'manual',
                    'description' => $line['description'], 'amount_minor' => (int) $line['amount_minor'],
                ];
            }
            $this->writeLines($quoteId, $rows);
            $this->audit->record('quotes.quote.lines_replaced', ['actor_user_id' => $actorId, 'request_id' => (string) $request->id, 'quote_id' => $quoteId, 'count' => count($rows)]);

            return $this->present($quoteId, true);
        });
    }

    /**
     * Appends manual lines (local costs: customs, handling...) to a draft WITHOUT touching the existing ones, so the sourcing line
     * of Path 1 keeps its source. Same scope guard as replaceLines.
     *
     * @param  list<array{service?: string|null, description: array<string, string>, amount_minor: int}>  $lines
     */
    public function appendLines(string $quoteId, array $lines, int $actorId): array
    {
        return DB::transaction(function () use ($quoteId, $lines, $actorId): array {
            [$request, $quote] = $this->lockForStaff($quoteId);
            $this->assertDraft($quote);
            $byKey = DB::table('shipment_request_services as rs')->join('services as s', 's.id', '=', 'rs.service_id')->where('rs.request_id', $request->id)->pluck('s.id', 's.key');
            $rows = DB::table('customer_quote_lines')->where('quote_id', $quoteId)->orderBy('position')->get()->map(fn ($l): array => [
                'service_id' => $l->service_id === null ? null : (int) $l->service_id, 'fee_rule_id' => $l->fee_rule_id === null ? null : (int) $l->fee_rule_id,
                'source' => $l->source, 'description' => json_decode((string) $l->description, true), 'amount_minor' => (int) $l->amount_minor,
            ])->all();
            foreach ($lines as $line) {
                $key = $line['service'] ?? null;
                if ($key !== null && ! isset($byKey[$key])) {
                    throw new ApiDomainException('quote_out_of_scope', 422, __('api.shipments.quote_out_of_scope'));
                }
                $rows[] = ['service_id' => $key === null ? null : (int) $byKey[$key], 'fee_rule_id' => null, 'source' => 'manual', 'description' => $line['description'], 'amount_minor' => (int) $line['amount_minor']];
            }
            if (count($rows) > (int) config('portak_shipments.quote.max_lines')) {
                throw ValidationException::withMessages(['lines' => [(string) __('validation.max.array', ['attribute' => 'lines', 'max' => config('portak_shipments.quote.max_lines')])]]);
            }
            $this->writeLines($quoteId, $rows);
            $this->audit->record('quotes.quote.lines_replaced', ['actor_user_id' => $actorId, 'request_id' => (string) $request->id, 'quote_id' => $quoteId, 'count' => count($rows)]);

            return $this->present($quoteId, true);
        });
    }

    /** Throws the lines away and rebuilds them from the current fee rules. */
    public function rebuildFromRules(string $quoteId, int $actorId): array
    {
        return DB::transaction(function () use ($quoteId, $actorId): array {
            [$request, $quote] = $this->lockForStaff($quoteId);
            $this->assertDraft($quote);
            $rows = [];
            foreach ($this->sources as $source) {
                array_push($rows, ...$source->linesFor($request, $this->requestServiceIds((string) $request->id), (string) $quote->currency_code));
            }
            $this->writeLines($quoteId, $rows);
            $this->audit->record('quotes.quote.lines_replaced', ['actor_user_id' => $actorId, 'request_id' => (string) $request->id, 'quote_id' => $quoteId, 'count' => count($rows)]);

            return $this->present($quoteId, true);
        });
    }

    // ------------------------------------------------------------------ issuing

    /** @return array<string, mixed> */
    public function issue(string $quoteId, int $actorId, ?int $validityDays = null): array
    {
        return DB::transaction(function () use ($quoteId, $actorId, $validityDays): array {
            [$request, $quote] = $this->lockForStaff($quoteId);
            $this->doIssue($request, $quote, $actorId, $validityDays);

            return $this->present($quoteId, true);
        });
    }

    /** The system issues the draft it just built (auto-issue). Same checks, no staff actor. */
    public function issueAsSystem(string $quoteId): void
    {
        $request = DB::table('customer_quotes')->where('id', $quoteId)->value('request_id');
        $request = $this->lockRequest((string) $request);
        $quote = DB::table('customer_quotes')->where('id', $quoteId)->lockForUpdate()->first();
        $this->doIssue($request, $quote, null, null);
    }

    private function doIssue(object $request, object $quote, ?int $actorId, ?int $validityDays): void
    {
        $this->assertDraft($quote);
        if ($request->status !== 'in_review') {
            throw new ApiDomainException('request_not_reviewable', 409, __('api.shipments.request_not_reviewable'));
        }

        app(\App\Modules\Shipments\Services\Intake\IntakeRegistry::class)->for((string) $request->entry_path)->assertQuotable($request, $quote);
        $covered = DB::table('customer_quote_lines')->where('quote_id', $quote->id)->whereNotNull('service_id')->pluck('service_id')->map(fn ($v) => (int) $v)->all();
        $needed = $this->requestServiceIds((string) $request->id);
        $total = (int) DB::table('customer_quote_lines')->where('quote_id', $quote->id)->sum('amount_minor');
        if ($total <= 0 || array_diff($needed, $covered) !== []) {
            throw new ApiDomainException('quote_incomplete', 409, __('api.shipments.quote_incomplete'));
        }

        $days = max(1, $validityDays ?? (int) config('portak_shipments.quote.validity_days'));
        DB::table('customer_quotes')->where('id', $quote->id)->update([
            'status' => 'issued', 'total_minor' => $total, 'issued_by' => $actorId, 'issued_at' => now(), 'valid_until' => now()->addDays($days), 'updated_at' => now(),
        ]);
        DB::table('shipment_requests')->where('id', $request->id)->update(['status' => 'quoted', 'updated_at' => now()]);

        $this->audit->record('quotes.quote.issued', [
            'actor_user_id' => $actorId, 'request_id' => (string) $request->id, 'quote_id' => (string) $quote->id,
            'total_minor' => $total, 'currency_code' => (string) $quote->currency_code,
        ]);
        $this->notifications->notify((int) $request->customer_id, 'quote_issued', ['reference' => (string) $quote->reference, 'quote_id' => (string) $quote->id], $request->organization_id === null ? null : (int) $request->organization_id);
    }

    /** An issued quote taken back before the customer decided: the request returns to review. */
    public function withdraw(string $quoteId, int $actorId): array
    {
        return DB::transaction(function () use ($quoteId, $actorId): array {
            [$request, $quote] = $this->lockForStaff($quoteId);
            if ($quote->status !== 'issued') {
                throw new ApiDomainException('quote_not_issued', 409, __('api.shipments.quote_not_issued'));
            }
            DB::table('customer_quotes')->where('id', $quoteId)->update(['status' => 'withdrawn', 'updated_at' => now()]);
            DB::table('shipment_requests')->where('id', $request->id)->update(['status' => 'in_review', 'updated_at' => now()]);
            $this->audit->record('quotes.quote.withdrawn', ['actor_user_id' => $actorId, 'request_id' => (string) $request->id, 'quote_id' => $quoteId]);

            return $this->present($quoteId, true);
        });
    }

    // ------------------------------------------------------------------ customer decisions

    /**
     * Accepts an ISSUED, unexpired quote and converges to ONE shipment in the same transaction (docs/06). The
     * acceptance is irreversible and moves no money.
     *
     * @return array<string, mixed> the quote and the new shipment's id and tracking number
     */
    public function accept(ActingContext $context, string $quoteId): array
    {
        $expired = false;
        $result = DB::transaction(function () use ($context, $quoteId, &$expired): ?array {
            [$request, $quote] = $this->lockForCustomer($context, $quoteId);
            $this->assertOpen($quote);
            if ($this->isExpired($quote)) {
                $this->markExpired($request, $quote);
                $expired = true;

                return null;
            }

            DB::table('customer_quote_decisions')->insert(['quote_id' => $quoteId, 'decision' => 'accepted', 'decided_by' => $context->user->getKey(), 'reason' => null, 'created_at' => now()]);
            DB::table('customer_quotes')->where('id', $quoteId)->update(['status' => 'accepted', 'updated_at' => now()]);
            DB::table('shipment_requests')->where('id', $request->id)->update(['status' => 'accepted', 'decided_at' => now(), 'updated_at' => now()]);
            $accepted = DB::table('customer_quotes')->where('id', $quoteId)->first();
            $shipment = $this->convergence->createFromAcceptedQuote($accepted, $request);
            $this->audit->record('quotes.quote.accepted', [
                'actor_user_id' => $context->user->getKey(), 'request_id' => (string) $request->id, 'quote_id' => $quoteId,
                'shipment_id' => $shipment['id'], 'total_minor' => (int) $quote->total_minor, 'currency_code' => (string) $quote->currency_code,
            ]);

            return ['quote' => $this->present($quoteId, false), 'shipment' => $shipment];
        });
        if ($expired) {
            throw new ApiDomainException('quote_expired', 409, __('api.shipments.quote_expired'));
        }

        return $result;
    }

    public function reject(ActingContext $context, string $quoteId, ?string $reason): array
    {
        return DB::transaction(function () use ($context, $quoteId, $reason): array {
            [$request, $quote] = $this->lockForCustomer($context, $quoteId);
            $this->assertOpen($quote);
            DB::table('customer_quote_decisions')->insert(['quote_id' => $quoteId, 'decision' => 'rejected', 'decided_by' => $context->user->getKey(), 'reason' => $reason === null ? null : mb_substr($reason, 0, 500), 'created_at' => now()]);
            DB::table('customer_quotes')->where('id', $quoteId)->update(['status' => 'rejected', 'updated_at' => now()]);
            DB::table('shipment_requests')->where('id', $request->id)->update(['status' => 'rejected', 'decided_at' => now(), 'closing_reason' => $reason === null ? null : mb_substr($reason, 0, 200), 'updated_at' => now()]);
            $this->audit->record('quotes.quote.rejected', ['actor_user_id' => $context->user->getKey(), 'request_id' => (string) $request->id, 'quote_id' => $quoteId]);

            return $this->present($quoteId, false);
        });
    }

    /** Marks every issued quote past its validity as expired (and its quoted request). @return int number of quotes expired */
    public function expireDue(): int
    {
        $count = 0;
        $ids = DB::table('customer_quotes')->where('status', 'issued')->where('valid_until', '<', now())->pluck('id', 'request_id');
        foreach ($ids as $requestId => $quoteId) {
            $count += DB::transaction(function () use ($requestId, $quoteId): int {
                $request = DB::table('shipment_requests')->where('id', $requestId)->lockForUpdate()->first();
                $quote = DB::table('customer_quotes')->where('id', $quoteId)->lockForUpdate()->first();
                if ($request === null || $quote === null || $quote->status !== 'issued' || ! $this->isExpired($quote)) {
                    return 0;
                }
                $this->markExpired($request, $quote);

                return 1;
            });
        }

        return $count;
    }

    // ------------------------------------------------------------------ reads

    /** @return list<array<string, mixed>> issued-or-later quotes of the caller's request, newest version first (never drafts) */
    public function listForCustomer(ActingContext $context, string $requestId): array
    {
        $request = Str::isUuid($requestId) ? DB::table('shipment_requests')->where('id', $requestId)->first() : null;
        if ($request === null || ! Ownership::allows($request, $context)) {
            throw new ApiDomainException('request_not_found', 404, __('api.shipments.request_not_found'));
        }

        return DB::table('customer_quotes')->where('request_id', $requestId)->where('status', '<>', 'draft')->orderByDesc('version')->pluck('id')
            ->map(fn ($id): array => $this->present((string) $id, false))->all();
    }

    /** @return array<string, mixed> */
    public function showForCustomer(ActingContext $context, string $quoteId): array
    {
        $quote = Str::isUuid($quoteId) ? DB::table('customer_quotes')->where('id', $quoteId)->first() : null;
        if ($quote === null || $quote->status === 'draft' || ! Ownership::allows($quote, $context)) {
            throw new ApiDomainException('quote_not_found', 404, __('api.shipments.quote_not_found'));
        }

        return $this->present($quoteId, false);
    }

    /** @return array<string, mixed> staff see drafts too */
    public function showForStaff(string $quoteId): array
    {
        if (! Str::isUuid($quoteId) || ! DB::table('customer_quotes')->where('id', $quoteId)->exists()) {
            throw new ApiDomainException('quote_not_found', 404, __('api.shipments.quote_not_found'));
        }

        return $this->present($quoteId, true);
    }

    /** @return list<array<string, mixed>> */
    public function listForStaff(string $requestId): array
    {
        return DB::table('customer_quotes')->where('request_id', $requestId)->orderByDesc('version')->pluck('id')->map(fn ($id): array => $this->present((string) $id, true))->all();
    }

    /** @return array<string, mixed> */
    public function present(string $id, bool $staff): array
    {
        $q = DB::table('customer_quotes as q')->join('shipment_requests as r', 'r.id', '=', 'q.request_id')->where('q.id', $id)
            ->select('q.*', 'r.reference as request_reference')->first();
        $lines = DB::table('customer_quote_lines as l')->leftJoin('services as s', 's.id', '=', 'l.service_id')->where('l.quote_id', $id)->orderBy('l.position')
            ->select('l.*', 's.key as service_key')->get()->map(fn ($l): array => [
                'position' => (int) $l->position, 'service' => $l->service_key, 'description' => json_decode((string) $l->description, true),
                'amount_minor' => (int) $l->amount_minor,
            ] + ($staff ? ['source' => $l->source, 'fee_rule_id' => $l->fee_rule_id === null ? null : (int) $l->fee_rule_id] : []))->all();
        $decision = DB::table('customer_quote_decisions')->where('quote_id', $id)->first();

        return [
            'id' => $q->id, 'reference' => $q->reference, 'request_id' => $q->request_id, 'request_reference' => $q->request_reference, 'version' => (int) $q->version,
            'status' => $q->status, 'currency' => $q->currency_code, 'total_minor' => (int) $q->total_minor, 'lines' => $lines,
            'issued_at' => $this->iso($q->issued_at), 'valid_until' => $this->iso($q->valid_until),
            'decision' => $decision === null ? null : ['decision' => $decision->decision, 'reason' => $decision->reason, 'at' => $this->iso($decision->created_at)],
        ];
    }

    // ------------------------------------------------------------------ internals

    /** @param list<array<string, mixed>> $lines */
    private function insertDraft(object $request, string $currency, array $lines, ?int $actorId): string
    {
        $id = (string) Str::uuid();
        $version = (int) DB::table('customer_quotes')->where('request_id', $request->id)->max('version') + 1;
        DB::table('customer_quotes')->insert([
            'id' => $id, 'reference' => Reference::make('QT', 'customer_quotes', 'reference'), 'request_id' => $request->id,
            'customer_id' => $request->customer_id, 'organization_id' => $request->organization_id, 'version' => $version, 'status' => 'draft',
            'currency_code' => $currency, 'total_minor' => 0, 'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->writeLines($id, $lines);
        $this->audit->record('quotes.quote.drafted', ['actor_user_id' => $actorId, 'request_id' => (string) $request->id, 'quote_id' => $id, 'version_no' => $version]);

        return $id;
    }

    /** @param list<array<string, mixed>> $lines */
    private function writeLines(string $quoteId, array $lines): void
    {
        $max = FeeRuleService::MAX_MINOR;
        DB::table('customer_quote_lines')->where('quote_id', $quoteId)->delete();
        $total = 0;
        foreach (array_values($lines) as $i => $l) {
            $amount = (int) $l['amount_minor'];
            if ($amount < 0 || $amount > $max) {
                throw ValidationException::withMessages(['lines.'.$i.'.amount_minor' => [(string) __('validation.between.numeric', ['attribute' => 'amount_minor', 'min' => 0, 'max' => $max])]]);
            }
            $total += $amount;
            DB::table('customer_quote_lines')->insert([
                'quote_id' => $quoteId, 'position' => $i + 1, 'service_id' => $l['service_id'], 'fee_rule_id' => $l['fee_rule_id'], 'source' => $l['source'],
                'description' => json_encode($l['description'], JSON_UNESCAPED_UNICODE), 'amount_minor' => $amount, 'created_at' => now(),
            ]);
        }
        if ($total > $max) {
            throw ValidationException::withMessages(['lines' => [(string) __('validation.max.numeric', ['attribute' => 'total', 'max' => $max])]]);
        }
        DB::table('customer_quotes')->where('id', $quoteId)->update(['total_minor' => $total, 'updated_at' => now()]);
    }

    /** @return list<int> */
    private function requestServiceIds(string $requestId): array
    {
        return DB::table('shipment_request_services')->where('request_id', $requestId)->orderBy('service_id')->pluck('service_id')->map(fn ($v) => (int) $v)->all();
    }

    private function currencyFor(string $country): string
    {
        $currency = config('portak_shipments.country_currency.'.$country);
        if (! is_string($currency) || ! DB::table('currencies')->where('code', $currency)->where('is_active', true)->exists()) {
            throw new ApiDomainException('currency_unavailable', 409, __('api.shipments.currency_unavailable'));
        }

        return $currency;
    }

    private function lockRequest(string $requestId): object
    {
        $request = Str::isUuid($requestId) ? DB::table('shipment_requests')->where('id', $requestId)->lockForUpdate()->first() : null;
        if ($request === null) {
            throw new ApiDomainException('request_not_found', 404, __('api.shipments.request_not_found'));
        }

        return $request;
    }

    /** @return array{0: object, 1: object} request, quote (both locked) */
    private function lockForStaff(string $quoteId): array
    {
        $requestId = Str::isUuid($quoteId) ? DB::table('customer_quotes')->where('id', $quoteId)->value('request_id') : null;
        if ($requestId === null) {
            throw new ApiDomainException('quote_not_found', 404, __('api.shipments.quote_not_found'));
        }
        $request = $this->lockRequest((string) $requestId);
        $quote = DB::table('customer_quotes')->where('id', $quoteId)->lockForUpdate()->first();

        return [$request, $quote];
    }

    /** @return array{0: object, 1: object} */
    private function lockForCustomer(ActingContext $context, string $quoteId): array
    {
        $head = Str::isUuid($quoteId) ? DB::table('customer_quotes')->where('id', $quoteId)->first() : null;
        if ($head === null || $head->status === 'draft' || ! Ownership::allows($head, $context)) {
            throw new ApiDomainException('quote_not_found', 404, __('api.shipments.quote_not_found'));
        }
        $request = $this->lockRequest((string) $head->request_id);
        $quote = DB::table('customer_quotes')->where('id', $quoteId)->lockForUpdate()->first();

        return [$request, $quote];
    }

    private function assertDraft(object $quote): void
    {
        if ($quote->status !== 'draft') {
            throw new ApiDomainException('quote_not_editable', 409, __('api.shipments.quote_not_editable'));
        }
    }

    private function assertOpen(object $quote): void
    {
        if ($quote->status === 'expired') {
            throw new ApiDomainException('quote_expired', 409, __('api.shipments.quote_expired'));
        }
        if ($quote->status !== 'issued') {
            throw new ApiDomainException('quote_not_issued', 409, __('api.shipments.quote_not_issued'));
        }
    }

    private function isExpired(object $quote): bool
    {
        return $quote->valid_until !== null && Carbon::parse((string) $quote->valid_until)->isPast();
    }

    private function markExpired(object $request, object $quote): void
    {
        DB::table('customer_quotes')->where('id', $quote->id)->update(['status' => 'expired', 'updated_at' => now()]);
        if ($request->status === 'quoted') {
            DB::table('shipment_requests')->where('id', $request->id)->update(['status' => 'expired', 'decided_at' => now(), 'updated_at' => now()]);
        }
        $this->audit->record('quotes.quote.expired', ['request_id' => (string) $request->id, 'quote_id' => (string) $quote->id]);
    }

    private function iso(mixed $v): ?string
    {
        return $v === null ? null : Carbon::parse((string) $v)->toIso8601String();
    }
}
