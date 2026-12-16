<?php

/*
| Test-only worker: ONE real OS process that boots the application, waits on a file barrier and then
| sends ONE request through the HTTP kernel against the shared PostgreSQL database. Many of these are
| released at the same instant by tests/Feature/Auth/ConcurrencyTest.php, so the database sees truly
| overlapping transactions (not sequential simulation).
|
| usage: php concurrent_worker.php <base64-json-job>
| job:   { "method", "uri", "body", "barrier", "ready" }
| stdout: one JSON line { status, body, started, finished }
*/

declare(strict_types=1);

use App\Modules\Auth\Contracts\SecondFactorVerifier;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Tests\Support\FakeSecondFactorVerifier;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';

$job = json_decode((string) base64_decode($argv[1] ?? '', true), true, 512, JSON_THROW_ON_ERROR);

$app = require $root.'/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

config([
    'portak_auth.throttle.otp_request_ip' => 100000,
    'portak_auth.throttle.otp_request_phone' => 100000,
    'portak_auth.throttle.otp_verify_ip' => 100000,
    'portak_auth.throttle.otp_verify_phone' => 100000,
    'portak_auth.throttle.second_factor_ip' => 100000,
    'portak_auth.throttle.second_factor_challenge' => 100000,
    'portak_auth.otp.resend_cooldown_seconds' => 0,
    'portak_auth.second_factor.resend_cooldown_seconds' => 0,
    'portak_auth.second_factor.staff_mode' => 'required',
]);
$app->instance(SecondFactorVerifier::class, new FakeSecondFactorVerifier());

// Warm everything up, then signal readiness and spin on the barrier so all workers start together.
$app->make(HttpKernel::class);
touch($job['ready']);

while (! file_exists($job['barrier'])) {
    usleep(100);
}

$started = microtime(true);

if (($job['kind'] ?? 'http') === 'service') {
    $result = runService($job);
    $finished = microtime(true);
    echo json_encode($result + ['started' => $started, 'finished' => $finished]), "\n";
    exit(0);
}

$request = Request::create($job['uri'], $job['method'], [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'] + (isset($job['token']) ? ['HTTP_AUTHORIZATION' => 'Bearer '.$job['token']] : []) + (isset($job['idempotency_key']) ? ['HTTP_IDEMPOTENCY_KEY' => $job['idempotency_key']] : []), json_encode($job['body']));
$response = $app->make(HttpKernel::class)->handle($request);
$finished = microtime(true);

echo json_encode([
    'status' => $response->getStatusCode(),
    'body' => json_decode((string) $response->getContent(), true),
    'started' => $started,
    'finished' => $finished,
]), "\n";

/**
 * Service-level jobs: the same domain services the controllers call, in their own process/connection.
 * Domain failures are reported like HTTP errors (status + code).
 *
 * @param  array<string, mixed>  $job
 * @return array{status: int, body: array<string, mixed>|null}
 */
function runService(array $job): array
{
    try {
        $p = $job['params'];
        switch ($job['action']) {
            case 'grant':
                $m = app(App\Modules\Organizations\Services\MembershipService::class)->grant(
                    App\Models\User::query()->findOrFail($p['user_id']),
                    $p['role_key'],
                    isset($p['organization_id']) ? App\Modules\Organizations\Models\Organization::query()->findOrFail($p['organization_id']) : null,
                );

                return ['status' => 201, 'body' => ['id' => $m->getKey()]];
            case 'revoke_membership':
                app(App\Modules\Organizations\Services\MembershipService::class)->revoke(
                    App\Modules\Organizations\Models\OrganizationMembership::query()->findOrFail($p['membership_id']), null, 'race',
                );

                return ['status' => 200, 'body' => null];
            case 'suspend_user':
                app(App\Modules\Users\Services\UserAdminService::class)->suspend(
                    App\Models\User::query()->findOrFail($p['user_id']), App\Models\User::query()->findOrFail($p['actor_id']),
                );

                return ['status' => 200, 'body' => null];
            case 'transition_org':
                app(App\Modules\Organizations\Services\OrganizationService::class)->transition(
                    App\Modules\Organizations\Models\Organization::query()->findOrFail($p['organization_id']), $p['to'], (int) $p['actor_id'],
                );

                return ['status' => 200, 'body' => null];
        }

        return ['status' => 500, 'body' => ['error' => 'unknown action']];
    } catch (App\Support\Api\ApiDomainException $e) {
        return ['status' => $e->status, 'body' => ['code' => $e->errorCode]];
    }
}
