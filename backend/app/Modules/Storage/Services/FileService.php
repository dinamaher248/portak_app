<?php

declare(strict_types=1);

namespace App\Modules\Storage\Services;

use App\Modules\Roles\Authorization\ActingContext;
use App\Modules\Roles\Support\AuthzException;
use App\Modules\Storage\Contracts\FileScanner;
use App\Modules\Storage\Models\StoredFile;
use App\Support\Audit\AuditLogWriter;
use App\Support\Database\RlsSession;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * Private file storage (Step 04). Bytes go to a private disk under a random key (never a client path or extension);
 * metadata goes to `stored_files` under RLS. Type is decided by SNIFFING the content, never by the client's MIME or
 * file name. Access = uploader, the file's organisation, or live platform staff (and PostgreSQL enforces the same).
 */
final class FileService
{
    public function __construct(private readonly FileScanner $scanner, private readonly AuditLogWriter $audit)
    {
    }

    public function store(UploadedFile $upload, string $purpose, ActingContext $context): StoredFile
    {
        $rules = $this->rules($purpose);

        $audiences = (array) ($rules['audiences'] ?? []);
        if ($audiences !== [] && ! in_array($context->audience->value, $audiences, true)) {
            throw new AuthzException('file_purpose_not_allowed', 403);
        }

        if (! $upload->isValid()) {
            throw new AuthzException('file_upload_failed', 422);
        }

        $size = (int) $upload->getSize();
        if ($size <= 0 || $size > ((int) ($rules['max_kb'] ?? 0)) * 1024) {
            throw new AuthzException('file_too_large', 422);
        }

        $mime = (string) $upload->getMimeType(); // sniffed from the content
        if (! in_array($mime, (array) ($rules['mimes'] ?? []), true)) {
            throw new AuthzException('file_type_not_allowed', 422);
        }

        $path = (string) $upload->getRealPath();
        if (! $this->scanner->isClean($path)) {
            throw new AuthzException('file_infected', 422);
        }

        $sha256 = (string) hash_file('sha256', $path);
        $disk = (string) config('portak_files.disk');
        $key = $purpose.'/'.now()->format('Y/m').'/'.Str::uuid()->toString();

        Storage::disk($disk)->putFileAs(dirname($key), $upload, basename($key));

        try {
            $file = (new StoredFile)->forceFill([
                'organization_id' => $context->organization?->getKey(),
                'owner_user_id' => $context->user->getKey(),
                'purpose' => $purpose,
                'disk' => $disk,
                'path' => $key,
                'original_name' => $this->cleanName($upload->getClientOriginalName()),
                'mime' => $mime,
                'size' => $size,
                'sha256' => $sha256,
                'status' => 'available',
            ]);
            $file->save();
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($key); // never leave an unreferenced blob behind
            throw $e;
        }

        $this->audit->write('file.uploaded', [
            'actor_user_id' => $context->user->getKey(), 'organization_id' => $file->organization_id,
            'file_id' => $file->id, 'purpose' => $purpose, 'audience' => $context->audience->value,
        ], false);

        return $file;
    }

    /** The uploader's own file only; the bytes stay on the disk until the retention procedure (O19) exists. */
    public function delete(string $id, ActingContext $context): void
    {
        $file = $this->find($id, $context);

        if ((int) $file->owner_user_id !== (int) $context->user->getKey()) {
            throw new AuthzException('file_forbidden', 403);
        }

        // A file attached to a form submission is part of that record (D5-13): it cannot be deleted from under it.
        if (\Illuminate\Support\Facades\DB::table('form_submission_files')->where('file_id', $file->id)->exists()
            || DB::table('clearance_documents')->where('file_id', $file->id)->exists()
            || DB::table('delivery_confirmations')->where('proof_file_id', $file->id)->exists()) {
            throw new AuthzException('file_in_use', 409);
        }

        $file->forceFill(['status' => 'deleted'])->save();
        $file->delete();

        $this->audit->write('file.deleted', [
            'actor_user_id' => $context->user->getKey(), 'organization_id' => $file->organization_id, 'file_id' => $file->id,
        ], false);
    }

    /** @throws AuthzException file_not_found when it does not exist OR is not visible to the caller */
    public function find(string $id, ActingContext $context): StoredFile
    {
        return $this->visible($id, (int) $context->user->getKey(), $context->organization?->getKey(), RlsSession::hasPlatformAccess($context));
    }

    public function visible(string $id, int $userId, ?int $organizationId, bool $platform): StoredFile
    {
        $file = Str::isUuid($id) ? StoredFile::query()->whereKey($id)->first() : null;

        if ($file === null || $file->status !== 'available' || ! $this->canAccess($file, $userId, $organizationId, $platform)) {
            throw new AuthzException('file_not_found', 404);
        }

        return $file;
    }

    public function canAccess(StoredFile $file, int $userId, ?int $organizationId, bool $platform): bool
    {
        return $platform
            || (int) $file->owner_user_id === $userId
            || ($file->organization_id !== null && $organizationId !== null && (int) $file->organization_id === $organizationId)
            || $this->linkedTo($file, $userId, $organizationId);
    }

    /**
     * D7-12: a clearance document is also readable by the customs office the case is assigned to; a delivery proof by the
     * customer of that shipment. The database enforces the same (`stored_files.linked_read`); RLS has already filtered the lookups.
     */
    private function linkedTo(StoredFile $file, int $userId, ?int $organizationId): bool
    {
        if ($organizationId !== null && DB::table('clearance_documents as d')->join('clearance_cases as c', 'c.id', '=', 'd.case_id')
            ->where('d.file_id', $file->id)->where('c.organization_id', $organizationId)->exists()) {
            return true;
        }

        // Step 09 (D9-05, D9-16): the China Partner of an ACTIVE assignment reads the specification files; the assigned customs office the B/L.
        if ($organizationId !== null && DB::table('sourcing_spec_files as f')->join('sourcing_assignments as a', 'a.sourcing_request_id', '=', 'f.sourcing_request_id')
            ->where('f.file_id', $file->id)->where('a.partner_organization_id', $organizationId)->whereIn('a.status', ['offered', 'accepted', 'quoted'])->exists()) {
            return true;
        }
        if ($organizationId !== null && DB::table('bills_of_lading as b')->join('shipments as s', 's.request_id', '=', 'b.request_id')->join('clearance_cases as c', 'c.shipment_id', '=', 's.id')
            ->where('b.file_id', $file->id)->where('c.organization_id', $organizationId)->exists()) {
            return true;
        }

        return $file->purpose === 'delivery_proof' && DB::table('delivery_confirmations as dc')->join('shipments as s', 's.id', '=', 'dc.shipment_id')->where('dc.proof_file_id', $file->id)
            ->where(fn ($q) => $q->where('s.customer_id', $userId)->when($organizationId !== null, fn ($q2) => $q2->orWhere('s.organization_id', $organizationId)))->exists();
    }

    /**
     * D4-04: the link IS the capability for a few minutes (no bearer token). It is signed together with the issuing
     * user, organisation and platform flag, so the download request can open the same database context.
     */
    public function downloadUrl(StoredFile $file, ActingContext $context): string
    {
        $url = URL::temporarySignedRoute(
            'v1.files.download',
            now()->addSeconds((int) config('portak_files.signed_url_ttl', 120)),
            [
                'file' => $file->id,
                'u' => $context->user->getKey(),
                'o' => $context->organization?->getKey() ?? 0,
                'p' => RlsSession::hasPlatformAccess($context) ? 1 : 0,
            ],
        );

        $this->audit->write('file.download_link_issued', [
            'actor_user_id' => $context->user->getKey(), 'organization_id' => $file->organization_id, 'file_id' => $file->id,
        ], false);

        return $url;
    }

    /** Looks the file up for a verified signed download, inside its own RLS context. */
    public function forSignedDownload(string $id, int $userId, int $organizationId, bool $platform, RlsSession $rls): StoredFile
    {
        $org = $organizationId > 0 ? $organizationId : null;

        return $rls->withContext($userId, $org, $platform, function () use ($id, $userId, $org, $platform): StoredFile {
            $file = $this->visible($id, $userId, $org, $platform);

            $this->audit->write('file.downloaded', [
                'actor_user_id' => $userId, 'organization_id' => $file->organization_id, 'file_id' => $file->id,
            ], false);

            return $file;
        });
    }

    /** @return array<string, mixed> */
    private function rules(string $purpose): array
    {
        $rules = preg_match('/^[a-z][a-z0-9_]{0,59}$/', $purpose) === 1 ? config('portak_files.purposes.'.$purpose) : null;

        return is_array($rules) ? $rules : throw new AuthzException('file_purpose_unknown', 422);
    }

    private function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $name));

        return $name === '' ? 'file' : mb_substr($name, 0, 255);
    }
}
