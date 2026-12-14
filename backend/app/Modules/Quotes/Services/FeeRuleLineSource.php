<?php

declare(strict_types=1);

namespace App\Modules\Quotes\Services;

use App\Modules\Quotes\Contracts\QuoteLineSource;

/** One line per selected service that has an active fixed fee rule today. Services without a rule get no line: staff add one by hand. */
final class FeeRuleLineSource implements QuoteLineSource
{
    public function __construct(private readonly FeeRuleService $rules)
    {
    }

    public function linesFor(object $request, array $serviceIds, string $currency): array
    {
        $lines = [];
        foreach ($serviceIds as $serviceId) {
            $rule = $this->rules->resolve($serviceId, (string) $request->country_code, $currency, now()->toDateString());
            if ($rule === null) {
                continue;
            }
            $lines[] = [
                'service_id' => $serviceId, 'fee_rule_id' => (int) $rule->id, 'source' => 'fee_rule',
                'description' => json_decode((string) $rule->label, true), 'amount_minor' => (int) $rule->amount_minor,
            ];
        }

        return $lines;
    }
}
