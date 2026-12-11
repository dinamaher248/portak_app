<?php

declare(strict_types=1);

namespace App\Modules\Storage\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Roles\Support\AuthzException;
use App\Modules\Storage\Services\FileService;
use App\Support\Database\RlsSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Signed download (D4-04). Route middleware `signed` has already verified the signature and expiry; the user,
 * organisation and platform flag in the URL are covered by that signature. The user must still be active.
 */
class FileDownloadController extends Controller
{
    public function __construct(private readonly FileService $files, private readonly RlsSession $rls)
    {
    }

    public function __invoke(Request $request, string $file): StreamedResponse
    {
        $userId = (int) $request->query('u');

        $user = $userId > 0 ? User::query()->find($userId) : null;
        if ($user === null || $user->status !== 'active') {
            throw new AuthzException('file_not_found', 404);
        }

        $stored = $this->files->forSignedDownload($file, $userId, (int) $request->query('o'), (int) $request->query('p') === 1, $this->rls);

        $disk = Storage::disk($stored->disk);
        if (! $disk->exists($stored->path)) {
            Log::error('files.blob_missing', ['file_id' => $stored->id]);
            throw new AuthzException('file_not_found', 404);
        }

        return $disk->download($stored->path, $stored->original_name, [
            'Content-Type' => $stored->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
