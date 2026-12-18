<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 09 (D9-01..D9-12): Path 1 sourcing. A `new_importer` request is assigned by Portak staff to ONE China Partner at a time
| (a partial unique index). The partner works from a SNAPSHOT of the specification (no customer identity, D9-04), asks and
| answers questions through Portak, and submits VERSIONED quotations (sealed once complete). Portak ADOPTS one quotation by
| writing the customer price itself in a separate table that the partner can never read (D9-08): the partner never sees the
| customer's price or Portak's margin, and the customer never sees the partner's price.
|
| RLS: platform staff see everything; a partner organisation sees only its own assignments and what hangs off them. The
| customer has NO policy on any of these tables. Append-only / immutability is also enforced by triggers (PostgreSQL).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sourcing_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique();
            $table->foreignUuid('request_id')->unique()->constrained('shipment_requests')->restrictOnDelete();
            $table->json('spec');                                   // snapshot: product_name, product_description, quantity, delivery_city
            $table->unsignedInteger('spec_revision')->default(1);
            $table->uuid('adopted_quotation_id')->nullable();       // a FLAG the partner may read (its quote was chosen); never the customer price
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
        });

        Schema::create('sourcing_spec_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('sourcing_request_id')->constrained('sourcing_requests')->cascadeOnDelete();
            $table->unsignedInteger('spec_revision');
            $table->foreignUuid('file_id')->constrained('stored_files')->restrictOnDelete();
            $table->string('original_name', 255);
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['sourcing_request_id', 'spec_revision', 'file_id']);
            $table->index('file_id');
        });

        Schema::create('sourcing_assignments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('sourcing_request_id')->constrained('sourcing_requests')->cascadeOnDelete();
            $table->foreignId('partner_organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('status', 12)->default('offered');       // offered | accepted | quoted | declined | withdrawn | closed
            $table->unsignedBigInteger('assigned_by');
            $table->string('reason', 300)->nullable();               // decline / withdrawal reason
            $table->timestampTz('responded_at')->nullable();
            $table->timestamps();

            $table->index(['partner_organization_id', 'status']);
        });

        Schema::create('sourcing_clarifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('sourcing_request_id')->constrained('sourcing_requests')->cascadeOnDelete();
            $table->foreignUuid('assignment_id')->constrained('sourcing_assignments')->restrictOnDelete();
            $table->string('direction', 20);                         // portak_to_partner | partner_to_portak
            $table->unsignedBigInteger('author_user_id');
            $table->string('message', 1000);
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['assignment_id', 'id']);
        });

        Schema::create('sourcing_quotations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('assignment_id')->constrained('sourcing_assignments')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->unsignedInteger('spec_revision');
            $table->string('status', 12)->default('submitted');      // submitted | superseded
            $table->char('currency_code', 3);
            $table->unsignedBigInteger('total_minor')->default(0);
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->date('valid_until');
            $table->string('notes', 1000)->nullable();
            $table->unsignedBigInteger('submitted_by');
            $table->timestampTz('sealed_at')->nullable();
            $table->timestamps();

            $table->unique(['assignment_id', 'version']);
        });

        Schema::create('sourcing_quotation_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('quotation_id')->constrained('sourcing_quotations')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('kind', 10);                              // goods | delivery | other
            $table->string('description', 200);
            $table->unsignedBigInteger('amount_minor');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['quotation_id', 'position']);
        });

        // Portak's own pricing decision: staff-only (the partner has no policy here).
        Schema::create('sourcing_adoptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('sourcing_request_id')->constrained('sourcing_requests')->cascadeOnDelete();
            $table->foreignUuid('quotation_id')->constrained('sourcing_quotations')->restrictOnDelete();
            $table->char('currency_code', 3);                        // the CUSTOMER currency (the request's)
            $table->unsignedBigInteger('customer_amount_minor');
            $table->unsignedBigInteger('adopted_by');
            $table->timestampTz('superseded_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['sourcing_request_id', 'id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE sourcing_assignments ADD CONSTRAINT sa_status_check CHECK (status IN ('offered','accepted','quoted','declined','withdrawn','closed'))");
            DB::statement("ALTER TABLE sourcing_clarifications ADD CONSTRAINT sc_direction_check CHECK (direction IN ('portak_to_partner','partner_to_portak'))");
            DB::statement("ALTER TABLE sourcing_quotations ADD CONSTRAINT sq_status_check CHECK (status IN ('submitted','superseded'))");
            DB::statement("ALTER TABLE sourcing_quotation_items ADD CONSTRAINT sqi_kind_check CHECK (kind IN ('goods','delivery','other'))");
        }
        DB::statement("CREATE UNIQUE INDEX sourcing_one_active_assignment ON sourcing_assignments (sourcing_request_id) WHERE status IN ('offered','accepted','quoted')");
        DB::statement('CREATE UNIQUE INDEX sourcing_one_live_adoption ON sourcing_adoptions (sourcing_request_id) WHERE superseded_at IS NULL');

        if (DB::getDriverName() === 'pgsql') {
            $this->guards();

            $mine = 'EXISTS (SELECT 1 FROM sourcing_assignments a WHERE a.sourcing_request_id = %s AND a.partner_organization_id = '.TenantRls::CURRENT_ORG.')';
            $myAssignment = 'EXISTS (SELECT 1 FROM sourcing_assignments a WHERE a.id = %s AND a.partner_organization_id = '.TenantRls::CURRENT_ORG.')';
            $platform = ['ALL', TenantRls::PLATFORM, TenantRls::PLATFORM];

            TenantRls::custom('sourcing_requests', ['platform_all' => $platform, 'partner_read' => ['SELECT', sprintf($mine, 'sourcing_requests.id'), null]]);
            TenantRls::custom('sourcing_spec_files', ['platform_all' => $platform, 'partner_read' => ['SELECT', sprintf($mine, 'sourcing_spec_files.sourcing_request_id'), null]]);
            TenantRls::custom('sourcing_assignments', [
                'platform_all' => $platform,
                'partner_read' => ['SELECT', TenantRls::orgExpr('partner_organization_id'), null],
                'partner_update' => ['UPDATE', TenantRls::orgExpr('partner_organization_id'), TenantRls::orgExpr('partner_organization_id')],
            ]);
            TenantRls::custom('sourcing_clarifications', [
                'platform_all' => $platform,
                'partner_read' => ['SELECT', sprintf($myAssignment, 'sourcing_clarifications.assignment_id'), null],
                'partner_insert' => ['INSERT', null, sprintf($myAssignment, 'sourcing_clarifications.assignment_id')." AND direction = 'partner_to_portak'"],
            ]);
            TenantRls::custom('sourcing_quotations', [
                'platform_all' => $platform,
                'partner_read' => ['SELECT', sprintf($myAssignment, 'sourcing_quotations.assignment_id'), null],
                'partner_insert' => ['INSERT', null, sprintf($myAssignment, 'sourcing_quotations.assignment_id')],
                'partner_update' => ['UPDATE', sprintf($myAssignment, 'sourcing_quotations.assignment_id'), sprintf($myAssignment, 'sourcing_quotations.assignment_id')],
            ]);
            $ofMine = 'EXISTS (SELECT 1 FROM sourcing_quotations q JOIN sourcing_assignments a ON a.id = q.assignment_id WHERE q.id = %s AND a.partner_organization_id = '.TenantRls::CURRENT_ORG.')';
            TenantRls::custom('sourcing_quotation_items', [
                'platform_all' => $platform,
                'partner_read' => ['SELECT', sprintf($ofMine, 'sourcing_quotation_items.quotation_id'), null],
                'partner_insert' => ['INSERT', null, sprintf($ofMine, 'sourcing_quotation_items.quotation_id')],
            ]);
            TenantRls::custom('sourcing_adoptions', ['platform_all' => $platform]); // the partner has NO policy: default deny
        }
    }

    private function guards(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION sourcing_guard_request() RETURNS trigger AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF (SELECT entry_path FROM shipment_requests WHERE id = NEW.request_id) IS DISTINCT FROM 'new_importer' THEN
            RAISE EXCEPTION 'sourcing records exist only for the new_importer path';
        END IF;
    ELSIF NEW.request_id IS DISTINCT FROM OLD.request_id OR NEW.reference IS DISTINCT FROM OLD.reference THEN
        RAISE EXCEPTION 'request and reference of a sourcing request are immutable';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
        DB::statement('DROP TRIGGER IF EXISTS sourcing_requests_guard ON sourcing_requests');
        DB::statement('CREATE TRIGGER sourcing_requests_guard BEFORE INSERT OR UPDATE ON sourcing_requests FOR EACH ROW EXECUTE FUNCTION sourcing_guard_request()');

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION sourcing_guard_assignment() RETURNS trigger AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF (SELECT type FROM organizations WHERE id = NEW.partner_organization_id) IS DISTINCT FROM 'china_partner' THEN
            RAISE EXCEPTION 'a sourcing request can only be assigned to a china_partner organisation';
        END IF;
    ELSE
        IF NEW.sourcing_request_id IS DISTINCT FROM OLD.sourcing_request_id OR NEW.partner_organization_id IS DISTINCT FROM OLD.partner_organization_id
           OR NEW.assigned_by IS DISTINCT FROM OLD.assigned_by THEN
            RAISE EXCEPTION 'request, partner and assigner of an assignment are immutable';
        END IF;
        IF OLD.status IN ('declined','withdrawn','closed') AND NEW.status IS DISTINCT FROM OLD.status THEN
            RAISE EXCEPTION 'a % assignment cannot change status', OLD.status;
        END IF;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
        DB::statement('DROP TRIGGER IF EXISTS sourcing_assignments_guard ON sourcing_assignments');
        DB::statement('CREATE TRIGGER sourcing_assignments_guard BEFORE INSERT OR UPDATE ON sourcing_assignments FOR EACH ROW EXECUTE FUNCTION sourcing_guard_assignment()');

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION sourcing_append_only() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION '% is append-only', TG_TABLE_NAME;
END;
$$ LANGUAGE plpgsql;
SQL);
        foreach (['sourcing_clarifications', 'sourcing_quotation_items'] as $table) {
            DB::statement("DROP TRIGGER IF EXISTS {$table}_append_only ON {$table}");
            DB::statement("CREATE TRIGGER {$table}_append_only BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION sourcing_append_only()");
        }

        // A quotation is built (row, then items), then SEALED: from that moment items cannot be added and only `status` may change.
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION sourcing_guard_quotation() RETURNS trigger AS $$
DECLARE sum_items bigint;
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'sourcing quotations cannot be deleted';
    END IF;
    IF NEW.assignment_id IS DISTINCT FROM OLD.assignment_id OR NEW.version IS DISTINCT FROM OLD.version OR NEW.currency_code IS DISTINCT FROM OLD.currency_code
       OR NEW.valid_until IS DISTINCT FROM OLD.valid_until OR NEW.spec_revision IS DISTINCT FROM OLD.spec_revision
       OR NEW.submitted_by IS DISTINCT FROM OLD.submitted_by OR NEW.lead_time_days IS DISTINCT FROM OLD.lead_time_days OR NEW.notes IS DISTINCT FROM OLD.notes THEN
        RAISE EXCEPTION 'a sourcing quotation is immutable';
    END IF;
    IF OLD.sealed_at IS NULL AND NEW.sealed_at IS NOT NULL THEN
        SELECT COALESCE(SUM(amount_minor), 0) INTO sum_items FROM sourcing_quotation_items WHERE quotation_id = NEW.id;
        IF sum_items <= 0 OR sum_items <> NEW.total_minor THEN
            RAISE EXCEPTION 'a quotation total must equal its items and be positive';
        END IF;
    ELSIF NEW.sealed_at IS DISTINCT FROM OLD.sealed_at OR (OLD.sealed_at IS NOT NULL AND NEW.total_minor IS DISTINCT FROM OLD.total_minor) THEN
        RAISE EXCEPTION 'a sealed quotation is immutable';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
        DB::statement('DROP TRIGGER IF EXISTS sourcing_quotations_guard ON sourcing_quotations');
        DB::statement('CREATE TRIGGER sourcing_quotations_guard BEFORE UPDATE OR DELETE ON sourcing_quotations FOR EACH ROW EXECUTE FUNCTION sourcing_guard_quotation()');

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION sourcing_guard_item() RETURNS trigger AS $$
BEGIN
    IF (SELECT sealed_at FROM sourcing_quotations WHERE id = NEW.quotation_id) IS NOT NULL THEN
        RAISE EXCEPTION 'items cannot be added to a sealed quotation';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
        DB::statement('DROP TRIGGER IF EXISTS sourcing_items_guard ON sourcing_quotation_items');
        DB::statement('CREATE TRIGGER sourcing_items_guard BEFORE INSERT ON sourcing_quotation_items FOR EACH ROW EXECUTE FUNCTION sourcing_guard_item()');

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION sourcing_guard_adoption() RETURNS trigger AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'adoptions are never deleted';
    END IF;
    IF TG_OP = 'INSERT' THEN
        IF (SELECT sealed_at FROM sourcing_quotations WHERE id = NEW.quotation_id) IS NULL THEN
            RAISE EXCEPTION 'only a sealed quotation can be adopted';
        END IF;
    ELSIF NEW.sourcing_request_id IS DISTINCT FROM OLD.sourcing_request_id OR NEW.quotation_id IS DISTINCT FROM OLD.quotation_id
       OR NEW.customer_amount_minor IS DISTINCT FROM OLD.customer_amount_minor OR NEW.currency_code IS DISTINCT FROM OLD.currency_code
       OR NEW.adopted_by IS DISTINCT FROM OLD.adopted_by OR (OLD.superseded_at IS NOT NULL AND NEW.superseded_at IS DISTINCT FROM OLD.superseded_at) THEN
        RAISE EXCEPTION 'an adoption is immutable; supersede it and adopt again';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
        DB::statement('DROP TRIGGER IF EXISTS sourcing_adoptions_guard ON sourcing_adoptions');
        DB::statement('CREATE TRIGGER sourcing_adoptions_guard BEFORE INSERT OR UPDATE OR DELETE ON sourcing_adoptions FOR EACH ROW EXECUTE FUNCTION sourcing_guard_adoption()');
    }

    public function down(): void
    {
        $tables = ['sourcing_adoptions', 'sourcing_quotation_items', 'sourcing_quotations', 'sourcing_clarifications', 'sourcing_assignments', 'sourcing_spec_files', 'sourcing_requests'];
        foreach ($tables as $table) { // policies refer to other tables: drop ALL of them before any table
            TenantRls::disable($table);
        }
        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
        if (DB::getDriverName() === 'pgsql') {
            foreach (['sourcing_guard_request', 'sourcing_guard_assignment', 'sourcing_append_only', 'sourcing_guard_quotation', 'sourcing_guard_item', 'sourcing_guard_adoption'] as $fn) {
                DB::statement("DROP FUNCTION IF EXISTS {$fn}() CASCADE");
            }
        }
    }
};
