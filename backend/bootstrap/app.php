<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\SetLocale;
use App\Modules\Auth\Http\Middleware\EnsureActiveAccount;
use App\Modules\Auth\Http\Middleware\EnsureTokenAudience;
use App\Modules\Auth\Http\Middleware\RequireVerifiedSecondFactor;
use App\Modules\Roles\Http\Middleware\EnsureRlsSession;
use App\Modules\Roles\Http\Middleware\RequirePermission;
use App\Modules\Roles\Http\Middleware\ResolveActingOrganization;
use App\Support\Api\ApiExceptionRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api/v1',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->throttleApi();
        // Context middleware must run BEFORE implicit route-model binding: tenant models are organisation-scoped,
        // so a foreign id must resolve through the scope (404). Order: audience -> active account -> RLS session
        // (transaction + acting user) -> acting org (reads memberships, then adds org/audience/platform to the session).
        foreach ([EnsureTokenAudience::class, EnsureActiveAccount::class, EnsureRlsSession::class, ResolveActingOrganization::class] as $class) {
            $middleware->prependToPriorityList(SubstituteBindings::class, $class);
        }
        $middleware->alias([
            'token.audience' => EnsureTokenAudience::class,
            'second_factor.verified' => RequireVerifiedSecondFactor::class,
            'account.active' => EnsureActiveAccount::class,
            'rls.session' => EnsureRlsSession::class,
            'acting.organization' => ResolveActingOrganization::class,
            'permission' => RequirePermission::class,
        ]);
        $middleware->api(
            prepend: [AssignRequestId::class],
            append: [SetLocale::class],
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson()
        );
        $exceptions->render(
            fn (Throwable $e, Request $request) => ApiExceptionRenderer::render($e, $request)
        );
    })->create();
