<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 07 (D7-13..D7-20): customs clearance. Customs offices (organisations of type customs_office) clear shipments under
| an ACTIVE, unexpired licence. A clearance case is created with the shipment when `customs_clearance` is in scope; staff
| assign it to an eligible office; the customer uploads the papers; the office reviews them, records the duties and clears.
| Duties are RECORDED here and create no charge: charge creation and approval belong to Phase 4 (O21).
|
| RLS: a case is visible to platform staff, to the assigned office and to the customer (user or acting organisation);
| documents and assessments follow the case.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customs_licences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('holder_user_id')->constrained('users')->restrictOnDelete();
            $table->string('licence_no', 60);
            $table->string('issuing_authority', 120);
            $table->char('country_code', 2);
            $table->date('valid_from');
            $table->date('valid_to');
            $table->string('status', 12)->default('pending'); // pending | active | suspended | expired
            $table->string('source', 10)->default('own');     // own | rented | internal
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->unique(['country_code', 'licence_no']);
            $table->index(['organization_id', 'status']);
            $table->foreign('country_code')->references('code')->on('countries')->restrictOnDelete();
        });

        Schema::create('clearance_cases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shipment_id')->unique()->constrained('shipments')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('customer_organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->restrictOnDelete(); // the customs office
            $table->string('status', 20)->default('awaiting_assignment');
            $table->string('hold_reason', 300)->nullable();
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestampTz('assigned_at')->nullable();
            $table->timestampTz('cleared_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['customer_id', 'status']);
        });

        Schema::create('clearance_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('case_id')->constrained('clearance_cases')->cascadeOnDelete();
            $table->string('kind', 40);
            $table->foreignUuid('file_id')->unique()->constrained('stored_files')->restrictOnDelete();
            $table->string('status', 12)->default('pending'); // pending | accepted | rejected | superseded
            $table->unsignedBigInteger('uploaded_by');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('reject_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['case_id', 'kind', 'status']);
        });

        // Append-only: a re-assessment adds a row, the latest one counts.
        Schema::create('clearance_duty_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('case_id')->constrained('clearance_cases')->restrictOnDelete();
            $table->char('currency_code', 3);
            $table->unsignedBigInteger('total_minor');
            $table->json('breakdown');
            $table->unsignedBigInteger('assessed_by');
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE customs_licences ADD CONSTRAINT cl_status_check CHECK (status IN ('pending','active','suspended','expired'))");
            DB::statement("ALTER TABLE customs_licences ADD CONSTRAINT cl_source_check CHECK (source IN ('own','rented','internal'))");
            DB::statement('ALTER TABLE customs_licences ADD CONSTRAINT cl_period_check CHECK (valid_to >= valid_from)');
            DB::statement("ALTER TABLE clearance_cases ADD CONSTRAINT cc_status_check CHECK (status IN ('awaiting_assignment','awaiting_documents','in_review','awaiting_customer','docs_accepted','duties_assessed','cleared','cancelled'))");
            DB::statement("ALTER TABLE clearance_documents ADD CONSTRAINT cd_status_check CHECK (status IN ('pending','accepted','rejected','superseded'))");
            DB::statement('ALTER TABLE clearance_duty_assessments ADD CONSTRAINT cda_total_check CHECK (total_minor <= 1000000000000)');

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION clearance_guard_case() RETURNS trigger AS $$
BEGIN
    IF NEW.shipment_id IS DISTINCT FROM OLD.shipment_id OR NEW.customer_id IS DISTINCT FROM OLD.customer_id THEN
        RAISE EXCEPTION 'shipment and customer of a clearance case are immutable';
    END IF;
    IF OLD.status IN ('cleared','cancelled') AND NEW.status IS DISTINCT FROM OLD.status THEN
        RAISE EXCEPTION 'a % clearance case cannot change status', OLD.status;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS clearance_cases_guard ON clearance_cases');
            DB::statement('CREATE TRIGGER clearance_cases_guard BEFORE UPDATE ON clearance_cases FOR EACH ROW EXECUTE FUNCTION clearance_guard_case()');

            // A reviewed document keeps its file, kind and case; only its review state moves forward.
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION clearance_guard_document() RETURNS trigger AS $$
BEGIN
    IF NEW.case_id IS DISTINCT FROM OLD.case_id OR NEW.kind IS DISTINCT FROM OLD.kind OR NEW.file_id IS DISTINCT FROM OLD.file_id THEN
        RAISE EXCEPTION 'case, kind and file of a clearance document are immutable';
    END IF;
    IF OLD.status IN ('rejected','superseded') AND NEW.status IS DISTINCT FROM OLD.status THEN
        RAISE EXCEPTION 'a % document cannot change status', OLD.status;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS clearance_documents_guard ON clearance_documents');
            DB::statement('CREATE TRIGGER clearance_documents_guard BEFORE UPDATE ON clearance_documents FOR EACH ROW EXECUTE FUNCTION clearance_guard_document()');

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION clearance_assessments_append_only() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'duty assessments are append-only';
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS clearance_assessments_append_only ON clearance_duty_assessments');
            DB::statement('CREATE TRIGGER clearance_assessments_append_only BEFORE UPDATE OR DELETE ON clearance_duty_assessments FOR EACH ROW EXECUTE FUNCTION clearance_assessments_append_only()');

            TenantRls::organizationOwned('customs_licences');

            $party = '('.TenantRls::PLATFORM.' OR '.TenantRls::orgExpr('organization_id').' OR '.TenantRls::orgExpr('customer_organization_id').' OR '.TenantRls::userExpr('customer_id').')';
            TenantRls::custom('clearance_cases', ['clearance_party' => ['ALL', $party, $party]]);

            $visible = 'EXISTS (SELECT 1 FROM clearance_cases c WHERE c.id = %s)';
            TenantRls::custom('clearance_documents', ['documents_all' => ['ALL', sprintf($visible, 'clearance_documents.case_id'), sprintf($visible, 'clearance_documents.case_id')]]);
            TenantRls::custom('clearance_duty_assessments', [
                'assessments_select' => ['SELECT', sprintf($visible, 'clearance_duty_assessments.case_id'), null],
                'assessments_insert' => ['INSERT', null, sprintf($visible, 'clearance_duty_assessments.case_id')],
            ]);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (['clearance_duty_assessments', 'clearance_documents', 'clearance_cases', 'customs_licences'] as $t) {
                TenantRls::disable($t);
            }
            DB::statement('DROP TRIGGER IF EXISTS clearance_assessments_append_only ON clearance_duty_assessments');
            DB::statement('DROP TRIGGER IF EXISTS clearance_documents_guard ON clearance_documents');
            DB::statement('DROP TRIGGER IF EXISTS clearance_cases_guard ON clearance_cases');
            DB::statement('DROP FUNCTION IF EXISTS clearance_assessments_append_only()');
            DB::statement('DROP FUNCTION IF EXISTS clearance_guard_document()');
            DB::statement('DROP FUNCTION IF EXISTS clearance_guard_case()');
        }

        Schema::dropIfExists('clearance_duty_assessments');
        Schema::dropIfExists('clearance_documents');
        Schema::dropIfExists('clearance_cases');
        Schema::dropIfExists('customs_licences');
    }
};
