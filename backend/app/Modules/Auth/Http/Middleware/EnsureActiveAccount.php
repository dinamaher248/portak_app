<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Middleware;

use App\Modules\Auth\Support\AuthException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `account.active` - the account must be active on EVERY request, not only at login (02A gap, D-15). */
final class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? throw new AuthenticationException();

        if ($user->status !== 'active') {
            throw new AuthException('account_suspended', 403);
        }

        return $next($request);
    }
}
