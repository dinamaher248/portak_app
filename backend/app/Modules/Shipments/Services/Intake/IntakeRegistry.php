<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Services\Intake;

use App\Support\Api\ApiDomainException;

final class IntakeRegistry
{
    /** @var array<string, IntakeStrategy> */
    private array $byPath = [];

    /** @param iterable<IntakeStrategy> $strategies */
    public function __construct(iterable $strategies)
    {
        foreach ($strategies as $s) {
            $this->byPath[$s->path()] = $s;
        }
    }

    /** The strategy of an OPEN path; any other path is `entry_path_not_available` (409). */
    public function open(string $path): IntakeStrategy
    {
        $s = $this->byPath[$path] ?? null;
        if ($s === null || ! $s->isAvailable()) {
            throw new ApiDomainException('entry_path_not_available', 409, __('api.shipments.entry_path_not_available'));
        }

        return $s;
    }

    public function for(string $path): IntakeStrategy
    {
        return $this->byPath[$path] ?? throw new ApiDomainException('entry_path_not_available', 409, __('api.shipments.entry_path_not_available'));
    }
}
