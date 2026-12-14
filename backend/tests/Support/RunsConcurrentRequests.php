<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/** Launches N real PHP processes, releases them together via a file barrier and collects their results. */
trait RunsConcurrentRequests
{
    /**
     * @param  list<array{method: string, uri: string, body: array<string, mixed>}>  $jobs
     * @return list<array{status: int, body: array<string, mixed>|null, started: float, finished: float}>
     */
    protected function runConcurrently(array $jobs): array
    {
        $dir = sys_get_temp_dir().'/portak-conc-'.bin2hex(random_bytes(6));
        mkdir($dir);
        $barrier = $dir.'/go';

        $db = config('database.connections.pgsql');
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing',
            'APP_KEY' => (string) config('app.key'),
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => (string) $db['host'],
            'DB_PORT' => (string) $db['port'],
            'DB_DATABASE' => (string) $db['database'],
            'DB_USERNAME' => (string) $db['username'],
            'DB_PASSWORD' => (string) $db['password'],
            'CACHE_STORE' => 'array',
            'CACHE_LIMITER_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'LOG_CHANNEL' => 'null',
        ]);

        $workers = [];
        foreach ($jobs as $i => $job) {
            $job += ['barrier' => $barrier, 'ready' => "$dir/ready-$i"];
            $process = proc_open(
                [PHP_BINARY, base_path('tests/Support/concurrent_worker.php'), base64_encode((string) json_encode($job))],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
                $env,
            );

            if (! is_resource($process)) {
                throw new RuntimeException('Could not start a worker process.');
            }

            $workers[$i] = ['process' => $process, 'pipes' => $pipes, 'ready' => $job['ready']];
        }

        // Wait until every worker has booted, then release them all at once.
        $deadline = microtime(true) + 60;
        foreach ($workers as $worker) {
            while (! file_exists($worker['ready'])) {
                if (microtime(true) > $deadline) {
                    throw new RuntimeException('A worker did not become ready in time.');
                }
                usleep(2000);
            }
        }
        touch($barrier);

        $results = [];
        foreach ($workers as $i => $worker) {
            $out = (string) stream_get_contents($worker['pipes'][1]);
            $err = (string) stream_get_contents($worker['pipes'][2]);
            fclose($worker['pipes'][1]);
            fclose($worker['pipes'][2]);
            proc_close($worker['process']);

            $decoded = json_decode(trim($out), true);
            if (! is_array($decoded)) {
                throw new RuntimeException("Worker $i produced no result. stdout: $out stderr: $err");
            }
            $results[] = $decoded;
        }

        array_map('unlink', glob($dir.'/*') ?: []);
        @rmdir($dir);

        return $results;
    }

    /** Proves real overlap: at least one pair of requests was in flight at the same time. */
    protected function assertOverlapped(array $results): void
    {
        $overlapping = false;
        foreach ($results as $i => $a) {
            foreach ($results as $j => $b) {
                if ($i < $j && $a['started'] < $b['finished'] && $b['started'] < $a['finished']) {
                    $overlapping = true;
                }
            }
        }

        $this->assertTrue($overlapping, 'no two requests overlapped in time; the test would not prove concurrency');
    }
}
