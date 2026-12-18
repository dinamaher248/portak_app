<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Services\Intake;

use App\Modules\Services\Services\ServiceCatalogue;

abstract class AbstractIntake implements IntakeStrategy
{
    public function isAvailable(): bool
    {
        return in_array($this->path(), (array) config('portak_shipments.enabled_paths'), true) && $this->implemented();
    }

    /** Whether the path's own logic exists in code (a config flag alone can never open an unbuilt path). */
    abstract protected function implemented(): bool;

    public function rootServiceKey(): string
    {
        return ServiceCatalogue::REQUEST_TYPE_KEYS[$this->path()];
    }

    public function assertSelection(array $serviceKeys): void
    {
    }

    public function requiresServiceSelection(): bool
    {
        return true;
    }

    public function assertQuotable(object $request, object $quote): void
    {
    }
}
