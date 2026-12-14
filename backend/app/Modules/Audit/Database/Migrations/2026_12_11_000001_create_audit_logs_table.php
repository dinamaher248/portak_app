<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 04, D4-02/D4-03: append-only audit trail.
|
| No foreign keys on purpose: an audit row must outlive (and never block) the rows it describes.
| Append-only is enforced twice: the runtime role has no UPDATE/DELETE/TRUNCATE (re-applied by the provisioning script)
| and a trigger rejects UPDATE/DELETE for every role. The owner/superuser can still TRUNCATE or DROP (maintenance).
| RLS: INSERT is open to any context (failed logins happen before there is one); SELECT only for live platform access.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->timestampTz('occurred_at')->useCurrent();
            $table->string('event', 100);
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->unsignedBigInteger('subject_user_id')->nullable();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->string('audience', 40)->nullable();
            $table->string('request_id', 64)->nullable();
            $table->string('outcome', 100)->nullable();
            $table->json('context')->nullable();

            $table->index('occurred_at');
            $table->index(['event', 'occurred_at']);
            $table->index('actor_user_id');
            $table->index('subject_user_id');
            $table->index('organization_id');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(<<<'SQL'
CREATE OR REPLACE FUNCTION audit_logs_forbid_change() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'audit_logs is append-only (% is not allowed)', TG_OP USING ERRCODE = '42501';
END;
$$
SQL);
        DB::statement('DROP TRIGGER IF EXISTS audit_logs_append_only ON audit_logs');
        DB::statement('CREATE TRIGGER audit_logs_append_only BEFORE UPDATE OR DELETE ON audit_logs FOR EACH ROW EXECUTE FUNCTION audit_logs_forbid_change()');

        DB::unprepared(<<<'SQL'
DO $$ BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'portak_app') THEN
    REVOKE UPDATE, DELETE, TRUNCATE ON audit_logs FROM portak_app;
  END IF;
END $$
SQL);

        TenantRls::custom('audit_logs', [
            'audit_insert' => ['INSERT', null, 'true'],
            'audit_select' => ['SELECT', TenantRls::PLATFORM, null],
        ]);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            TenantRls::disable('audit_logs');
            DB::statement('DROP TRIGGER IF EXISTS audit_logs_append_only ON audit_logs');
            DB::statement('DROP FUNCTION IF EXISTS audit_logs_forbid_change()');
        }

        Schema::dropIfExists('audit_logs');
    }
};
