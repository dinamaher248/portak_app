<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 06 (D6-15..D6-22): shipments. A shipment exists ONLY as the result of an accepted quote (unique quote_id and
| unique request_id: convergence is idempotent). Its status is changed by ShipmentLifecycleService alone; every change
| appends a history row. Charges are created as `proposed` copies of the accepted quote lines: Step 06 moves no money
| (no wallet, no approval, no payment: Phase 4).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('tracking_number', 20)->unique();
            $table->foreignUuid('request_id')->unique()->constrained('shipment_requests')->restrictOnDelete();
            $table->foreignUuid('quote_id')->unique()->constrained('customer_quotes')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->char('country_code', 2);
            $table->string('entry_path', 30);
            $table->string('status', 24)->default('accepted');
            $table->char('currency_code', 3);
            $table->unsignedBigInteger('total_minor');
            $table->string('closing_reason', 200)->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'status', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->foreign('country_code')->references('code')->on('countries')->restrictOnDelete();
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
        });

        Schema::create('shipment_services', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->restrictOnDelete();
            $table->string('status', 10)->default('pending'); // pending | active | done | cancelled
            $table->timestamps();

            $table->unique(['shipment_id', 'service_id']);
        });

        Schema::create('shipment_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->unsignedBigInteger('changed_by')->nullable(); // null = the system (convergence)
            $table->string('reason', 200)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['shipment_id', 'id']);
        });

        Schema::create('charges', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->foreignId('quote_line_id')->unique()->constrained('customer_quote_lines')->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->json('description');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency_code', 3);
            $table->string('status', 10)->default('proposed');
            $table->timestamps();

            $table->index('shipment_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE shipments ADD CONSTRAINT sh_status_check CHECK (status IN ('accepted','procurement','international_transit','arrived','in_clearance','customs_hold','customs_released','in_warehouse','transport_assigned','inland_in_transit','delivered','closed','cancelled'))");
            DB::statement("ALTER TABLE shipments ADD CONSTRAINT sh_path_check CHECK (entry_path IN ('new_importer','already_shipped','already_purchased'))");
            DB::statement("ALTER TABLE shipment_services ADD CONSTRAINT ss_status_check CHECK (status IN ('pending','active','done','cancelled'))");
            DB::statement("ALTER TABLE charges ADD CONSTRAINT ch_status_check CHECK (status IN ('proposed','approved','paid','void'))");

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION shipments_guard_shipment() RETURNS trigger AS $$
BEGIN
    IF NEW.request_id IS DISTINCT FROM OLD.request_id OR NEW.quote_id IS DISTINCT FROM OLD.quote_id
       OR NEW.customer_id IS DISTINCT FROM OLD.customer_id OR NEW.tracking_number IS DISTINCT FROM OLD.tracking_number
       OR NEW.total_minor IS DISTINCT FROM OLD.total_minor OR NEW.currency_code IS DISTINCT FROM OLD.currency_code THEN
        RAISE EXCEPTION 'request, quote, owner, tracking number and total of a shipment are immutable';
    END IF;
    IF OLD.status IN ('closed','cancelled') AND NEW.status IS DISTINCT FROM OLD.status THEN
        RAISE EXCEPTION 'a % shipment cannot change status', OLD.status;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS shipments_guard ON shipments');
            DB::statement('CREATE TRIGGER shipments_guard BEFORE UPDATE ON shipments FOR EACH ROW EXECUTE FUNCTION shipments_guard_shipment()');

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION shipments_history_append_only() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'shipment status history is append-only';
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS shipment_status_history_append_only ON shipment_status_history');
            DB::statement('CREATE TRIGGER shipment_status_history_append_only BEFORE UPDATE OR DELETE ON shipment_status_history FOR EACH ROW EXECUTE FUNCTION shipments_history_append_only()');

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION shipments_guard_charge() RETURNS trigger AS $$
BEGIN
    IF NEW.amount_minor IS DISTINCT FROM OLD.amount_minor OR NEW.currency_code IS DISTINCT FROM OLD.currency_code
       OR NEW.quote_line_id IS DISTINCT FROM OLD.quote_line_id OR NEW.shipment_id IS DISTINCT FROM OLD.shipment_id THEN
        RAISE EXCEPTION 'amount, currency, shipment and quote line of a charge are immutable';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS charges_guard ON charges');
            DB::statement('CREATE TRIGGER charges_guard BEFORE UPDATE ON charges FOR EACH ROW EXECUTE FUNCTION shipments_guard_charge()');

            TenantRls::organizationOrUserOwned('shipments', 'organization_id', 'customer_id');

            $visible = 'EXISTS (SELECT 1 FROM shipments s WHERE s.id = %s)';
            TenantRls::custom('shipment_services', [
                'shipment_services_all' => ['ALL', sprintf($visible, 'shipment_services.shipment_id'), sprintf($visible, 'shipment_services.shipment_id')],
            ]);
            TenantRls::custom('shipment_status_history', [
                'history_select' => ['SELECT', sprintf($visible, 'shipment_status_history.shipment_id'), null],
                'history_insert' => ['INSERT', null, sprintf($visible, 'shipment_status_history.shipment_id')],
            ]);
            TenantRls::custom('charges', [
                'charges_all' => ['ALL', sprintf($visible, 'charges.shipment_id'), sprintf($visible, 'charges.shipment_id')],
            ]);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (['charges', 'shipment_status_history', 'shipment_services', 'shipments'] as $t) {
                TenantRls::disable($t);
            }
            DB::statement('DROP TRIGGER IF EXISTS charges_guard ON charges');
            DB::statement('DROP FUNCTION IF EXISTS shipments_guard_charge()');
            DB::statement('DROP TRIGGER IF EXISTS shipment_status_history_append_only ON shipment_status_history');
            DB::statement('DROP FUNCTION IF EXISTS shipments_history_append_only()');
            DB::statement('DROP TRIGGER IF EXISTS shipments_guard ON shipments');
            DB::statement('DROP FUNCTION IF EXISTS shipments_guard_shipment()');
        }

        Schema::dropIfExists('charges');
        Schema::dropIfExists('shipment_status_history');
        Schema::dropIfExists('shipment_services');
        Schema::dropIfExists('shipments');
    }
};
