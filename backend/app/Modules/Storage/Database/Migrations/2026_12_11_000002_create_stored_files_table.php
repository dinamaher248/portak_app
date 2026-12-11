<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 04: metadata of privately stored files. The bytes live on a private disk under a random key; nothing here is a
| public URL. RLS: a file is visible to its uploader, to the organisation it belongs to, and to live platform staff.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stored_files', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->string('purpose', 60);
            $table->string('disk', 40);
            $table->string('path', 255)->unique();
            $table->string('original_name', 255);
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->string('status', 20)->default('available');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['owner_user_id', 'status']);
            $table->index(['organization_id', 'status']);
            $table->index('sha256');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE stored_files ADD CONSTRAINT stored_files_status_check CHECK (status IN ('available','quarantined','deleted'))");
            TenantRls::organizationOrUserOwned('stored_files', 'organization_id', 'owner_user_id');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            TenantRls::disable('stored_files');
        }

        Schema::dropIfExists('stored_files');
    }
};
