<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 05 (D5-06..D5-09): submissions. A submission records the exact version it was made against
| (form_version_id RESTRICT + schema_checksum, both immutable) and never moves to a newer one. Answers are inputs only:
| nothing in them is ever authority for prices, fees, approvals or wallet movements.
|
| RLS: the submitter (and the submitter's acting organisation) and live platform staff see a submission. The child
| tables inherit visibility through their parent: the EXISTS sub-select is itself filtered by the parent's policy.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_submissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('form_version_id')->constrained('form_versions')->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->string('subject_type', 60)->nullable(); // set by the consuming module (Step 06: shipment request)
            $table->string('subject_id', 40)->nullable();
            $table->string('locale', 5)->default('en');
            $table->string('status', 10)->default('draft'); // draft | submitted
            $table->json('answers');
            $table->string('schema_checksum', 71);
            $table->unsignedInteger('revision')->default(0); // 0 while draft; 1 = original submission
            $table->timestampTz('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['submitted_by', 'status', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('form_submission_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('submission_id')->constrained('form_submissions')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('changed_by');
            $table->json('answers');
            $table->string('reason', 200)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['submission_id', 'revision']);
        });

        Schema::create('form_submission_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('submission_id')->constrained('form_submissions')->cascadeOnDelete();
            $table->string('field_key', 60);
            $table->foreignUuid('file_id')->constrained('stored_files')->restrictOnDelete();
            $table->string('checksum', 64);
            $table->timestampTz('created_at')->useCurrent();

            // D5-13: a stored file is attached to at most one submission field.
            $table->unique('file_id');
            $table->index(['submission_id', 'field_key']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE form_submissions ADD CONSTRAINT fs_status_check CHECK (status IN ('draft','submitted'))");
            DB::statement("ALTER TABLE form_submissions ADD CONSTRAINT fs_revision_check CHECK ((status = 'draft' AND revision = 0) OR (status = 'submitted' AND revision >= 1))");

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION forms_guard_submission() RETURNS trigger AS $$
BEGIN
    IF NEW.form_version_id IS DISTINCT FROM OLD.form_version_id THEN
        IF OLD.status = 'submitted' THEN
            RAISE EXCEPTION 'a submitted form submission never moves to another form version';
        END IF;
    ELSIF OLD.status = 'submitted' AND NEW.schema_checksum IS DISTINCT FROM OLD.schema_checksum THEN
        RAISE EXCEPTION 'the schema checksum of a submitted form submission is immutable';
    END IF;
    IF OLD.status = 'submitted' AND NEW.status <> 'submitted' THEN
        RAISE EXCEPTION 'a submitted form submission cannot return to draft';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS form_submissions_guard ON form_submissions');
            DB::statement('CREATE TRIGGER form_submissions_guard BEFORE UPDATE ON form_submissions FOR EACH ROW EXECUTE FUNCTION forms_guard_submission()');

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION forms_revisions_append_only() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'form submission revisions are append-only';
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS form_submission_revisions_append_only ON form_submission_revisions');
            DB::statement('CREATE TRIGGER form_submission_revisions_append_only BEFORE UPDATE OR DELETE ON form_submission_revisions FOR EACH ROW EXECUTE FUNCTION forms_revisions_append_only()');

            TenantRls::organizationOrUserOwned('form_submissions', 'organization_id', 'submitted_by');

            $visible = 'EXISTS (SELECT 1 FROM form_submissions s WHERE s.id = %s)';
            TenantRls::custom('form_submission_revisions', [
                'revisions_select' => ['SELECT', sprintf($visible, 'form_submission_revisions.submission_id'), null],
                'revisions_insert' => ['INSERT', null, sprintf($visible, 'form_submission_revisions.submission_id')],
            ]);
            TenantRls::custom('form_submission_files', [
                'sub_files_select' => ['SELECT', sprintf($visible, 'form_submission_files.submission_id'), null],
                'sub_files_insert' => ['INSERT', null, sprintf($visible, 'form_submission_files.submission_id')],
                'sub_files_delete' => ['DELETE', sprintf($visible, 'form_submission_files.submission_id'), null],
            ]);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (['form_submission_files', 'form_submission_revisions', 'form_submissions'] as $t) {
                TenantRls::disable($t);
            }
            DB::statement('DROP TRIGGER IF EXISTS form_submission_revisions_append_only ON form_submission_revisions');
            DB::statement('DROP FUNCTION IF EXISTS forms_revisions_append_only()');
            DB::statement('DROP TRIGGER IF EXISTS form_submissions_guard ON form_submissions');
            DB::statement('DROP FUNCTION IF EXISTS forms_guard_submission()');
        }

        Schema::dropIfExists('form_submission_files');
        Schema::dropIfExists('form_submission_revisions');
        Schema::dropIfExists('form_submissions');
    }
};
