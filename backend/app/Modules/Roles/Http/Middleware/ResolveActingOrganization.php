<?php

declare(strict_types=1);

namespace App\Modules\Roles\Http\Middleware;

use App\Modules\Auth\DTO\TokenClaims;
use App\Modules\Roles\Authorization\ActingContextHolder;
use App\Modules\Roles\Authorization\ActingContextResolver;
use App\Support\Database\RlsSession;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `acting.organization` - after token.audience and account.active. Builds the live ActingContext or refuses. */
final class ResolveActingOrganization
{
    public function __construct(
        private readonly ActingContextResolver $resolver,
        private readonly ActingContextHolder $holder,
        private readonly RlsSession $rls,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? throw new AuthenticationException();
        /** @var TokenClaims|null $claims */
        $claims = $request->attributes->get('token_claims');

        if ($claims === null) {
            // token.audience must run first; never guess the audience.
            throw new AuthenticationException();
        }

        $context = $this->resolver->resolve($user, $user->currentAccessToken(), $claims->audience);
        $this->holder->set($request, $context);
        // Push the live, validated authority to PostgreSQL (row-level security). Never from client input.
        $this->rls->applyContext($context);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->holder->clear();
    }
}
