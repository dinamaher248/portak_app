<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Services\Intake;

/** Path `already_purchased`. Functional in Step 06. */
final class AlreadyPurchasedIntake extends AbstractIntake
{
    public function path(): string
    {
        return 'already_purchased';
    }

    protected function implemented(): bool
    {
        return true;
    }
}
