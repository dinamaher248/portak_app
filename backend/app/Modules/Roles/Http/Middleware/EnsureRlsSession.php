<?php

declare(strict_types=1);

namespace App\Modules\Roles\Http\Middleware;

use App\Support\Api\ApiDomainException;
use App\Support\Database\RlsSession;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * `rls.session` - after token.audience and account.active, BEFORE acting.organization (which reads memberships).
 * Wraps the request in one transaction whose local settings tell PostgreSQL who is acting (see RlsSession).
 *
 * Commit vs rollback: deliberate refusals (domain/auth/validation/not-found/4xx) COMMIT, because a refusal may
 * legitimately have persisted a cleanup first (for example clearing an invalid acting-organisation selection).
 * Anything unexpected (QueryException, RuntimeException, 5xx) ROLLS BACK.
 */
final class EnsureRlsSession
{
    public function __construct(private readonly RlsSession $session)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? throw new AuthenticationException();

        $this->session->open((int) $user->getKey());
        \Illuminate\Support\Facades\Log::withContext(['user_id' => (int) $user->getKey()]);

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            $this->session->close($this->isDeliberateRefusal($e));

            throw $e;
        }

        $this->session->close($response->getStatusCode() < 500);

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->session->discard();
    }

    private function isDeliberateRefusal(Throwable $e): bool
    {
        return $e instanceof ApiDomainException
            || $e instanceof AuthenticationException
            || $e instanceof AuthorizationException
            || $e instanceof ValidationException
            || $e instanceof ModelNotFoundException
            || ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500);
    }
}
