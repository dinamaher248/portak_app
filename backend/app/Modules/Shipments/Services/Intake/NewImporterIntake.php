<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Services\Intake;

/** Path `new_importer`. Contract only: needs a later phase (Path 1: China Partner, Phase 5; Path 2: B/L and tracking), so it is never available. */
final class NewImporterIntake extends AbstractIntake
{
    public function path(): string
    {
        return 'new_importer';
    }

    protected function implemented(): bool
    {
        return false;
    }
}
