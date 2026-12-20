<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Step 10 (D10-05): one heartbeat row per scheduled command, written by the scheduler process (ScheduleHeartbeatListener).
| It is how `portak:health:check` and /health/ready know the scheduler is alive and each job last succeeded. Global
| operational data, no tenant column, hence no RLS (listed in RlsInventoryTest).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_task_runs', function (Blueprint $table): void {
            $table->string('task', 120)->primary();
            $table->timestampTz('last_started_at')->nullable();
            $table->timestampTz('last_succeeded_at')->nullable();
            $table->timestampTz('last_failed_at')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->unsignedInteger('last_runtime_ms')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_task_runs');
    }
};
