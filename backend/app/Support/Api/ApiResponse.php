<?php

declare(strict_types=1);

namespace App\Support\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Single place that defines the JSON envelope of every API response:
 *
 *   success: { "success": true,  "message": "...", "data": ..., "meta": {...}? }
 *   error:   { "success": false, "message": "...", "code": "...", "errors": {...}?, "data": ...? }
 */
final class ApiResponse
{
    /** @param array<string, mixed> $meta */
    public static function success(mixed $data = null, ?string $message = null, int $status = 200, array $meta = []): JsonResponse
    {
        $payload = [
            'success' => true,
            'message' => $message ?? __('api.success'),
            'data' => self::resolve($data),
        ];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    /** @param array<string, mixed>|null $errors */
    public static function error(
        string $message,
        int $status,
        ?array $errors = null,
        ?string $code = null,
        mixed $data = null,
    ): JsonResponse {
        $payload = ['success' => false, 'message' => $message];

        if ($code !== null) {
            $payload['code'] = $code;
        }
        if ($errors !== null) {
            $payload['errors'] = $errors;
        }
        if ($data !== null) {
            $payload['data'] = self::resolve($data);
        }

        return response()->json($payload, $status);
    }

    private static function resolve(mixed $data): mixed
    {
        return $data instanceof JsonResource ? $data->resolve(request()) : $data;
    }
}
