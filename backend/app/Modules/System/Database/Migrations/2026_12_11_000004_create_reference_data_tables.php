<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 04, D4-08: global reference data (no tenant column, read-only for the runtime role; the provisioning script
| withholds INSERT/UPDATE/DELETE). Seeded here so every environment, including tests, has it. Only Sudan / SDG is
| seeded: further countries and currencies are added by migration when the business decides (O12, O15).
| `minor_unit_digits` records how many decimals a currency has; it supports, but does not decide, the money standard (O12).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table): void {
            $table->char('code', 2)->primary(); // ISO 3166-1 alpha-2
            $table->string('name_en', 100);
            $table->string('name_ar', 100);
            $table->string('calling_code', 8);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('currencies', function (Blueprint $table): void {
            $table->char('code', 3)->primary(); // ISO 4217
            $table->string('name_en', 100);
            $table->string('name_ar', 100);
            $table->unsignedSmallInteger('minor_unit_digits');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE countries ADD CONSTRAINT countries_code_check CHECK (code ~ '^[A-Z]{2}$')");
            DB::statement("ALTER TABLE currencies ADD CONSTRAINT currencies_code_check CHECK (code ~ '^[A-Z]{3}$')");
            DB::statement('ALTER TABLE currencies ADD CONSTRAINT currencies_digits_check CHECK (minor_unit_digits BETWEEN 0 AND 4)');
            DB::unprepared(<<<'SQL'
DO $$ BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'portak_app') THEN
    REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON countries, currencies FROM portak_app;
  END IF;
END $$
SQL);
        }

        $now = now();
        DB::table('countries')->insert(['code' => 'SD', 'name_en' => 'Sudan', 'name_ar' => 'السودان', 'calling_code' => '+249', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('currencies')->insert(['code' => 'SDG', 'name_en' => 'Sudanese pound', 'name_ar' => 'الجنيه السوداني', 'minor_unit_digits' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        Schema::dropIfExists('currencies');
        Schema::dropIfExists('countries');
    }
};
