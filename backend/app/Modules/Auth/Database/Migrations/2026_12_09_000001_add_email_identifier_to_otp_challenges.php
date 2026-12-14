<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('otp_challenges', function (Blueprint $table): void {
            $table->string('phone', 20)->nullable()->change();
            $table->string('identifier_type', 10)->default('phone')->after('id');
            $table->string('email', 254)->nullable()->after('phone');
            $table->index(['email', 'audience', 'purpose', 'created_at']);
        });

        if (DB::getDriverName() === 'sqlite') {
            // ->change() rebuilds the table on SQLite and re-creates indexes WITHOUT their WHERE clause,
            // which turns the "one active challenge" index into a full unique index. Restore it as partial.
            DB::statement('DROP INDEX IF EXISTS otp_challenges_one_active');
            DB::statement('CREATE UNIQUE INDEX otp_challenges_one_active ON otp_challenges (phone, audience, purpose) WHERE phone IS NOT NULL AND consumed_at IS NULL AND invalidated_at IS NULL');
            DB::statement('CREATE UNIQUE INDEX otp_challenges_one_active_email ON otp_challenges (email, audience, purpose) WHERE email IS NOT NULL AND consumed_at IS NULL AND invalidated_at IS NULL');
        }

        if (DB::getDriverName() === 'pgsql') {
            // Exactly one identifier, matching its declared type.
            DB::statement(
                "ALTER TABLE otp_challenges ADD CONSTRAINT otp_challenges_identifier_check CHECK ("
                ."(identifier_type = 'phone' AND phone IS NOT NULL AND email IS NULL) OR "
                ."(identifier_type = 'email' AND email IS NOT NULL AND phone IS NULL))"
            );
            DB::statement('CREATE UNIQUE INDEX otp_challenges_one_active_email ON otp_challenges (email, audience, purpose) WHERE email IS NOT NULL AND consumed_at IS NULL AND invalidated_at IS NULL');
            // Emails are unique case-insensitively (the application also lower-cases them).
            DB::statement('CREATE UNIQUE INDEX users_email_lower_unique ON users (lower(email)) WHERE email IS NOT NULL');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS users_email_lower_unique');
            DB::statement('DROP INDEX IF EXISTS otp_challenges_one_active_email');
            DB::statement('ALTER TABLE otp_challenges DROP CONSTRAINT IF EXISTS otp_challenges_identifier_check');
        }

        // Challenges are short-lived; email ones cannot satisfy the restored NOT NULL phone.
        DB::table('otp_challenges')->whereNull('phone')->delete();

        Schema::table('otp_challenges', function (Blueprint $table): void {
            $table->dropIndex(['email', 'audience', 'purpose', 'created_at']);
            $table->dropColumn(['email', 'identifier_type']);
            $table->string('phone', 20)->nullable(false)->change();
        });
    }
};
