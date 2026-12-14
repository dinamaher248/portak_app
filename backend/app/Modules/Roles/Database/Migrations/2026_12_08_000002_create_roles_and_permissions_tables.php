<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('scope', 20);                    // platform | organization | customer
            $table->string('organization_type', 30)->nullable(); // required when scope = organization
            $table->boolean('is_system')->default(true);
            $table->timestamps();

            $table->unique(['id', 'scope']);
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 100)->unique();
            $table->boolean('is_protected')->default(false);
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table): void {
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->restrictOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE roles ADD CONSTRAINT roles_scope_check CHECK (scope IN ('platform','organization','customer'))");
            DB::statement("ALTER TABLE roles ADD CONSTRAINT roles_org_type_check CHECK ((scope = 'organization') = (organization_type IS NOT NULL))");
            DB::statement("ALTER TABLE roles ADD CONSTRAINT roles_org_type_values_check CHECK (organization_type IS NULL OR organization_type IN ('china_partner','transport_company','customs_office'))");

            // Hard rule 4 (doc 03): a protected permission can never belong to an organisation-scope role.
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION permission_role_guard() RETURNS trigger AS $$
DECLARE protected_flag boolean; role_scope text;
BEGIN
    SELECT is_protected INTO protected_flag FROM permissions WHERE id = NEW.permission_id;
    SELECT scope INTO role_scope FROM roles WHERE id = NEW.role_id;
    IF protected_flag AND role_scope = 'organization' THEN
        RAISE EXCEPTION 'protected permissions cannot be assigned to organization roles';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::unprepared('DROP TRIGGER IF EXISTS permission_role_guard ON permission_role');
            DB::unprepared('CREATE TRIGGER permission_role_guard BEFORE INSERT OR UPDATE ON permission_role FOR EACH ROW EXECUTE FUNCTION permission_role_guard()');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS permission_role_guard ON permission_role');
            DB::unprepared('DROP FUNCTION IF EXISTS permission_role_guard()');
        }
        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
