<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->unsignedBigInteger('role_id');
            $table->string('scope', 20); // copied from the role so it can be enforced declaratively
            $table->string('status', 20)->default('active');
            $table->foreignId('granted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('revoke_reason', 255)->nullable();
            $table->timestamps();

            $table->foreign(['role_id', 'scope'])->references(['id', 'scope'])->on('roles')->restrictOnDelete();
            $table->index(['user_id', 'status']);
            $table->index(['organization_id', 'status']);
        });

        // One LIVE membership per (user, organisation-or-platform, role). COALESCE makes NULL organisations
        // comparable (a plain unique index treats NULLs as distinct). Revoked rows are history and do not count.
        DB::statement(
            'CREATE UNIQUE INDEX organization_memberships_one_live ON organization_memberships (user_id, (COALESCE(organization_id, 0)), role_id) '
            ."WHERE status <> 'revoked'"
        );

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE organization_memberships ADD CONSTRAINT organization_memberships_status_check CHECK (status IN ('active','suspended','revoked'))");
            DB::statement("ALTER TABLE organization_memberships ADD CONSTRAINT organization_memberships_scope_check CHECK ((scope = 'organization') = (organization_id IS NOT NULL))");
            DB::statement("ALTER TABLE organization_memberships ADD CONSTRAINT organization_memberships_revoked_check CHECK ((status = 'revoked') = (revoked_at IS NOT NULL))");

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION organization_memberships_guard() RETURNS trigger AS $$
DECLARE r_type text; o_type text;
BEGIN
    IF TG_OP = 'UPDATE' AND OLD.status = 'revoked' THEN
        -- revoked is terminal: re-granting inserts a new row so history is preserved
        IF NEW.status <> 'revoked' OR NEW.user_id <> OLD.user_id OR NEW.role_id <> OLD.role_id
           OR NEW.organization_id IS DISTINCT FROM OLD.organization_id OR NEW.revoked_at IS DISTINCT FROM OLD.revoked_at THEN
            RAISE EXCEPTION 'revoked memberships are immutable';
        END IF;
    END IF;
    IF NEW.organization_id IS NOT NULL THEN
        SELECT organization_type INTO r_type FROM roles WHERE id = NEW.role_id;
        SELECT type INTO o_type FROM organizations WHERE id = NEW.organization_id;
        IF r_type IS DISTINCT FROM o_type THEN
            RAISE EXCEPTION 'role organization_type does not match the organization type';
        END IF;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::unprepared('DROP TRIGGER IF EXISTS organization_memberships_guard ON organization_memberships');
            DB::unprepared('CREATE TRIGGER organization_memberships_guard BEFORE INSERT OR UPDATE ON organization_memberships FOR EACH ROW EXECUTE FUNCTION organization_memberships_guard()');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS organization_memberships_guard ON organization_memberships');
            DB::unprepared('DROP FUNCTION IF EXISTS organization_memberships_guard()');
        }
        Schema::dropIfExists('organization_memberships');
    }
};
