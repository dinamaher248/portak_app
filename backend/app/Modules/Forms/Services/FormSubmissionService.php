<?php

declare(strict_types=1);

namespace App\Modules\Forms\Services;

use App\Modules\Forms\Engine\FormSchema;
use App\Modules\Forms\Engine\SubmissionValidator;
use App\Modules\Roles\Authorization\ActingContext;
use App\Modules\Roles\Support\AuthzException;
use App\Modules\Storage\Models\StoredFile;
use App\Modules\Storage\Services\FileService;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A customer's answers to ONE form version (D5-06..D5-13).
 *
 * - A draft may be saved with partial answers and edited freely (no revisions). Submitting validates strictly.
 * - A submission is bound to the exact version it was made against, for ever: submitting after a newer version was
 *   published is refused (`form_version_outdated`); the client re-renders and resubmits.
 * - Editing after submission is `revise()`: it appends a revision and keeps every earlier one. No HTTP route uses it yet:
 *   the rule that decides WHEN a submitted form may change belongs to the module that owns the subject (Step 06).
 * - Answers are inputs only. Nothing here reads a price, a fee, an approval or a balance from them.
 */
final class FormSubmissionService
{
    public function __construct(
        private readonly FormCatalogue $catalogue,
        private readonly FileService $files,
        private readonly AuditRecorder $audit,
    ) {
    }

    /**
     * @param  array<string, mixed>  $body  form_version, answers, files
     * @return array<string, mixed>
     */
    public function create(ActingContext $context, string $serviceKey, string $country, array $body, bool $submit): array
    {
        $form = $this->catalogue->forService($serviceKey, $country);
        $this->assertCurrent($form['version'], $body['form_version'] ?? null);

        return DB::transaction(function () use ($context, $form, $body, $submit): array {
            [$answers, $linked] = $this->validated($context, $form['schema'], $body, $submit, null);

            $id = (string) Str::uuid();
            DB::table('form_submissions')->insert([
                'id' => $id, 'form_version_id' => $form['version']->id, 'service_id' => $form['service']->id,
                'submitted_by' => $context->user->getKey(), 'organization_id' => $context->organization?->getKey(),
                'locale' => $this->locale(), 'status' => $submit ? 'submitted' : 'draft',
                'answers' => json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
                'schema_checksum' => $form['version']->schema_checksum, 'revision' => $submit ? 1 : 0,
                'submitted_at' => $submit ? now() : null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->link($id, $linked);
            if ($submit) {
                $this->afterSubmit($id, $answers, (int) $context->user->getKey(), $form['version'], (int) $form['service']->id);
            }

            return $this->present($id, false);
        });
    }

    /** @param array<string, mixed> $body form_version (optional: moves the draft to the current version), answers, files */
    public function updateDraft(ActingContext $context, string $id, array $body): array
    {
        return DB::transaction(function () use ($context, $id, $body): array {
            $row = $this->mine($id, $context, true);
            $this->assertDraft($row);
            $this->assertUnlocked($row);
            $version = $this->versionFor($row, $body['form_version'] ?? null);

            [$answers, $linked] = $this->validated($context, FormSchema::load((int) $version->id), $body, false, $id);
            DB::table('form_submissions')->where('id', $id)->update([
                'form_version_id' => $version->id, 'schema_checksum' => $version->schema_checksum,
                'answers' => json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), 'locale' => $this->locale(), 'updated_at' => now(),
            ]);
            DB::table('form_submission_files')->where('submission_id', $id)->delete();
            $this->link($id, $linked);

            return $this->present($id, false);
        });
    }

    /** Submits a saved draft; optional body re-sends the final answers in the same call. */
    public function submitDraft(ActingContext $context, string $id, array $body): array
    {
        return DB::transaction(function () use ($context, $id, $body): array {
            $row = $this->mine($id, $context, true);
            $this->assertDraft($row);
            $this->assertUnlocked($row);
            $version = $this->versionFor($row, $body['form_version'] ?? $this->versionNo((int) $row->form_version_id));
            $schema = FormSchema::load((int) $version->id);

            if (array_key_exists('answers', $body) || array_key_exists('files', $body)) {
                [$answers, $linked] = $this->validated($context, $schema, $body, true, $id);
                DB::table('form_submission_files')->where('submission_id', $id)->delete();
            } else {
                $stored = json_decode((string) $row->answers, true) ?: [];
                $existing = $this->storedFiles($id);
                [$answers, $linked] = $this->validated($context, $schema, ['answers' => $stored, 'files' => $existing], true, $id);
                DB::table('form_submission_files')->where('submission_id', $id)->delete();
            }

            DB::table('form_submissions')->where('id', $id)->update([
                'form_version_id' => $version->id, 'schema_checksum' => $version->schema_checksum, 'status' => 'submitted', 'revision' => 1,
                'answers' => json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), 'locale' => $this->locale(),
                'submitted_at' => now(), 'updated_at' => now(),
            ]);
            $this->link($id, $linked);
            $this->afterSubmit($id, $answers, (int) $context->user->getKey(), $version, (int) $row->service_id);

            return $this->present($id, false);
        });
    }

    public function deleteDraft(ActingContext $context, string $id): void
    {
        DB::transaction(function () use ($context, $id): void {
            $row = $this->mine($id, $context, true);
            $this->assertDraft($row);
            $this->assertUnlocked($row);
            DB::table('shipment_request_forms')->where('submission_id', $id)->delete(); // a draft attached to an editable request is detached first (Step 06)
            DB::table('form_submissions')->where('id', $id)->delete(); // link rows cascade; the files stay with their owner
        });
    }

    /**
     * Appends a revision to a SUBMITTED submission (service-level only, see class note). The original is kept as
     * revision 1; the submission keeps its version and checksum.
     *
     * @param  array<string, mixed>  $body  answers, files
     */
    public function revise(ActingContext $context, string $id, array $body, ?string $reason): array
    {
        return DB::transaction(function () use ($context, $id, $body, $reason): array {
            $row = DB::table('form_submissions')->where('id', $id)->lockForUpdate()->first();
            if ($row === null || ! $this->canTouch($row, $context)) {
                throw new ApiDomainException('submission_not_found', 404, __('api.forms.submission_not_found'));
            }
            if ($row->status !== 'submitted') {
                throw new ApiDomainException('submission_not_editable', 409, __('api.forms.submission_not_editable'));
            }

            [$answers, $linked] = $this->validated($context, FormSchema::load((int) $row->form_version_id), $body, true, $id);
            $revision = (int) $row->revision + 1;
            DB::table('form_submission_revisions')->insert([
                'submission_id' => $id, 'revision' => $revision, 'changed_by' => $context->user->getKey(),
                'answers' => json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), 'reason' => $reason === null ? null : mb_substr($reason, 0, 200),
                'created_at' => now(),
            ]);
            DB::table('form_submissions')->where('id', $id)->update([
                'answers' => json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), 'revision' => $revision, 'updated_at' => now(),
            ]);
            DB::table('form_submission_files')->where('submission_id', $id)->delete();
            $this->link($id, $linked);
            $this->audit->record('forms.submission.revised', ['actor_user_id' => $context->user->getKey(), 'submission_id' => $id, 'version_no' => $revision]);

            return $this->present($id, false);
        });
    }

    /** @return array<string, mixed> */
    public function show(ActingContext $context, string $id): array
    {
        $this->mine($id, $context, false);

        return $this->present($id, false);
    }

    /** @return list<array<string, mixed>> the caller's own submissions, newest first */
    public function mineList(ActingContext $context, ?string $status, int $limit): array
    {
        $ids = DB::table('form_submissions')->where('submitted_by', $context->user->getKey())
            ->when($status !== null, fn ($q) => $q->where('status', $status))->orderByDesc('created_at')->limit($limit)->pluck('id');

        return $ids->map(fn ($id): array => $this->present((string) $id, false))->all();
    }

    /** Staff read (platform access is enforced by RLS): restricted fields are masked. */
    public function showForStaff(string $id): array
    {
        if (! DB::table('form_submissions')->where('id', $id)->exists()) {
            throw new ApiDomainException('submission_not_found', 404, __('api.forms.submission_not_found'));
        }

        return $this->present($id, true);
    }

    // ------------------------------------------------------------------ internals

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $body
     * @return array{0: array<string, mixed>, 1: array<string, list<array{id: string, mime: string, size: int, sha256: string}>>}
     */
    private function validated(ActingContext $context, array $schema, array $body, bool $strict, ?string $submissionId): array
    {
        $answers = $body['answers'] ?? [];
        $files = $body['files'] ?? [];
        if (! is_array($answers) || ($answers !== [] && array_is_list($answers)) || ! is_array($files) || ($files !== [] && array_is_list($files))) {
            throw ValidationException::withMessages(['answers' => [(string) __('forms.errors.invalid_type')]]);
        }
        if (strlen((string) json_encode($answers)) > (int) config('portak_forms.limits.answers_bytes')) {
            throw ValidationException::withMessages(['answers' => [(string) __('forms.errors.too_long', ['max' => 262144])]]);
        }

        $resolved = $this->resolveFiles($context, $files, $submissionId);
        $result = (new SubmissionValidator())->validate($schema, $answers, $resolved, $strict);

        return [$result['answers'], $result['files']];
    }

    /**
     * Every file must be the caller's own, available, uploaded for the `form_attachment` purpose and not attached
     * anywhere else (D5-13).
     *
     * @param  array<string, mixed>  $files
     * @return array<string, list<array{id: string, mime: string, size: int, sha256: string}>>
     */
    private function resolveFiles(ActingContext $context, array $files, ?string $submissionId): array
    {
        $out = [];
        $errors = [];
        $purpose = (string) config('portak_forms.file.purpose');
        $seen = [];

        foreach ($files as $field => $ids) {
            if (! is_array($ids) || ! array_is_list($ids)) {
                $errors[(string) $field][] = (string) __('forms.errors.invalid_type');

                continue;
            }
            foreach ($ids as $fileId) {
                try {
                    if (! is_string($fileId) || isset($seen[$fileId])) {
                        throw new AuthzException('file_not_found', 404);
                    }
                    $seen[$fileId] = true;
                    $file = $this->files->find($fileId, $context);
                    $linked = DB::table('form_submission_files')->where('file_id', $file->id)->value('submission_id');
                    if ((int) $file->owner_user_id !== (int) $context->user->getKey() || $file->purpose !== $purpose || ($linked !== null && $linked !== $submissionId)) {
                        throw new AuthzException('file_not_found', 404);
                    }
                    $out[(string) $field][] = ['id' => (string) $file->id, 'mime' => (string) $file->mime, 'size' => (int) $file->size, 'sha256' => (string) $file->sha256];
                } catch (AuthzException) {
                    $errors[(string) $field][] = (string) __('forms.errors.file_unavailable');
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /** @param array<string, list<array{id: string, sha256: string}>> $linked */
    private function link(string $submissionId, array $linked): void
    {
        foreach ($linked as $field => $list) {
            foreach ($list as $f) {
                DB::table('form_submission_files')->insert([
                    'submission_id' => $submissionId, 'field_key' => $field, 'file_id' => $f['id'], 'checksum' => $f['sha256'], 'created_at' => now(),
                ]);
            }
        }
    }

    /** @return array<string, list<string>> */
    private function storedFiles(string $submissionId): array
    {
        $out = [];
        foreach (DB::table('form_submission_files')->where('submission_id', $submissionId)->orderBy('id')->get() as $r) {
            $out[$r->field_key][] = (string) $r->file_id;
        }

        return $out;
    }

    /** @param array<string, mixed> $answers */
    private function afterSubmit(string $id, array $answers, int $userId, object $version, int $serviceId): void
    {
        DB::table('form_submission_revisions')->insert([
            'submission_id' => $id, 'revision' => 1, 'changed_by' => $userId,
            'answers' => json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), 'reason' => null, 'created_at' => now(),
        ]);
        $this->audit->record('forms.submission.submitted', [
            'actor_user_id' => $userId, 'submission_id' => $id, 'version_id' => (int) $version->id, 'version_no' => (int) $version->version_no, 'service_id' => $serviceId,
        ]);
    }

    private function mine(string $id, ActingContext $context, bool $lock): object
    {
        $query = DB::table('form_submissions')->where('id', $id);
        $row = Str::isUuid($id) ? ($lock ? $query->lockForUpdate()->first() : $query->first()) : null;
        if ($row === null || ! $this->canTouch($row, $context)) {
            throw new ApiDomainException('submission_not_found', 404, __('api.forms.submission_not_found'));
        }

        return $row;
    }

    /** Defence in depth next to RLS: only the submitter (or a member of the submitting organisation) acts on a submission. */
    private function canTouch(object $row, ActingContext $context): bool
    {
        return (int) $row->submitted_by === (int) $context->user->getKey()
            || ($row->organization_id !== null && $context->organization !== null && (int) $row->organization_id === (int) $context->organization->getKey());
    }

    /** Step 06 (O55): a form attached to a shipment request is editable only while that request is draft or awaiting_customer. */
    private function assertUnlocked(object $row): void
    {
        if ($row->subject_type === 'shipment_request') {
            $status = DB::table('shipment_requests')->where('id', $row->subject_id)->value('status');
            if (! in_array($status, ['draft', 'awaiting_customer'], true)) {
                throw new ApiDomainException('submission_locked', 409, __('api.shipments.submission_locked'));
            }
        }
    }

    private function assertDraft(object $row): void
    {
        if ($row->status !== 'draft') {
            throw new ApiDomainException('submission_not_editable', 409, __('api.forms.submission_not_editable'));
        }
    }

    /** The published version a draft is (re)validated against: the sent number, else the stored one. */
    private function versionFor(object $row, mixed $number): object
    {
        $current = DB::table('form_versions as v')->join('service_form_bindings as b', 'b.form_definition_id', '=', 'v.form_definition_id')
            ->where('b.service_id', $row->service_id)->where('v.status', 'published')->select('v.*')->first();
        if ($current === null) {
            throw new ApiDomainException('form_not_available', 404, __('api.forms.form_not_available'));
        }
        $this->assertCurrent($current, $number);

        return $current;
    }

    private function assertCurrent(object $published, mixed $number): void
    {
        if ($number === null || (int) $number !== (int) $published->version_no) {
            throw new ApiDomainException('form_version_outdated', 409, __('api.forms.form_version_outdated'));
        }
    }

    private function versionNo(int $versionId): int
    {
        return (int) DB::table('form_versions')->where('id', $versionId)->value('version_no');
    }

    private function locale(): string
    {
        return in_array(app()->getLocale(), ['en', 'ar'], true) ? app()->getLocale() : 'en';
    }

    /** @return array<string, mixed> */
    private function present(string $id, bool $maskRestricted): array
    {
        $row = DB::table('form_submissions as s')->join('form_versions as v', 'v.id', '=', 's.form_version_id')
            ->join('form_definitions as d', 'd.id', '=', 'v.form_definition_id')->leftJoin('services as sv', 'sv.id', '=', 's.service_id')
            ->where('s.id', $id)->select('s.*', 'v.version_no', 'd.key as definition_key', 'sv.key as service_key')->first();
        $answers = json_decode((string) $row->answers, true) ?: [];

        if ($maskRestricted) {
            foreach (FormSchema::content((int) $row->form_version_id)['sections'] as $section) {
                foreach ($section['fields'] as $field) {
                    if ($field['sensitivity'] === 'restricted' && array_key_exists($field['key'], $answers)) {
                        $answers[$field['key']] = '***';
                    }
                }
            }
        }

        $files = [];
        foreach (DB::table('form_submission_files as f')->join('stored_files as sf', 'sf.id', '=', 'f.file_id')->where('f.submission_id', $id)->orderBy('f.id')
            ->select('f.field_key', 'sf.id', 'sf.original_name', 'sf.mime', 'sf.size')->get() as $f) {
            $files[$f->field_key][] = ['id' => $f->id, 'original_name' => $f->original_name, 'mime' => $f->mime, 'size' => (int) $f->size];
        }

        return [
            'id' => $row->id,
            'service' => $row->service_key,
            'status' => $row->status,
            'form' => ['definition' => $row->definition_key, 'version' => (int) $row->version_no, 'checksum' => $row->schema_checksum],
            'locale' => $row->locale,
            'answers' => $answers === [] ? new \stdClass() : $answers,
            'files' => $files === [] ? new \stdClass() : $files,
            'revision' => (int) $row->revision,
            'subject' => $row->subject_type === null ? null : ['type' => $row->subject_type, 'id' => $row->subject_id],
            'submitted_at' => $row->submitted_at === null ? null : \Illuminate\Support\Carbon::parse($row->submitted_at)->toIso8601String(),
            'created_at' => \Illuminate\Support\Carbon::parse($row->created_at)->toIso8601String(),
        ];
    }
}
