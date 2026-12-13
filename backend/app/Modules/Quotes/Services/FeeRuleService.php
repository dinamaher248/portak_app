<?php

declare(strict_types=1);

namespace App\Modules\Quotes\Services;

use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Staff-managed fixed fees per service, country and currency (D6-08). Percentage fees are NOT implemented (O21): a
 * percentage of an unverified goods value would be an estimate dressed as a price. Rules never change an issued quote:
 * a quote copies the amount into its lines.
 */
final class FeeRuleService
{
    public const MAX_MINOR = 1_000_000_000_000;

    public function __construct(private readonly AuditRecorder $audit)
    {
    }

    /** @return list<array<string, mixed>> */
    public function list(?string $serviceKey, ?string $country, ?string $status): array
    {
        return DB::table('fee_rules as f')->join('services as s', 's.id', '=', 'f.service_id')
            ->when($serviceKey, fn ($q, $v) => $q->where('s.key', (string) $v))
            ->when($country, fn ($q, $v) => $q->where('f.country_code', strtoupper((string) $v)))
            ->when($status, fn ($q, $v) => $q->where('f.status', (string) $v))
            ->orderBy('f.country_code')->orderBy('s.key')->orderBy('f.id')->select('f.*', 's.key as service_key')->get()
            ->map(fn ($r): array => $this->present($r))->all();
    }

    /** @param array<string, mixed> $d service, currency, amount_minor, label, valid_from, valid_to */
    public function create(array $d, int $actorId): array
    {
        return DB::transaction(function () use ($d, $actorId): array {
            $service = $this->fulfilmentService((string) $d['service'], (string) $d['country']);
            $currency = $this->currency((string) $d['currency']);
            $this->assertNoOverlap((int) $service->id, $service->country_code, $currency, $d['valid_from'] ?? null, $d['valid_to'] ?? null, null);

            $id = (int) DB::table('fee_rules')->insertGetId([
                'service_id' => $service->id, 'country_code' => $service->country_code, 'currency_code' => $currency, 'kind' => 'fixed',
                'amount_minor' => (int) $d['amount_minor'], 'label' => json_encode($d['label'], JSON_UNESCAPED_UNICODE), 'status' => 'active',
                'valid_from' => $d['valid_from'] ?? null, 'valid_to' => $d['valid_to'] ?? null, 'created_by' => $actorId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record('quotes.fee_rule.created', ['actor_user_id' => $actorId, 'fee_rule_id' => $id, 'service_id' => (int) $service->id, 'amount_minor' => (int) $d['amount_minor'], 'currency_code' => $currency]);

            return $this->show($id);
        });
    }

    /** @param array<string, mixed> $d amount_minor, label, valid_from, valid_to (all optional) */
    public function update(int $id, array $d, int $actorId): array
    {
        return DB::transaction(function () use ($id, $d, $actorId): array {
            $rule = $this->lock($id);
            $from = array_key_exists('valid_from', $d) ? $d['valid_from'] : $rule->valid_from;
            $to = array_key_exists('valid_to', $d) ? $d['valid_to'] : $rule->valid_to;
            if ($from !== null && $to !== null && $to < $from) {
                throw ValidationException::withMessages(['valid_to' => [(string) __('validation.after_or_equal', ['attribute' => 'valid_to', 'date' => 'valid_from'])]]);
            }
            if ($rule->status === 'active') {
                $this->assertNoOverlap((int) $rule->service_id, $rule->country_code, $rule->currency_code, $from, $to, $id);
            }
            $set = ['valid_from' => $from, 'valid_to' => $to, 'updated_at' => now()];
            if (isset($d['amount_minor'])) {
                $set['amount_minor'] = (int) $d['amount_minor'];
            }
            if (isset($d['label'])) {
                $set['label'] = json_encode($d['label'], JSON_UNESCAPED_UNICODE);
            }
            DB::table('fee_rules')->where('id', $id)->update($set);
            $this->audit->record('quotes.fee_rule.updated', ['actor_user_id' => $actorId, 'fee_rule_id' => $id, 'amount_minor' => (int) ($set['amount_minor'] ?? $rule->amount_minor), 'currency_code' => $rule->currency_code]);

            return $this->show($id);
        });
    }

    public function setStatus(int $id, string $to, int $actorId): array
    {
        return DB::transaction(function () use ($id, $to, $actorId): array {
            $rule = $this->lock($id);
            if ($rule->status !== $to) {
                if ($to === 'active') {
                    $this->assertNoOverlap((int) $rule->service_id, $rule->country_code, $rule->currency_code, $rule->valid_from, $rule->valid_to, $id);
                }
                DB::table('fee_rules')->where('id', $id)->update(['status' => $to, 'updated_at' => now()]);
                $this->audit->record('quotes.fee_rule.status_changed', ['actor_user_id' => $actorId, 'fee_rule_id' => $id, 'from' => $rule->status, 'to' => $to]);
            }

            return $this->show($id);
        });
    }

    /** The single active rule that applies on `$date`, or null. */
    public function resolve(int $serviceId, string $country, string $currency, string $date): ?object
    {
        return DB::table('fee_rules')->where('service_id', $serviceId)->where('country_code', $country)->where('currency_code', $currency)
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $date))
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date))
            ->orderByDesc('id')->first();
    }

    /** @return array<string, mixed> */
    public function show(int $id): array
    {
        $row = DB::table('fee_rules as f')->join('services as s', 's.id', '=', 'f.service_id')->where('f.id', $id)->select('f.*', 's.key as service_key')->first();
        if ($row === null) {
            throw new ApiDomainException('fee_rule_not_found', 404, __('api.shipments.fee_rule_not_found'));
        }

        return $this->present($row);
    }

    private function lock(int $id): object
    {
        $row = DB::table('fee_rules')->where('id', $id)->lockForUpdate()->first();
        if ($row === null) {
            throw new ApiDomainException('fee_rule_not_found', 404, __('api.shipments.fee_rule_not_found'));
        }

        return $row;
    }

    private function fulfilmentService(string $key, string $country): object
    {
        $service = DB::table('services')->where('key', $key)->where('country_code', strtoupper($country))->where('kind', 'fulfilment_service')->lockForUpdate()->first();
        if ($service === null) {
            throw new ApiDomainException('service_not_found', 404, __('api.forms.service_not_found'));
        }

        return $service;
    }

    private function currency(string $code): string
    {
        $code = strtoupper($code);
        if (! DB::table('currencies')->where('code', $code)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['currency' => [(string) __('validation.exists', ['attribute' => 'currency'])]]);
        }

        return $code;
    }

    /** Two ACTIVE rules for one service, country and currency may never both apply on the same day. The service row is locked by the caller of create(); update/activate lock the rule. */
    private function assertNoOverlap(int $serviceId, string $country, string $currency, mixed $from, mixed $to, ?int $exceptId): void
    {
        DB::table('services')->where('id', $serviceId)->lockForUpdate()->first();
        $others = DB::table('fee_rules')->where('service_id', $serviceId)->where('country_code', $country)->where('currency_code', $currency)
            ->where('status', 'active')->when($exceptId, fn ($q, $v) => $q->where('id', '<>', $v))->get(['valid_from', 'valid_to']);
        $a = [$from === null ? '0000-01-01' : Carbon::parse((string) $from)->toDateString(), $to === null ? '9999-12-31' : Carbon::parse((string) $to)->toDateString()];
        foreach ($others as $o) {
            $b = [$o->valid_from === null ? '0000-01-01' : Carbon::parse((string) $o->valid_from)->toDateString(), $o->valid_to === null ? '9999-12-31' : Carbon::parse((string) $o->valid_to)->toDateString()];
            if ($a[0] <= $b[1] && $b[0] <= $a[1]) {
                throw new ApiDomainException('fee_rule_overlap', 409, __('api.shipments.fee_rule_overlap'));
            }
        }
    }

    /** @return array<string, mixed> */
    private function present(object $r): array
    {
        return [
            'id' => (int) $r->id, 'service' => $r->service_key, 'country' => $r->country_code, 'currency' => $r->currency_code, 'kind' => $r->kind,
            'amount_minor' => (int) $r->amount_minor, 'label' => json_decode((string) $r->label, true), 'status' => $r->status,
            'valid_from' => $r->valid_from === null ? null : Carbon::parse((string) $r->valid_from)->toDateString(),
            'valid_to' => $r->valid_to === null ? null : Carbon::parse((string) $r->valid_to)->toDateString(),
        ];
    }
}
