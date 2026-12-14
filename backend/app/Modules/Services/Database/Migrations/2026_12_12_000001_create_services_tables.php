<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 05 (D5-02..D5-04): the service catalogue. Platform-owned configuration (no tenant column, no RLS): customers
| read it through the API, only staff with `services.service.manage` write it. No foreign key points at users or
| organisations, so truncating those tables in tests can never cascade into the catalogue.
|
| status: draft (invisible to customers) -> active -> retired. Nothing is seeded as `active` (O28): a service becomes
| customer-visible only when staff publish its form and activate it.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 60);
            $table->string('kind', 20); // request_type | fulfilment_service
            $table->char('country_code', 2);
            $table->json('name');       // {"en": "...", "ar": "..."}
            $table->json('description')->nullable();
            $table->string('status', 10)->default('draft');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['key', 'country_code']);
            $table->index(['country_code', 'status', 'kind']);
            $table->foreign('country_code')->references('code')->on('countries')->restrictOnDelete();
        });

        // Which services a request type (import path) may offer. Absent row = not available on that path.
        Schema::create('service_entry_paths', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->string('entry_path', 30); // new_importer | already_shipped | already_purchased
            $table->string('mode', 20);       // selectable | default_included | derived | not_available
            $table->timestamps();

            $table->unique(['service_id', 'entry_path']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE services ADD CONSTRAINT services_kind_check CHECK (kind IN ('request_type','fulfilment_service'))");
            DB::statement("ALTER TABLE services ADD CONSTRAINT services_status_check CHECK (status IN ('draft','active','retired'))");
            DB::statement("ALTER TABLE services ADD CONSTRAINT services_key_check CHECK (key ~ '^[a-z][a-z0-9_]{1,59}$')");
            DB::statement("ALTER TABLE service_entry_paths ADD CONSTRAINT sep_path_check CHECK (entry_path IN ('new_importer','already_shipped','already_purchased'))");
            DB::statement("ALTER TABLE service_entry_paths ADD CONSTRAINT sep_mode_check CHECK (mode IN ('selectable','default_included','derived','not_available'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_entry_paths');
        Schema::dropIfExists('services');
    }
};
