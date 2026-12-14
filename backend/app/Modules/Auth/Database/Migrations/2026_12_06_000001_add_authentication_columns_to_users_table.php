<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
            // No password login (phone + OTP only): the skeleton column stays but is unused.
            $table->string('password')->nullable()->change();
            $table->string('phone', 20)->nullable()->unique()->after('name');
            $table->string('locale', 5)->nullable()->after('phone');
            $table->string('status', 20)->default('active')->after('locale');
            $table->timestamp('phone_verified_at')->nullable()->after('email_verified_at');
            // TEMPORARY stop-gap (removed in 02B when platform roles exist). Not a role, grants nothing.
            $table->boolean('is_internal')->default(false)->after('status');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN ('active', 'suspended'))");
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_phone_e164_check CHECK (phone IS NULL OR phone ~ '^\\+[1-9][0-9]{7,14}$')");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_status_check');
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_phone_e164_check');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['phone']);
            $table->dropColumn(['phone', 'locale', 'status', 'phone_verified_at', 'is_internal']);
            // email/password stay nullable: restoring NOT NULL could fail on existing rows.
        });
    }
};
