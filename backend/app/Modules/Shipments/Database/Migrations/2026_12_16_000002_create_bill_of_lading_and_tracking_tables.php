<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 09 (D9-13..D9-20): Path 2. A Bill of Lading is a VERSIONED record of one shipment request: every customer
| (re)submission creates a new version; rejected and superseded versions stay as history. Operations verify or reject it.
| A verified (or rejected, or superseded) row is frozen by a trigger, and the (carrier, B/L number) pair is unique among live
| versions (O23). It hangs off the REQUEST, not the shipment: the shipment is found through shipments.request_id, so the
| customer-context acceptance never has to write here. Tracking events are append-only and written by staff (manual source).
|
| RLS: B/L: the customer (user or acting organisation) reads and inserts, and may only mark its OWN older version
| `superseded`; platform staff do everything; the customs office assigned to the shipment's clearance case reads. Containers
| follow the B/L. Tracking: customer, platform and the assigned customs office read; only platform writes. NOT China
| Partners, NOT transport companies.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bills_of_lading', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('request_id')->constrained('shipment_requests')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->uuid('submission_id');
            $table->foreignUuid('file_id')->constrained('stored_files')->restrictOnDelete();
            $table->string('bl_number', 60);
            $table->string('carrier', 100)->default('');            // '' until operations fill it in (required to verify)
            $table->string('vessel', 100)->nullable();
            $table->string('voyage', 60)->nullable();
            $table->string('port_of_loading', 100)->nullable();
            $table->string('port_of_discharge', 100)->nullable();
            $table->date('etd')->nullable();
            $table->date('eta')->nullable();
            $table->string('consignee', 150)->nullable();
            $table->string('goods_description', 1000)->nullable();
            $table->string('status', 12)->default('uploaded');      // uploaded | under_review | verified | rejected | superseded
            $table->string('rejection_reason', 300)->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['request_id', 'version']);
            $table->index(['status', 'created_at']);
            $table->index('file_id');
        });

        Schema::create('bl_containers', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('bill_of_lading_id')->constrained('bills_of_lading')->cascadeOnDelete();
            $table->string('container_number', 20);
            $table->string('container_type', 20)->nullable();
            $table->string('seal_number', 30)->nullable();
            $table->timestamps();

            $table->unique(['bill_of_lading_id', 'container_number']);
        });

        Schema::create('shipment_tracking_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('shipment_id')->constrained('shipments')->restrictOnDelete();
            $table->string('type', 20);
            $table->string('location', 150)->nullable();
            $table->timestampTz('occurred_at');
            $table->date('eta')->nullable();                        // the NEW eta of an eta_changed event
            $table->string('note', 300)->nullable();
            $table->string('source', 10)->default('manual');        // manual now; carrier feeds later (O80)
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['shipment_id', 'occurred_at']);
        });

        // Unique among LIVE versions (rejected and superseded ones do not block a correction).
        DB::statement("CREATE UNIQUE INDEX bl_live_unique ON bills_of_lading (carrier, bl_number) WHERE status IN ('uploaded','under_review','verified')");

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE bills_of_lading ADD CONSTRAINT bl_status_check CHECK (status IN ('uploaded','under_review','verified','rejected','superseded'))");
            DB::statement("ALTER TABLE shipment_tracking_events ADD CONSTRAINT ste_type_check CHECK (type IN ('departed','in_transit','transshipment','delay','eta_changed','arrived','other'))");
            DB::statement("ALTER TABLE shipment_tracking_events ADD CONSTRAINT ste_source_check CHECK (source IN ('manual','carrier'))");

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION bl_guard() RETURNS trigger AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'bills of lading are never deleted';
    END IF;
    IF TG_OP = 'INSERT' THEN
        IF (SELECT entry_path FROM shipment_requests WHERE id = NEW.request_id) IS DISTINCT FROM 'already_shipped' THEN
            RAISE EXCEPTION 'a bill of lading belongs to the already_shipped path only';
        END IF;
        RETURN NEW;
    END IF;
    IF NEW.request_id IS DISTINCT FROM OLD.request_id OR NEW.version IS DISTINCT FROM OLD.version OR NEW.customer_id IS DISTINCT FROM OLD.customer_id
       OR NEW.submission_id IS DISTINCT FROM OLD.submission_id OR NEW.file_id IS DISTINCT FROM OLD.file_id OR NEW.bl_number IS DISTINCT FROM OLD.bl_number THEN
        RAISE EXCEPTION 'request, version, owner, submission, file and number of a bill of lading are immutable';
    END IF;
    IF OLD.status IN ('verified','rejected','superseded') THEN
        RAISE EXCEPTION 'a % bill of lading is frozen', OLD.status;
    END IF;
    IF NEW.status = 'verified' AND NEW.carrier = '' THEN
        RAISE EXCEPTION 'the carrier is required to verify a bill of lading';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS bl_guard_trg ON bills_of_lading');
            DB::statement('CREATE TRIGGER bl_guard_trg BEFORE INSERT OR UPDATE OR DELETE ON bills_of_lading FOR EACH ROW EXECUTE FUNCTION bl_guard()');

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION bl_containers_guard() RETURNS trigger AS $$
DECLARE st text;
BEGIN
    SELECT status INTO st FROM bills_of_lading WHERE id = COALESCE(NEW.bill_of_lading_id, OLD.bill_of_lading_id);
    IF st IN ('verified','rejected','superseded') THEN
        RAISE EXCEPTION 'containers of a % bill of lading are frozen', st;
    END IF;
    RETURN COALESCE(NEW, OLD);
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS bl_containers_guard_trg ON bl_containers');
            DB::statement('CREATE TRIGGER bl_containers_guard_trg BEFORE INSERT OR UPDATE OR DELETE ON bl_containers FOR EACH ROW EXECUTE FUNCTION bl_containers_guard()');

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION tracking_append_only() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'tracking events are append-only';
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS tracking_append_only_trg ON shipment_tracking_events');
            DB::statement('CREATE TRIGGER tracking_append_only_trg BEFORE UPDATE OR DELETE ON shipment_tracking_events FOR EACH ROW EXECUTE FUNCTION tracking_append_only()');

            $ownerExpr = '('.TenantRls::orgExpr('organization_id').' OR '.TenantRls::userExpr('customer_id').')';
            $broker = 'EXISTS (SELECT 1 FROM shipments s JOIN clearance_cases c ON c.shipment_id = s.id WHERE s.request_id = bills_of_lading.request_id AND c.organization_id = '.TenantRls::CURRENT_ORG.')';
            TenantRls::custom('bills_of_lading', [
                'platform_all' => ['ALL', TenantRls::PLATFORM, TenantRls::PLATFORM],
                'owner_read' => ['SELECT', $ownerExpr, null],
                'owner_insert' => ['INSERT', null, $ownerExpr." AND status = 'uploaded'"],
                'owner_supersede' => ['UPDATE', $ownerExpr." AND status IN ('uploaded','under_review')", $ownerExpr." AND status = 'superseded'"],
                'office_read' => ['SELECT', $broker, null],
            ]);
            $parent = 'EXISTS (SELECT 1 FROM bills_of_lading b WHERE b.id = bl_containers.bill_of_lading_id)'; // b is filtered by ITS policies
            TenantRls::custom('bl_containers', [
                'platform_all' => ['ALL', TenantRls::PLATFORM, TenantRls::PLATFORM],
                'follow_bl_read' => ['SELECT', $parent, null],
                'owner_insert' => ['INSERT', null, $parent],
            ]);

            $shipmentOwner = 'EXISTS (SELECT 1 FROM shipments s WHERE s.id = shipment_tracking_events.shipment_id AND (s.customer_id = '.TenantRls::CURRENT_USER.' OR s.organization_id = '.TenantRls::CURRENT_ORG.'))';
            $office = 'EXISTS (SELECT 1 FROM clearance_cases c WHERE c.shipment_id = shipment_tracking_events.shipment_id AND c.organization_id = '.TenantRls::CURRENT_ORG.')';
            TenantRls::custom('shipment_tracking_events', [
                'platform_all' => ['ALL', TenantRls::PLATFORM, TenantRls::PLATFORM],
                'owner_read' => ['SELECT', $shipmentOwner, null],
                'office_read' => ['SELECT', $office, null],
            ]);
        }
    }

    public function down(): void
    {
        $tables = ['shipment_tracking_events', 'bl_containers', 'bills_of_lading'];
        foreach ($tables as $table) {
            TenantRls::disable($table);
        }
        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
        if (DB::getDriverName() === 'pgsql') {
            foreach (['bl_guard', 'bl_containers_guard', 'tracking_append_only'] as $fn) {
                DB::statement("DROP FUNCTION IF EXISTS {$fn}() CASCADE");
            }
        }
    }
};
