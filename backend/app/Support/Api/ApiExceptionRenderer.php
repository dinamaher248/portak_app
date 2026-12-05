<?php

declare(strict_types=1);

namespace App\Support\Api;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Converts exceptions raised on API requests into the standard error envelope.
 * Returns null for non-API requests so Laravel's default rendering applies.
 *
 * Note: by the time render callbacks run, Laravel has already converted
 * ModelNotFoundException -> NotFoundHttpException and AuthorizationException
 * -> AccessDeniedHttpException, so they are handled via their HTTP status.
 */
final class ApiExceptionRenderer
{
    public static function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! ($request->is('api/*') || $request->expectsJson())) {
            return null;
        }

        if ($e instanceof ValidationException) {
            return ApiResponse::error(__('api.validation_failed'), 422, $e->errors(), 'validation_failed');
        }

        if ($e instanceof ApiDomainException) {
            return ApiResponse::error($e->getMessage(), $e->status, null, $e->errorCode);
        }

        if ($e instanceof AuthenticationException) {
            return ApiResponse::error(__('api.unauthenticated'), 401, null, 'unauthenticated');
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            [$message, $code] = match ($status) {
                403 => [__('api.forbidden'), 'forbidden'],
                404 => [__('api.not_found'), 'not_found'],
                405 => [__('api.method_not_allowed'), 'method_not_allowed'],
                429 => [__('api.too_many_requests'), 'too_many_requests'],
                default => [$status >= 500 ? __('api.server_error') : __('api.error'), 'http_error'],
            };

            return ApiResponse::error($message, $status, null, $code)->withHeaders($e->getHeaders());
        }

        // Unexpected failure: never leak internals unless debugging is enabled.
        $response = ApiResponse::error(__('api.server_error'), 500, null, 'server_error');

        if (config('app.debug')) {
            $payload = $response->getData(true);
            $payload['debug'] = [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ];
            $response->setData($payload);
        }

        return $response;
    }
}
