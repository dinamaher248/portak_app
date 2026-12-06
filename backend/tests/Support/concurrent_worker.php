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
$request = Request::create($job['uri'], $job['method'], [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode($job['body']));
$response = $app->make(HttpKernel::class)->handle($request);
$finished = microtime(true);

echo json_encode([
    'status' => $response->getStatusCode(),
    'body' => json_decode((string) $response->getContent(), true),
    'started' => $started,
    'finished' => $finished,
]), "\n";
