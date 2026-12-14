<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 07 (D7-02..D7-12): inland transport. Sequential TARGETED offers to transport companies (no bidding), company
| acceptance, an admin-configurable deadline to assign a registered driver + vehicle of the SAME company, the driver's own
| accept/reject, execution and delivery confirmation. No prices, no counter-offers, no settlements (money = Phase 4).
|
| RLS: fleet, drivers, trips = the owning company (+ platform staff). A job and its offers are visible to the company that
| holds an offer on it (+ platform staff); customers are not parties to a job (they follow the shipment).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('plate_number', 20);
            $table->string('type', 30);
            $table->unsignedInteger('capacity_kg')->nullable();
            $table->string('status', 10)->default('active'); // active | inactive
            $table->timestamps();

            $table->unique(['organization_id', 'plate_number']);
            $table->unique(['id', 'organization_id']); // target of the same-company composite foreign keys
        });

        Schema::create('transport_drivers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete(); // one company at a time
            $table->string('licence_no', 40)->nullable();
            $table->date('licence_expiry')->nullable();
            $table->string('status', 10)->default('active');
            $table->timestamps();

            $table->unique(['id', 'organization_id']);
        });

        // Singleton, written by staff only. No row = the config default (30 minutes is a PROPOSAL, O32).
        Schema::create('transport_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->unsignedSmallInteger('driver_assignment_minutes');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('transport_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shipment_id')->unique()->constrained('shipments')->restrictOnDelete();
            $table->string('origin', 200)->nullable();
            $table->string('destination', 200)->nullable();
            $table->string('status', 28)->default('pending_offer');
            $table->timestampTz('driver_assignment_deadline_at')->nullable();
            $table->unsignedSmallInteger('reassignment_count')->default(0);
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('transport_job_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('job_id')->constrained('transport_jobs')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->unsignedSmallInteger('sequence_no');
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('offered_by');
            $table->timestampTz('offered_at')->useCurrent();
            $table->timestampTz('responded_at')->nullable();
            $table->string('decline_reason', 300)->nullable();
            $table->timestampTz('driver_assignment_deadline_at')->nullable();
            $table->timestamps();

            $table->unique(['job_id', 'sequence_no']);
            $table->index(['organization_id', 'status']);
        });
        DB::statement("CREATE UNIQUE INDEX transport_offers_one_pending ON transport_job_offers (job_id) WHERE status = 'pending'");
        DB::statement("CREATE UNIQUE INDEX transport_offers_one_accepted ON transport_job_offers (job_id) WHERE status = 'company_accepted'");

        Schema::create('trips', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('job_id')->constrained('transport_jobs')->restrictOnDelete();
            $table->foreignId('offer_id')->constrained('transport_job_offers')->restrictOnDelete();
            $table->unsignedBigInteger('vehicle_id');
            $table->unsignedBigInteger('driver_id');
            $table->string('status', 24)->default('pending_driver_response');
            $table->unsignedBigInteger('assigned_by');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestamps();

            // Vehicle and driver must belong to the SAME company as the trip.
            $table->foreign(['vehicle_id', 'organization_id'])->references(['id', 'organization_id'])->on('vehicles')->restrictOnDelete();
            $table->foreign(['driver_id', 'organization_id'])->references(['id', 'organization_id'])->on('transport_drivers')->restrictOnDelete();
            $table->index(['driver_id', 'status']);
        });
        DB::statement("CREATE UNIQUE INDEX trips_one_active_per_job ON trips (job_id) WHERE status IN ('pending_driver_response','driver_accepted','in_transit')");

        // Append-only record of the driver's answers.
        Schema::create('trip_driver_responses', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('trip_id')->constrained('trips')->restrictOnDelete();
            $table->unsignedBigInteger('driver_id');
            $table->string('response', 10); // accepted | rejected
            $table->string('reason', 300)->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('delivery_confirmations', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('trip_id')->unique()->constrained('trips')->restrictOnDelete();
            $table->foreignUuid('shipment_id')->unique()->constrained('shipments')->restrictOnDelete();
            $table->unsignedBigInteger('confirmed_by_driver_id');
            $table->string('recipient_name', 120);
            $table->string('note', 500)->nullable();
            $table->foreignUuid('proof_file_id')->nullable()->constrained('stored_files')->restrictOnDelete();
            $table->timestampTz('confirmed_at')->useCurrent();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE vehicles ADD CONSTRAINT veh_status_check CHECK (status IN ('active','inactive'))");
            DB::statement("ALTER TABLE transport_drivers ADD CONSTRAINT td_status_check CHECK (status IN ('active','inactive'))");
            DB::statement('ALTER TABLE transport_settings ADD CONSTRAINT ts_singleton CHECK (id = 1)');
            DB::statement('ALTER TABLE transport_settings ADD CONSTRAINT ts_minutes CHECK (driver_assignment_minutes BETWEEN 1 AND 10080)');
            DB::statement("ALTER TABLE transport_jobs ADD CONSTRAINT tj_status_check CHECK (status IN ('pending_offer','offered','awaiting_driver_assignment','awaiting_driver_response','driver_confirmed','in_transit','delivered','reassignment_required','cancelled'))");
            DB::statement("ALTER TABLE transport_job_offers ADD CONSTRAINT tjo_status_check CHECK (status IN ('pending','company_accepted','declined','expired','withdrawn','lapsed'))");
            DB::statement("ALTER TABLE trips ADD CONSTRAINT trips_status_check CHECK (status IN ('pending_driver_response','driver_accepted','driver_rejected','in_transit','delivered','cancelled'))");
            DB::statement("ALTER TABLE trip_driver_responses ADD CONSTRAINT tdr_check CHECK (response IN ('accepted','rejected'))");

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION transport_append_only() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION '% is append-only', TG_TABLE_NAME;
END;
$$ LANGUAGE plpgsql;
SQL);
            foreach (['trip_driver_responses', 'delivery_confirmations'] as $t) {
                DB::statement("DROP TRIGGER IF EXISTS {$t}_append_only ON {$t}");
                DB::statement("CREATE TRIGGER {$t}_append_only BEFORE UPDATE OR DELETE ON {$t} FOR EACH ROW EXECUTE FUNCTION transport_append_only()");
            }

            // An offer keeps its job and company; a finished offer never reopens.
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION transport_guard_offer() RETURNS trigger AS $$
BEGIN
    IF NEW.job_id IS DISTINCT FROM OLD.job_id OR NEW.organization_id IS DISTINCT FROM OLD.organization_id OR NEW.sequence_no IS DISTINCT FROM OLD.sequence_no THEN
        RAISE EXCEPTION 'job, company and sequence of an offer are immutable';
    END IF;
    IF NEW.status IS DISTINCT FROM OLD.status AND NOT (
        (OLD.status = 'pending' AND NEW.status IN ('company_accepted','declined','expired','withdrawn'))
        OR (OLD.status = 'company_accepted' AND NEW.status IN ('lapsed','withdrawn'))
    ) THEN
        RAISE EXCEPTION 'illegal offer status change % -> %', OLD.status, NEW.status;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS transport_offers_guard ON transport_job_offers');
            DB::statement('CREATE TRIGGER transport_offers_guard BEFORE UPDATE ON transport_job_offers FOR EACH ROW EXECUTE FUNCTION transport_guard_offer()');

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION transport_guard_trip() RETURNS trigger AS $$
BEGIN
    IF NEW.organization_id IS DISTINCT FROM OLD.organization_id OR NEW.job_id IS DISTINCT FROM OLD.job_id
       OR NEW.vehicle_id IS DISTINCT FROM OLD.vehicle_id OR NEW.driver_id IS DISTINCT FROM OLD.driver_id THEN
        RAISE EXCEPTION 'company, job, vehicle and driver of a trip are immutable (assign a new trip instead)';
    END IF;
    IF OLD.status IN ('driver_rejected','delivered','cancelled') AND NEW.status IS DISTINCT FROM OLD.status THEN
        RAISE EXCEPTION 'a % trip cannot change status', OLD.status;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS trips_guard ON trips');
            DB::statement('CREATE TRIGGER trips_guard BEFORE UPDATE ON trips FOR EACH ROW EXECUTE FUNCTION transport_guard_trip()');

            TenantRls::organizationOwned('vehicles');
            TenantRls::organizationOwned('transport_drivers');
            TenantRls::organizationOwned('trips');

            // Jobs and offers: the company that holds an offer on the job (and platform staff).
            $mine = 'EXISTS (SELECT 1 FROM transport_job_offers o WHERE o.job_id = %s AND o.organization_id = '.TenantRls::CURRENT_ORG.')';
            $platform = TenantRls::PLATFORM;
            TenantRls::custom('transport_job_offers', [
                'offers_party' => ['ALL', '('.TenantRls::orgExpr('organization_id').' OR '.$platform.')', '('.TenantRls::orgExpr('organization_id').' OR '.$platform.')'],
            ]);
            TenantRls::custom('transport_jobs', [
                'jobs_party' => ['ALL', '('.$platform.' OR '.sprintf($mine, 'transport_jobs.id').')', '('.$platform.' OR '.sprintf($mine, 'transport_jobs.id').')'],
            ]);

            $trip = 'EXISTS (SELECT 1 FROM trips t WHERE t.id = %s)';
            TenantRls::custom('trip_driver_responses', [
                'responses_select' => ['SELECT', sprintf($trip, 'trip_driver_responses.trip_id'), null],
                'responses_insert' => ['INSERT', null, sprintf($trip, 'trip_driver_responses.trip_id')],
            ]);
            TenantRls::custom('delivery_confirmations', [
                'confirmations_select' => ['SELECT', '('.$platform.' OR '.sprintf($trip, 'delivery_confirmations.trip_id').' OR EXISTS (SELECT 1 FROM shipments s WHERE s.id = delivery_confirmations.shipment_id))', null],
                'confirmations_insert' => ['INSERT', null, sprintf($trip, 'delivery_confirmations.trip_id')],
            ]);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (['delivery_confirmations', 'trip_driver_responses', 'trips', 'transport_jobs', 'transport_job_offers', 'transport_drivers', 'vehicles'] as $t) {
                TenantRls::disable($t);
            }
            foreach (['trip_driver_responses', 'delivery_confirmations'] as $t) {
                DB::statement("DROP TRIGGER IF EXISTS {$t}_append_only ON {$t}");
            }
            DB::statement('DROP TRIGGER IF EXISTS trips_guard ON trips');
            DB::statement('DROP TRIGGER IF EXISTS transport_offers_guard ON transport_job_offers');
            DB::statement('DROP FUNCTION IF EXISTS transport_guard_trip()');
            DB::statement('DROP FUNCTION IF EXISTS transport_guard_offer()');
            DB::statement('DROP FUNCTION IF EXISTS transport_append_only()');
        }

        Schema::dropIfExists('delivery_confirmations');
        Schema::dropIfExists('trip_driver_responses');
        DB::statement('DROP INDEX IF EXISTS trips_one_active_per_job');
        Schema::dropIfExists('trips');
        DB::statement('DROP INDEX IF EXISTS transport_offers_one_pending');
        DB::statement('DROP INDEX IF EXISTS transport_offers_one_accepted');
        Schema::dropIfExists('transport_job_offers');
        Schema::dropIfExists('transport_jobs');
        Schema::dropIfExists('transport_settings');
        Schema::dropIfExists('transport_drivers');
        Schema::dropIfExists('vehicles');
    }
};
