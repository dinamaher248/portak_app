<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 06 (D6-01..D6-05): shipment requests. A request is the customer's intent on ONE import path: the path, the
| selected fulfilment services and the form submissions that describe them. It owns no price: prices live in quotes.
|
| Ownership mirrors form submissions: the requesting user (customer_id) and, when acting for one, the organisation.
| Child tables inherit visibility through their parent (the EXISTS sub-select is filtered by the parent's policy).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->char('country_code', 2);
            $table->string('entry_path', 30);
            $table->string('status', 20)->default('draft');
            $table->string('staff_message', 500)->nullable();   // the question staff asked (awaiting_customer)
            $table->string('closing_reason', 200)->nullable();  // cancelled / rejected
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'status', 'created_at']);
            $table->index(['status', 'submitted_at']);
            $table->foreign('country_code')->references('code')->on('countries')->restrictOnDelete();
        });

        Schema::create('shipment_request_services', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('request_id')->constrained('shipment_requests')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['request_id', 'service_id']);
        });

        // Which form submission answers which part of the request. role = root (the request type's own form) | service.
        Schema::create('shipment_request_forms', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('request_id')->constrained('shipment_requests')->cascadeOnDelete();
            $table->string('role', 10);
            $table->foreignId('service_id')->constrained('services')->restrictOnDelete();
            $table->foreignUuid('submission_id')->constrained('form_submissions')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['request_id', 'service_id']);
            $table->unique('submission_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE shipment_requests ADD CONSTRAINT sr_status_check CHECK (status IN ('draft','submitted','in_review','awaiting_customer','quoted','accepted','rejected','expired','cancelled'))");
            DB::statement("ALTER TABLE shipment_requests ADD CONSTRAINT sr_path_check CHECK (entry_path IN ('new_importer','already_shipped','already_purchased'))");
            DB::statement("ALTER TABLE shipment_request_forms ADD CONSTRAINT srf_role_check CHECK (role IN ('root','service'))");

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION shipments_guard_request() RETURNS trigger AS $$
BEGIN
    IF NEW.customer_id IS DISTINCT FROM OLD.customer_id OR NEW.entry_path IS DISTINCT FROM OLD.entry_path
       OR NEW.country_code IS DISTINCT FROM OLD.country_code OR NEW.reference IS DISTINCT FROM OLD.reference THEN
        RAISE EXCEPTION 'owner, path, country and reference of a shipment request are immutable';
    END IF;
    IF OLD.status IN ('accepted','rejected','expired','cancelled') AND NEW.status IS DISTINCT FROM OLD.status THEN
        RAISE EXCEPTION 'a closed shipment request cannot change status';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS shipment_requests_guard ON shipment_requests');
            DB::statement('CREATE TRIGGER shipment_requests_guard BEFORE UPDATE ON shipment_requests FOR EACH ROW EXECUTE FUNCTION shipments_guard_request()');

            TenantRls::organizationOrUserOwned('shipment_requests', 'organization_id', 'customer_id');

            $visible = 'EXISTS (SELECT 1 FROM shipment_requests r WHERE r.id = %s)';
            foreach (['shipment_request_services', 'shipment_request_forms'] as $child) {
                TenantRls::custom($child, [
                    $child.'_all' => ['ALL', sprintf($visible, $child.'.request_id'), sprintf($visible, $child.'.request_id')],
                ]);
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (['shipment_request_forms', 'shipment_request_services', 'shipment_requests'] as $t) {
                TenantRls::disable($t);
            }
            DB::statement('DROP TRIGGER IF EXISTS shipment_requests_guard ON shipment_requests');
            DB::statement('DROP FUNCTION IF EXISTS shipments_guard_request()');
        }

        Schema::dropIfExists('shipment_request_forms');
        Schema::dropIfExists('shipment_request_services');
        Schema::dropIfExists('shipment_requests');
    }
};
