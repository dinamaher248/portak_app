<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Services\Intake;

use App\Support\Api\ApiDomainException;
use Illuminate\Support\Facades\DB;

/**
 * Path `already_shipped` (Step 09, docs/14). The customer uploads the Bill of Lading and chooses services; the quote can be
 * issued only when the CURRENT (highest-version) Bill of Lading was verified by operations.
 */
final class AlreadyShippedIntake extends AbstractIntake
{
    public function path(): string
    {
        return 'already_shipped';
    }

    protected function implemented(): bool
    {
        return true;
    }

    public function assertQuotable(object $request, object $quote): void
    {
        $current = DB::table('bills_of_lading')->where('request_id', $request->id)->orderByDesc('version')->value('status');
        if ($current !== 'verified') {
            throw new ApiDomainException('bl_not_verified', 409, __('api.bl.bl_not_verified'));
        }
    }
}
