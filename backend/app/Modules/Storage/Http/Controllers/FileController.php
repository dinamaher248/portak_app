<?php

declare(strict_types=1);

namespace App\Modules\Storage\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Roles\Authorization\ActingContext;
use App\Modules\Roles\Authorization\ActingContextHolder;
use App\Modules\Roles\Support\AuthzException;
use App\Modules\Storage\Models\StoredFile;
use App\Modules\Storage\Services\FileService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Authenticated file API: upload, metadata, delete, and issuing the short-lived signed download link. */
class FileController extends Controller
{
    public function __construct(private readonly FileService $files, private readonly ActingContextHolder $holder)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'purpose' => ['required', 'string', 'max:60'],
            'file' => ['required', 'file'],
        ]);

        $file = $this->files->store($request->file('file'), $data['purpose'], $this->context());

        return ApiResponse::success($this->present($file), __('api.authz.created'), 201);
    }

    public function show(string $file): JsonResponse
    {
        return ApiResponse::success($this->present($this->files->find($file, $this->context())));
    }

    public function destroy(string $file): JsonResponse
    {
        $this->files->delete($file, $this->context());

        return ApiResponse::success(null, __('api.authz.updated'));
    }

    public function downloadUrl(string $file): JsonResponse
    {
        $context = $this->context();
        $stored = $this->files->find($file, $context);

        return ApiResponse::success([
            'url' => $this->files->downloadUrl($stored, $context),
            'expires_in' => (int) config('portak_files.signed_url_ttl', 120),
        ]);
    }

    /** @return array<string, mixed> */
    private function present(StoredFile $file): array
    {
        return [
            'id' => $file->id,
            'purpose' => $file->purpose,
            'original_name' => $file->original_name,
            'mime' => $file->mime,
            'size' => $file->size,
            'sha256' => $file->sha256,
            'organization_id' => $file->organization_id,
            'created_at' => $file->created_at?->toIso8601String(),
        ];
    }

    private function context(): ActingContext
    {
        return $this->holder->get() ?? throw new AuthzException('permission_denied', 403);
    }
}
