<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 05 (D5-04, D5-05): dynamic form definitions. A definition has versions; a PUBLISHED version and everything under
| it is immutable (PostgreSQL triggers below + an application guard, which also covers SQLite). Publishing archives the
| previously published version of the same definition, so there is at most one published version per definition.
| Conditions and validation are declarative JSON; no code is ever stored. Platform configuration: no tenant column, no RLS.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_definitions', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 60)->unique();
            $table->json('name');
            $table->string('status', 10)->default('active'); // active | retired
            $table->timestamps();
        });

        Schema::create('form_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('form_definition_id')->constrained('form_definitions')->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('status', 10)->default('draft'); // draft | published | archived
            $table->string('schema_checksum', 71)->nullable(); // "sha256:" + 64 hex, set at publish
            $table->timestampTz('published_at')->nullable();
            $table->unsignedBigInteger('published_by')->nullable(); // no FK: see services migration note
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['form_definition_id', 'version_no']);
        });

        Schema::create('form_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('form_version_id')->constrained('form_versions')->cascadeOnDelete();
            $table->string('key', 60);
            $table->json('title');
            $table->unsignedSmallInteger('sort')->default(0);

            $table->unique(['form_version_id', 'key']);
        });

        Schema::create('form_fields', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('form_version_id')->constrained('form_versions')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('form_sections')->cascadeOnDelete();
            $table->string('key', 60);
            $table->string('type', 20);
            $table->json('label');
            $table->json('help')->nullable();
            $table->boolean('required')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->json('validation')->nullable();
            $table->json('default_value')->nullable();
            $table->string('sensitivity', 12)->default('normal'); // normal | restricted

            $table->unique(['form_version_id', 'key']);
        });

        Schema::create('form_field_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('field_id')->constrained('form_fields')->cascadeOnDelete();
            $table->string('value', 100);
            $table->json('label');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('active')->default(true);

            $table->unique(['field_id', 'value']);
        });

        Schema::create('form_conditions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('form_version_id')->constrained('form_versions')->cascadeOnDelete();
            $table->string('target', 80);  // "field:<key>" | "section:<key>"
            $table->string('effect', 10);  // show | hide | require | optional
            $table->json('expression');
            $table->unsignedSmallInteger('sort')->default(0);
        });

        Schema::create('form_file_requirements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('field_id')->unique()->constrained('form_fields')->cascadeOnDelete();
            $table->string('document_type', 60);
            $table->unsignedSmallInteger('min_files')->default(0);
            $table->unsignedSmallInteger('max_files')->default(1);
            $table->unsignedInteger('max_size_kb')->default(5120);
            $table->json('mimes');
            $table->json('required_when')->nullable();
        });

        // A service binds its OWN form per country (D4: each service is independently configurable).
        Schema::create('service_form_bindings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('form_definition_id')->constrained('form_definitions')->restrictOnDelete();
            $table->timestamps();

            $table->unique('service_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE form_definitions ADD CONSTRAINT fd_key_check CHECK (key ~ '^[a-z][a-z0-9_-]{1,59}$')");
            DB::statement("ALTER TABLE form_versions ADD CONSTRAINT fv_status_check CHECK (status IN ('draft','published','archived'))");
            DB::statement("ALTER TABLE form_fields ADD CONSTRAINT ff_key_check CHECK (key ~ '^[a-z][a-z0-9_]{0,59}$')");
            DB::statement("ALTER TABLE form_fields ADD CONSTRAINT ff_sensitivity_check CHECK (sensitivity IN ('normal','restricted'))");
            DB::statement("ALTER TABLE form_conditions ADD CONSTRAINT fc_effect_check CHECK (effect IN ('show','hide','require','optional'))");
            // At most ONE published version per definition, enforced by the database.
            DB::statement("CREATE UNIQUE INDEX form_versions_one_published ON form_versions (form_definition_id) WHERE status = 'published'");

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION forms_guard_version() RETURNS trigger AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        IF OLD.status <> 'draft' THEN
            RAISE EXCEPTION 'published or archived form versions cannot be deleted';
        END IF;
        RETURN OLD;
    END IF;
    IF OLD.status = 'archived' THEN
        RAISE EXCEPTION 'archived form versions are immutable';
    END IF;
    IF OLD.status = 'published' THEN
        IF NEW.status <> 'archived'
           OR NEW.form_definition_id IS DISTINCT FROM OLD.form_definition_id
           OR NEW.version_no IS DISTINCT FROM OLD.version_no
           OR NEW.schema_checksum IS DISTINCT FROM OLD.schema_checksum
           OR NEW.published_at IS DISTINCT FROM OLD.published_at
           OR NEW.published_by IS DISTINCT FROM OLD.published_by THEN
            RAISE EXCEPTION 'a published form version is immutable (it can only be archived)';
        END IF;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS form_versions_guard ON form_versions');
            DB::statement('CREATE TRIGGER form_versions_guard BEFORE UPDATE OR DELETE ON form_versions FOR EACH ROW EXECUTE FUNCTION forms_guard_version()');

            // Children may change only while their version is a draft. A missing parent (cascade delete of a draft) is allowed.
            $this->guardChild('form_sections', 'form_version_id', false);
            $this->guardChild('form_fields', 'form_version_id', false);
            $this->guardChild('form_conditions', 'form_version_id', false);
            $this->guardChild('form_field_options', 'field_id', true);
            $this->guardChild('form_file_requirements', 'field_id', true);
        }
    }

    private function guardChild(string $table, string $column, bool $viaField): void
    {
        $fn = "forms_guard_{$table}";
        $lookup = $viaField
            ? 'SELECT status INTO v_status FROM form_versions WHERE id = (SELECT form_version_id FROM form_fields WHERE id = v_ref)'
            : 'SELECT status INTO v_status FROM form_versions WHERE id = v_ref';
        DB::unprepared(<<<SQL
CREATE OR REPLACE FUNCTION {$fn}() RETURNS trigger AS \$\$
DECLARE v_status text; v_ref bigint;
BEGIN
    IF TG_OP = 'DELETE' THEN v_ref := OLD.{$column}; ELSE v_ref := NEW.{$column}; END IF;
    {$lookup};
    IF v_status IS NOT NULL AND v_status <> 'draft' THEN
        RAISE EXCEPTION 'form definition rows of a % version are immutable', v_status;
    END IF;
    IF TG_OP = 'UPDATE' AND OLD.{$column} IS DISTINCT FROM NEW.{$column} THEN
        RAISE EXCEPTION 'form definition rows cannot move between versions';
    END IF;
    IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
    RETURN NEW;
END;
\$\$ LANGUAGE plpgsql;
SQL);
        DB::statement("DROP TRIGGER IF EXISTS {$table}_guard ON {$table}");
        DB::statement("CREATE TRIGGER {$table}_guard BEFORE INSERT OR UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION {$fn}()");
    }

    public function down(): void
    {
        foreach (['service_form_bindings', 'form_file_requirements', 'form_conditions', 'form_field_options', 'form_fields', 'form_sections', 'form_versions', 'form_definitions'] as $t) {
            Schema::dropIfExists($t);
        }

        if (DB::getDriverName() === 'pgsql') {
            foreach (['forms_guard_version', 'forms_guard_form_sections', 'forms_guard_form_fields', 'forms_guard_form_conditions', 'forms_guard_form_field_options', 'forms_guard_form_file_requirements'] as $fn) {
                DB::statement("DROP FUNCTION IF EXISTS {$fn}()");
            }
        }
    }
};
