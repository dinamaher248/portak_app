<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Events;

/** Dispatched (synchronously, inside the transaction) after every shipment stage change. */
final class ShipmentStageChanged
{
    public function __construct(public readonly string $shipmentId, public readonly ?string $from, public readonly string $to)
    {
    }
}
