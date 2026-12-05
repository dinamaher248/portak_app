<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Middleware;

use App\Modules\Auth\Enums\Assurance;
use App\Modules\Auth\Services\TokenClaimsInspector;
use App\Modules\Auth\Support\AuthException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `second_factor.verified` - for endpoints that require a verified second factor. Accepts ONLY a token
 * with the exact ability second_factor:verified. bypassed and not_required tokens are refused for every
 * user, whatever their role or permissions. The assurance ability only restricts; it never grants.
 */
final class RequireVerifiedSecondFactor
{
    public function __construct(private readonly TokenClaimsInspector $inspector)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? throw new AuthenticationException();

        $claims = $this->inspector->inspect($user->currentAccessToken());

        if ($claims === null) {
            throw new AuthException('token_invalid_abilities', 403);
        }

        if ($claims->assurance !== Assurance::Verified) {
            throw new AuthException('second_factor_required', 403, 'second_factor_required_for_action');
        }

        return $next($request);
    }
}
