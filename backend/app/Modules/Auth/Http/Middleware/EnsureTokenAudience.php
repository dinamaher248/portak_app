<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Middleware;

use App\Modules\Auth\Services\TokenClaimsInspector;
use App\Modules\Auth\Support\AuthException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `token.audience[:<key>]` - run after auth:sanctum. Exact check of the token's abilities (wildcard,
 * missing, duplicate or extra abilities are rejected). With a key, the token's audience must equal it.
 * This is NOT a role or membership check.
 */
final class EnsureTokenAudience
{
    public function __construct(private readonly TokenClaimsInspector $inspector)
    {
    }

    public function handle(Request $request, Closure $next, ?string $audience = null): Response
    {
        $user = $request->user() ?? throw new AuthenticationException();

        $claims = $this->inspector->inspect($user->currentAccessToken());

        if ($claims === null) {
            throw new AuthException('token_invalid_abilities', 403);
        }

        if ($audience !== null && $claims->audience->value !== $audience) {
            throw new AuthException('audience_mismatch', 403);
        }

        $request->attributes->set('token_claims', $claims);

        return $next($request);
    }
}
