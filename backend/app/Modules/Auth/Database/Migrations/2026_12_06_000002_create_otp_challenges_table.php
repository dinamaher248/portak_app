<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_challenges', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('phone', 20);
            // Bound to the audience requested in POST /auth/otp/request; verification needs an exact match.
            $table->string('audience', 40);
            $table->string('purpose', 20)->default('login');
            $table->string('code_hash', 64);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['phone', 'audience', 'purpose', 'created_at']);
        });

        // At most one ACTIVE challenge per (phone, audience, purpose): a concurrent insert that
        // loses the race violates this index instead of producing a second valid code.
        DB::statement(
            'CREATE UNIQUE INDEX otp_challenges_one_active ON otp_challenges (phone, audience, purpose) '
            .'WHERE consumed_at IS NULL AND invalidated_at IS NULL'
        );

        if (DB::getDriverName() === 'pgsql') {
            // CREATE OR REPLACE / DROP ... IF EXISTS keep up() re-runnable: migrate:fresh drops tables but
            // NOT functions, so a plain CREATE FUNCTION fails with "function already exists" on the 2nd run.
            // Defence in depth: consumed/invalidated markers can never be cleared again.
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION otp_challenges_forward_only() RETURNS trigger AS $$
BEGIN
    IF (OLD.consumed_at IS NOT NULL AND NEW.consumed_at IS DISTINCT FROM OLD.consumed_at)
       OR (OLD.invalidated_at IS NOT NULL AND NEW.invalidated_at IS DISTINCT FROM OLD.invalidated_at) THEN
        RAISE EXCEPTION 'otp_challenges terminal markers are immutable';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::unprepared('DROP TRIGGER IF EXISTS otp_challenges_forward_only ON otp_challenges');
            DB::unprepared('CREATE TRIGGER otp_challenges_forward_only BEFORE UPDATE ON otp_challenges FOR EACH ROW EXECUTE FUNCTION otp_challenges_forward_only()');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS otp_challenges_forward_only ON otp_challenges');
            DB::unprepared('DROP FUNCTION IF EXISTS otp_challenges_forward_only()');
        }
        Schema::dropIfExists('otp_challenges');
    }
};
