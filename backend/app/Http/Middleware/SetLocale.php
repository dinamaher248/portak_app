<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Selects the response language (en/ar) from the Accept-Language header. */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = array_values(array_unique([
            (string) config('app.locale'),
            ...config('portak.supported_locales', ['en', 'ar']),
        ]));

        $locale = $request->getPreferredLanguage($supported) ?? (string) config('app.locale');
        app()->setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale);

        return $response;
    }
}
