<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table): void {
            $table->id();
            // Confirmed types only. storage_partner is NOT here until O34 is decided.
            $table->string('type', 30);
            $table->string('name', 150);
            $table->string('legal_name', 200)->nullable();
            $table->char('country_code', 2)->nullable(); // no FK: countries table arrives in Step 04
            $table->string('status', 20)->default('pending');
            $table->boolean('is_platform_operated')->default(false);
            $table->timestamps();

            $table->unique(['id', 'type']);
            $table->index(['type', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE organizations ADD CONSTRAINT organizations_type_check CHECK (type IN ('china_partner','transport_company','customs_office'))");
            DB::statement("ALTER TABLE organizations ADD CONSTRAINT organizations_status_check CHECK (status IN ('pending','active','suspended','closed'))");
            // closed is terminal.
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION organizations_guard() RETURNS trigger AS $$
BEGIN
    IF OLD.status = 'closed' AND NEW.status <> 'closed' THEN
        RAISE EXCEPTION 'a closed organization cannot be reopened';
    END IF;
    IF NEW.type <> OLD.type THEN
        RAISE EXCEPTION 'organization type is immutable';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::unprepared('DROP TRIGGER IF EXISTS organizations_guard ON organizations');
            DB::unprepared('CREATE TRIGGER organizations_guard BEFORE UPDATE ON organizations FOR EACH ROW EXECUTE FUNCTION organizations_guard()');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS organizations_guard ON organizations');
            DB::unprepared('DROP FUNCTION IF EXISTS organizations_guard()');
        }
        Schema::dropIfExists('organizations');
    }
};
