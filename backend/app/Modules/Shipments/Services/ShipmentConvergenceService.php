<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Services;

use App\Support\Audit\AuditRecorder;
use App\Support\Identifiers\Reference;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The single point where every entry path becomes a shipment (docs/06). Runs INSIDE the caller's transaction (the
 * quote acceptance): shipment, service scope, proposed charges and the first history row commit together or not at all.
 * Idempotent: one shipment per accepted quote (unique quote_id / request_id), a second call returns the existing one.
 * Moves no money: charges are `proposed` copies of the quote lines; approval and wallet deduction belong to Phase 4.
 */
final class ShipmentConvergenceService
{
    public function __construct(private readonly AuditRecorder $audit)
    {
    }

    /** @return array{id: string, tracking_number: string, status: string} */
    public function createFromAcceptedQuote(object $quote, object $request): array
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Convergence must run inside the acceptance transaction.');
        }
        if ($quote->status !== 'accepted') {
            throw new LogicException('Only an accepted quote creates a shipment.');
        }

        $existing = DB::table('shipments')->where('quote_id', $quote->id)->first();
        if ($existing !== null) {
            return ['id' => (string) $existing->id, 'tracking_number' => (string) $existing->tracking_number, 'status' => (string) $existing->status];
        }

        $id = (string) Str::uuid();
        $tracking = Reference::make('PK', 'shipments', 'tracking_number');
        DB::table('shipments')->insert([
            'id' => $id, 'tracking_number' => $tracking, 'request_id' => $request->id, 'quote_id' => $quote->id,
            'customer_id' => $request->customer_id, 'organization_id' => $request->organization_id, 'country_code' => $request->country_code,
            'entry_path' => $request->entry_path, 'status' => 'accepted', 'currency_code' => $quote->currency_code, 'total_minor' => $quote->total_minor,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $scope = DB::table('shipment_request_services')->where('request_id', $request->id)->pluck('service_id')->all();
        if ($request->entry_path === 'new_importer') {
            // Path 1: every service the catalogue marks `derived` for the path is in scope; the customer chose none (D9-09).
            $scope = DB::table('service_entry_paths as p')->join('services as s', 's.id', '=', 'p.service_id')->where('p.entry_path', 'new_importer')->where('p.mode', 'derived')
                ->where('s.country_code', $request->country_code)->where('s.status', 'active')->where('s.kind', 'fulfilment_service')->orderBy('s.id')->pluck('s.id')->all();
        }
        foreach ($scope as $serviceId) {
            DB::table('shipment_services')->insert(['shipment_id' => $id, 'service_id' => $serviceId, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (DB::table('customer_quote_lines')->where('quote_id', $quote->id)->orderBy('position')->get() as $line) {
            DB::table('charges')->insert([
                'id' => (string) Str::uuid(), 'shipment_id' => $id, 'quote_line_id' => $line->id, 'service_id' => $line->service_id,
                'description' => $line->description, 'amount_minor' => $line->amount_minor, 'currency_code' => $quote->currency_code,
                'status' => 'proposed', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('shipment_status_history')->insert(['shipment_id' => $id, 'from_status' => null, 'to_status' => 'accepted', 'changed_by' => null, 'reason' => null, 'created_at' => now()]);
        app(ShipmentLifecycleService::class)->syncServiceStatuses($id, 'accepted');

        // Customs clearance in scope: its case exists from the start (staff assign the office later, docs/12).
        $scoped = DB::table('shipment_services as ss')->join('services as s', 's.id', '=', 'ss.service_id')->where('ss.shipment_id', $id)->where('s.key', 'customs_clearance')->exists();
        if ($scoped) {
            app(\App\Modules\Brokers\Services\ClearanceService::class)->createForShipment(
                (object) ['id' => $id, 'customer_id' => $request->customer_id],
                $request->organization_id === null ? null : (int) $request->organization_id,
            );
        }

        $this->audit->record('shipments.shipment.created', [
            'request_id' => (string) $request->id, 'quote_id' => (string) $quote->id, 'shipment_id' => $id,
            'total_minor' => (int) $quote->total_minor, 'currency_code' => (string) $quote->currency_code, 'entry_path' => (string) $request->entry_path,
        ]);

        return ['id' => $id, 'tracking_number' => $tracking, 'status' => 'accepted'];
    }
}
