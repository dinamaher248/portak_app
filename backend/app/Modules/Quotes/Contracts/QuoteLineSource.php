<?php

declare(strict_types=1);

namespace App\Modules\Quotes\Contracts;

/**
 * Produces the priced lines of a draft quote (docs/06). Step 06 ships ONE source (fee rules); later sources
 * (percentage of goods value, broker or China Partner estimates) implement the same contract and are added to the
 * builder's list, so no intake path changes when a pricing source is added.
 */
interface QuoteLineSource
{
    /**
     * @param  list<int>  $serviceIds  the request's selected fulfilment services
     * @return list<array{service_id: int|null, fee_rule_id: int|null, source: string, description: array<string, string>, amount_minor: int}>
     */
    public function linesFor(object $request, array $serviceIds, string $currency): array;
}
