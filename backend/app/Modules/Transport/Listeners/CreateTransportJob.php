<?php

declare(strict_types=1);

namespace App\Modules\Transport\Listeners;

use App\Modules\Shipments\Events\ShipmentStageChanged;
use App\Modules\Transport\Services\TransportJobService;
use Illuminate\Support\Facades\DB;

/** A shipment with inland transport in scope gets its job when it reaches the warehouse (docs/12). */
final class CreateTransportJob
{
    public function __construct(private readonly TransportJobService $jobs)
    {
    }

    public function handle(ShipmentStageChanged $e): void
    {
        if ($e->to !== 'in_warehouse') {
            return;
        }
        $has = DB::table('shipment_services as ss')->join('services as s', 's.id', '=', 'ss.service_id')->where('ss.shipment_id', $e->shipmentId)->where('s.key', 'inland_transport')->exists();
        if ($has) {
            $this->jobs->createForShipment($e->shipmentId);
        }
    }
}
