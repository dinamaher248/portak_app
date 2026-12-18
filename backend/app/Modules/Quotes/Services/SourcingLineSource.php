<?php

declare(strict_types=1);

namespace App\Modules\Quotes\Services;

use App\Modules\Quotes\Contracts\QuoteLineSource;
use Illuminate\Support\Facades\DB;

/**
 * Path 1: the goods line of the customer quote is the price Portak set when it ADOPTED a China Partner quotation (D9-08).
 * The line never mentions the partner, and the partner's own price is never copied: only Portak's customer amount is.
 */
final class SourcingLineSource implements QuoteLineSource
{
    public function linesFor(object $request, array $serviceIds, string $currency): array
    {
        if ($request->entry_path !== 'new_importer') {
            return [];
        }
        $adoption = self::adoptionOf((string) $request->id);
        if ($adoption === null || $adoption->currency_code !== $currency) {
            return [];
        }

        return [[
            'service_id' => null, 'fee_rule_id' => null, 'source' => 'sourcing',
            'description' => ['en' => 'Goods including delivery to Sudan', 'ar' => 'البضاعة شاملة التوصيل إلى السودان'],
            'amount_minor' => (int) $adoption->customer_amount_minor,
        ]];
    }

    public static function adoptionOf(string $requestId): ?object
    {
        return DB::table('sourcing_adoptions as a')->join('sourcing_requests as s', 's.id', '=', 'a.sourcing_request_id')
            ->where('s.request_id', $requestId)->whereNull('a.superseded_at')->select('a.*')->first();
    }
}
