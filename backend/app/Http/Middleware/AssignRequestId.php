<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Attaches a correlation id to the log context and the response (X-Request-Id). */
class AssignRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $incoming = $request->headers->get('X-Request-Id');
        $requestId = is_string($incoming) && preg_match('/^[A-Za-z0-9\-_]{8,64}$/', $incoming) === 1
            ? $incoming
            : (string) Str::uuid();

        $request->attributes->set('request_id', $requestId);
        $request->attributes->set('started_at', microtime(true));
        Log::withContext(['request_id' => $requestId]);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }

    /** Step 10: one access line per API request. Route TEMPLATE only: no ids, query string, headers or body can leak into it. */
    public function terminate(Request $request, Response $response): void
    {
        if (! config('portak_observability.access_log') || ! $request->is('api/*')) {
            return;
        }
        $ms = (int) round((microtime(true) - (float) $request->attributes->get('started_at', microtime(true))) * 1000);
        $status = $response->getStatusCode();
        $level = $status >= 500 ? 'error' : ($ms >= (int) config('portak_observability.slow_request_ms', 1500) ? 'warning' : 'info');
        Log::log($level, 'http', [
            'method' => $request->method(),
            'route' => $request->route()?->uri() ?? 'unmatched',
            'status' => $status,
            'duration_ms' => $ms,
            'user_id' => $request->user()?->getAuthIdentifier(),
            'slow' => $ms >= (int) config('portak_observability.slow_request_ms', 1500),
        ]);
    }
}
