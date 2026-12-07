<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auth_challenges', function (Blueprint $table): void {
            // Opaque, unguessable (256-bit random). Not a credential by itself.
            $table->string('id', 64)->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('audience', 40);
            $table->string('device_name', 100);
            $table->string('state', 30)->default('pending_second_factor');
            $table->string('second_factor_method', 60)->nullable();
            // Encrypted (Laravel `encrypted:array` cast), server-side only, never returned or logged.
            $table->text('verifier_state')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('resends')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['state', 'expires_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE auth_challenges ADD CONSTRAINT auth_challenges_state_check CHECK (state IN ('pending_second_factor', 'completed', 'expired', 'failed'))");
            // CREATE OR REPLACE / DROP ... IF EXISTS keep up() re-runnable: migrate:fresh drops tables but
            // NOT functions, so a plain CREATE FUNCTION fails with "function already exists" on the 2nd run.
            // Defence in depth: a terminal challenge can never be restored to another state.
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION auth_challenges_forward_only() RETURNS trigger AS $$
BEGIN
    IF OLD.state <> 'pending_second_factor' AND NEW.state IS DISTINCT FROM OLD.state THEN
        RAISE EXCEPTION 'auth_challenges state is terminal';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::unprepared('DROP TRIGGER IF EXISTS auth_challenges_forward_only ON auth_challenges');
            DB::unprepared('CREATE TRIGGER auth_challenges_forward_only BEFORE UPDATE ON auth_challenges FOR EACH ROW EXECUTE FUNCTION auth_challenges_forward_only()');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS auth_challenges_forward_only ON auth_challenges');
            DB::unprepared('DROP FUNCTION IF EXISTS auth_challenges_forward_only()');
        }
        Schema::dropIfExists('auth_challenges');
    }
};
