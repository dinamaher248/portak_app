<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Services\Intake;

use App\Modules\Quotes\Services\SourcingLineSource;
use App\Support\Api\ApiDomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Path `new_importer` (Step 09, docs/14). The customer sends product specifications only; every fulfilment service is DERIVED
 * (Portak decides), so no service selection is required. The quote can be issued only after staff adopted a China Partner
 * quotation and the draft still carries the sourcing line at the adopted amount.
 */
final class NewImporterIntake extends AbstractIntake
{
    public function path(): string
    {
        return 'new_importer';
    }

    protected function implemented(): bool
    {
        return true;
    }

    public function requiresServiceSelection(): bool
    {
        return false;
    }

    public function assertQuotable(object $request, object $quote): void
    {
        $adoption = SourcingLineSource::adoptionOf((string) $request->id);
        if ($adoption === null) {
            throw new ApiDomainException('sourcing_quote_missing', 409, __('api.sourcing.sourcing_quote_missing'));
        }
        $validUntil = DB::table('sourcing_quotations')->where('id', $adoption->quotation_id)->value('valid_until');
        if ($validUntil === null || Carbon::parse((string) $validUntil)->endOfDay()->isPast()) {
            throw new ApiDomainException('sourcing_quote_expired', 409, __('api.sourcing.sourcing_quote_expired'));
        }
        $line = DB::table('customer_quote_lines')->where('quote_id', $quote->id)->where('source', 'sourcing')->first();
        if ($line === null || (int) $line->amount_minor !== (int) $adoption->customer_amount_minor) {
            throw new ApiDomainException('sourcing_line_missing', 409, __('api.sourcing.sourcing_line_missing'));
        }
    }
}
