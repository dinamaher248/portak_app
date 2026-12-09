<?php

declare(strict_types=1);

namespace App\Modules\Roles\Http\Middleware;

use App\Modules\Roles\Authorization\ActingContextHolder;
use App\Modules\Roles\Support\AuthzException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `permission:<key>[,<key>...]` - ALL listed permissions are required. No context => denied (fail closed). */
final class RequirePermission
{
    public function __construct(private readonly ActingContextHolder $holder)
    {
    }

    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $context = $this->holder->get();

        if ($context === null || $permissions === []) {
            throw new AuthzException('permission_denied', 403);
        }

        foreach ($permissions as $permission) {
            if (! $context->can($permission)) {
                throw new AuthzException('permission_denied', 403);
            }
        }

        return $next($request);
    }
}
