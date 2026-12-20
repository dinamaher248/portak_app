<?php

declare(strict_types=1);

namespace Tests\Feature\System;

use App\Modules\System\Services\ScheduleMonitor;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Authz\AuthzTestCase;

/** Step 10 (D10-05..07): scheduler heartbeat, health command, preflight gate, access log. */
final class ObservabilityTest extends AuthzTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['portak_observability.schedule' => ['portak:wallet:expire' => 20, 'portak:wallet:reconcile' => 1560]]);
    }

    private function fire(string $command, int $exit = 0): void
    {
        $event = app(Schedule::class)->command($command);
        event(new ScheduledTaskStarting($event));
        $event->exitCode = $exit;
        event(new ScheduledTaskFinished($event, 0.25));
    }

    private function taskStatus(string $task): string
    {
        foreach (app(ScheduleMonitor::class)->report() as $r) {
            if ($r['task'] === $task) {
                return $r['status'];
            }
        }

        return 'missing';
    }

    public function test_a_successful_run_is_recorded_and_a_failed_run_alerts_and_counts(): void
    {
        $this->fire('portak:wallet:expire');
        $row = DB::table('scheduled_task_runs')->where('task', 'portak:wallet:expire')->first();
        $this->assertNotNull($row->last_succeeded_at);
        $this->assertSame(0, (int) $row->consecutive_failures);
        $this->assertSame('ok', $this->taskStatus('portak:wallet:expire'));

        Log::shouldReceive('critical')->once()->withArgs(fn (string $m, array $c): bool => $m === 'scheduled task failed' && $c['task'] === 'portak:wallet:expire' && $c['alert'] === 'scheduled_task_failed');
        $this->fire('portak:wallet:expire', 1);
        $this->assertSame(1, (int) DB::table('scheduled_task_runs')->where('task', 'portak:wallet:expire')->value('consecutive_failures'));
        $this->assertSame('failing', $this->taskStatus('portak:wallet:expire'));

        $this->fire('portak:wallet:expire'); // success clears the streak
        $this->assertSame(0, (int) DB::table('scheduled_task_runs')->where('task', 'portak:wallet:expire')->value('consecutive_failures'));
        $this->assertSame('ok', $this->taskStatus('portak:wallet:expire'));
    }

    public function test_a_command_that_throws_is_recorded_as_failed(): void
    {
        Log::shouldReceive('critical')->once();
        $event = app(Schedule::class)->command('portak:wallet:reconcile');
        event(new ScheduledTaskFailed($event, new \RuntimeException('boom')));
        $this->assertSame(1, (int) DB::table('scheduled_task_runs')->where('task', 'portak:wallet:reconcile')->value('consecutive_failures'));
    }

    public function test_stale_never_run_and_starting_are_told_apart(): void
    {
        $this->assertSame('starting', $this->taskStatus('portak:wallet:expire'), 'inside its own max age since monitoring began');

        $this->fire('portak:wallet:expire');
        DB::table('scheduled_task_runs')->where('task', 'portak:wallet:expire')->update(['last_succeeded_at' => now()->subMinutes(25), 'created_at' => now()->subHours(3)]);
        config(['portak_observability.schedule.portak:wallet:reconcile' => 120]);
        $this->assertSame('stale', $this->taskStatus('portak:wallet:expire'));
        $this->assertSame('never_run', $this->taskStatus('portak:wallet:reconcile'), 'monitoring began 3h ago, longer than the 120 minute allowance');
        $this->assertSame('warn', app(ScheduleMonitor::class)->summary());
    }

    public function test_health_check_command_exit_code_follows_the_scheduler(): void
    {
        $this->fire('portak:wallet:expire');
        $this->fire('portak:wallet:reconcile');
        $this->artisan('portak:health:check')->assertSuccessful();

        DB::table('scheduled_task_runs')->where('task', 'portak:wallet:expire')->update(['last_succeeded_at' => now()->subHour()]);
        $this->artisan('portak:health:check', ['--json' => true])->assertFailed();
    }

    public function test_readiness_reports_the_scheduler_but_never_fails_because_of_it(): void
    {
        $this->fire('portak:wallet:expire');
        DB::table('scheduled_task_runs')->where('task', 'portak:wallet:expire')->update(['last_succeeded_at' => now()->subHour()]);

        $this->getJson('/api/v1/health/ready')->assertOk()->assertJsonPath('data.checks.scheduler.status', 'warn');
    }

    public function test_preflight_blocks_a_laptop_configuration_in_production_and_passes_a_clean_one(): void
    {
        config(['app.debug' => true, 'portak_auth.otp.test_phones' => '+249900000000', 'portak_auth.otp.sender' => 'null', 'portak_auth.second_factor.staff_mode' => 'disabled']);
        $this->artisan('portak:preflight', ['--as-production' => true])->assertFailed();
        $this->artisan('portak:preflight')->assertSuccessful(); // not production: warnings only

        config([
            'app.debug' => false, 'app.key' => 'base64:'.base64_encode(random_bytes(32)), 'portak_auth.otp.test_phones' => '', 'portak_auth.otp.test_code' => '',
            'portak_auth.otp.sender' => 'sms', 'portak_auth.second_factor.staff_mode' => 'required', 'cors.allowed_origins' => ['https://portal.example.test'],
            'portak_auth.otp.lockout_failures' => 15, 'cache.default' => 'database', 'queue.default' => 'database',
        ]);
        // The sandbox suite connects as a superuser, so only the database-role line may remain an error here.
        \Illuminate\Support\Facades\Artisan::call('portak:preflight', ['--as-production' => true]);
        $errors = array_values(array_filter(explode("\n", \Illuminate\Support\Facades\Artisan::output()), fn (string $l): bool => str_starts_with($l, 'ERROR')));
        $this->assertTrue(count($errors) === 0 || (count($errors) === 1 && str_contains($errors[0], 'Runtime DB role')), implode("\n", $errors));
    }

    public function test_the_access_log_names_the_route_template_and_never_the_ids_or_query(): void
    {
        config(['portak_observability.access_log' => true]);
        $captured = [];
        Log::listen(function (\Illuminate\Log\Events\MessageLogged $e) use (&$captured): void {
            if ($e->message === 'http') {
                $captured[] = $e->context;
            }
        });

        $user = $this->customer();
        $token = $this->loginAs($user, 'customer_app');
        $this->getAs($token, '/api/v1/customer/shipments/11111111-2222-3333-4444-555555555555?secret=abc')->assertStatus(404);

        $line = collect($captured)->firstWhere('route', 'api/v1/customer/shipments/{id}');
        $this->assertNotNull($line, 'access line with the route template');
        $this->assertSame(404, $line['status']);
        $this->assertSame($user->id, $line['user_id']);
        $this->assertStringNotContainsString('secret', json_encode($captured));
        $this->assertStringNotContainsString('11111111', json_encode($captured));
    }
}
