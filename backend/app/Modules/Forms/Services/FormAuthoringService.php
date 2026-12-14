<?php

declare(strict_types=1);

namespace App\Modules\Forms\Services;

use App\Modules\Forms\Engine\DraftValidator;
use App\Modules\Forms\Engine\FormSchema;
use App\Modules\Forms\Engine\SubmissionValidator;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Staff authoring of form definitions (D5-04, D5-05). Drafts are editable; publishing freezes a version for good
 * (database triggers on PostgreSQL, this service everywhere) and archives the previously published one.
 * Every authority-relevant change is audited as a CRITICAL event: if it cannot be recorded it does not happen.
 */
final class FormAuthoringService
{
    public function __construct(private readonly DraftValidator $validator, private readonly AuditRecorder $audit)
    {
    }

    /**
     * @param  array{key: string, name: array<string, string>}  $data
     * @param  array<string, mixed>|null  $content
     * @return array{definition_id: int, version_id: int}
     */
    public function createDefinition(array $data, ?array $content, ?int $actorId): array
    {
        if ($content !== null) {
            $this->assertValid($content);
        }

        return DB::transaction(function () use ($data, $content, $actorId): array {
            if (DB::table('form_definitions')->where('key', $data['key'])->exists()) {
                throw new ApiDomainException('form_definition_exists', 409, __('api.forms.form_definition_exists'));
            }
            $definitionId = (int) DB::table('form_definitions')->insertGetId([
                'key' => $data['key'], 'name' => json_encode($data['name'], JSON_UNESCAPED_UNICODE), 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $versionId = $this->insertVersion($definitionId, 1, $actorId);
            if ($content !== null) {
                $this->store($versionId, $content);
            }
            if ($actorId !== null) { // null = system seeding (CatalogueSeeder), which is not an authority action
                $this->audit->record('forms.definition.created', ['actor_user_id' => $actorId, 'definition_id' => $definitionId, 'version_id' => $versionId]);
            }

            return ['definition_id' => $definitionId, 'version_id' => $versionId];
        });
    }

    /** A new draft that starts as a copy of the latest version (any status). */
    public function newDraft(int $definitionId, int $actorId): int
    {
        return DB::transaction(function () use ($definitionId, $actorId): int {
            $definition = DB::table('form_definitions')->where('id', $definitionId)->lockForUpdate()->first();
            if ($definition === null) {
                throw new ApiDomainException('form_not_found', 404, __('api.forms.form_not_found'));
            }
            if (DB::table('form_versions')->where('form_definition_id', $definitionId)->where('status', 'draft')->exists()) {
                throw new ApiDomainException('form_draft_exists', 409, __('api.forms.form_draft_exists'));
            }
            $latest = DB::table('form_versions')->where('form_definition_id', $definitionId)->orderByDesc('version_no')->first();
            $versionId = $this->insertVersion($definitionId, ((int) ($latest->version_no ?? 0)) + 1, $actorId);
            if ($latest !== null) {
                $this->store($versionId, $this->plain(FormSchema::content((int) $latest->id)));
            }
            $this->audit->record('forms.version.drafted', ['actor_user_id' => $actorId, 'definition_id' => $definitionId, 'version_id' => $versionId]);

            return $versionId;
        });
    }

    /** @param array<string, mixed> $content */
    public function replaceDraft(int $versionId, array $content, int $actorId): void
    {
        $this->assertValid($content);

        DB::transaction(function () use ($versionId, $content, $actorId): void {
            $this->lockDraft($versionId);
            $this->clear($versionId);
            $this->store($versionId, $content);
            DB::table('form_versions')->where('id', $versionId)->update(['updated_at' => now()]);
            $this->audit->record('forms.version.edited', ['actor_user_id' => $actorId, 'version_id' => $versionId]);
        });
    }

    public function discardDraft(int $versionId, int $actorId): void
    {
        DB::transaction(function () use ($versionId, $actorId): void {
            $this->lockDraft($versionId);
            DB::table('form_versions')->where('id', $versionId)->delete(); // children cascade
            $this->audit->record('forms.version.discarded', ['actor_user_id' => $actorId, 'version_id' => $versionId]);
        });
    }

    /** @return array{version_id: int, version_no: int, checksum: string} */
    public function publish(int $versionId, int $actorId): array
    {
        return DB::transaction(function () use ($versionId, $actorId): array {
            $version = $this->lockDraft($versionId);
            // Serialise publishers of the same definition.
            DB::table('form_definitions')->where('id', $version->form_definition_id)->lockForUpdate()->first();

            $errors = $this->validator->validate($this->plain(FormSchema::content($versionId)));
            if ($errors !== []) {
                throw ValidationException::withMessages($this->messages($errors));
            }

            $checksum = FormSchema::checksum(FormSchema::content($versionId));
            DB::table('form_versions')->where('form_definition_id', $version->form_definition_id)->where('status', 'published')
                ->update(['status' => 'archived', 'updated_at' => now()]);
            DB::table('form_versions')->where('id', $versionId)->update([
                'status' => 'published', 'schema_checksum' => $checksum, 'published_at' => now(), 'published_by' => $actorId, 'updated_at' => now(),
            ]);
            $this->audit->record('forms.version.published', [
                'actor_user_id' => $actorId, 'definition_id' => (int) $version->form_definition_id, 'version_id' => $versionId, 'version_no' => (int) $version->version_no,
            ]);

            return ['version_id' => $versionId, 'version_no' => (int) $version->version_no, 'checksum' => $checksum];
        });
    }

    public function archive(int $versionId, int $actorId): void
    {
        DB::transaction(function () use ($versionId, $actorId): void {
            $version = DB::table('form_versions')->where('id', $versionId)->lockForUpdate()->first();
            if ($version === null) {
                throw new ApiDomainException('form_not_found', 404, __('api.forms.form_not_found'));
            }
            if ($version->status !== 'published') {
                throw new ApiDomainException('form_version_immutable', 409, __('api.forms.form_version_immutable'));
            }
            DB::table('form_versions')->where('id', $versionId)->update(['status' => 'archived', 'updated_at' => now()]);
            $this->audit->record('forms.version.archived', ['actor_user_id' => $actorId, 'version_id' => $versionId, 'version_no' => (int) $version->version_no]);
        });
    }

    /**
     * Dry run of sample answers against any version.
     *
     * @param  array<string, mixed>  $answers
     * @param  array<string, list<array{id: string, mime: string, size: int}>>  $files
     * @return array<string, mixed> the normalised answers
     */
    public function preview(int $versionId, array $answers, array $files, bool $strict): array
    {
        if (! DB::table('form_versions')->where('id', $versionId)->exists()) {
            throw new ApiDomainException('form_not_found', 404, __('api.forms.form_not_found'));
        }

        return (new SubmissionValidator())->validate(FormSchema::content($versionId), $answers, $files, $strict)['answers'];
    }

    // ------------------------------------------------------------------ internals

    /** @param array<string, mixed> $content */
    private function assertValid(array $content): void
    {
        $errors = $this->validator->validate($content);
        if ($errors !== []) {
            throw ValidationException::withMessages($this->messages($errors));
        }
    }

    /** @param array<string, list<string>> $errors @return array<string, list<string>> */
    private function messages(array $errors): array
    {
        $out = [];
        foreach ($errors as $path => $codes) {
            foreach ($codes as $code) {
                $out[$path][] = $code; // stable machine codes: the staff dashboard maps them to text
            }
        }

        return $out;
    }

    private function lockDraft(int $versionId): object
    {
        $version = DB::table('form_versions')->where('id', $versionId)->lockForUpdate()->first();
        if ($version === null) {
            throw new ApiDomainException('form_not_found', 404, __('api.forms.form_not_found'));
        }
        if ($version->status !== 'draft') {
            throw new ApiDomainException('form_version_immutable', 409, __('api.forms.form_version_immutable'));
        }

        return $version;
    }

    private function insertVersion(int $definitionId, int $no, ?int $actorId): int
    {
        return (int) DB::table('form_versions')->insertGetId([
            'form_definition_id' => $definitionId, 'version_no' => $no, 'status' => 'draft', 'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function clear(int $versionId): void
    {
        DB::table('form_conditions')->where('form_version_id', $versionId)->delete();
        DB::table('form_sections')->where('form_version_id', $versionId)->delete(); // fields, options, requirements cascade
    }

    /** @param array<string, mixed> $content */
    private function store(int $versionId, array $content): void
    {
        $j = fn (mixed $v): ?string => $v === null ? null : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

        foreach (array_values($content['sections']) as $si => $section) {
            $sectionId = DB::table('form_sections')->insertGetId([
                'form_version_id' => $versionId, 'key' => $section['key'], 'title' => $j($section['title']), 'sort' => $si,
            ]);
            foreach (array_values($section['fields'] ?? []) as $fi => $field) {
                $fieldId = DB::table('form_fields')->insertGetId([
                    'form_version_id' => $versionId, 'section_id' => $sectionId, 'key' => $field['key'], 'type' => $field['type'],
                    'label' => $j($field['label']), 'help' => $j($field['help'] ?? null), 'required' => (bool) ($field['required'] ?? false), 'sort' => $fi,
                    'validation' => ($field['validation'] ?? []) === [] ? null : $j($field['validation']),
                    'default_value' => $j($field['default'] ?? null), 'sensitivity' => $field['sensitivity'] ?? 'normal',
                ]);
                foreach (array_values($field['options'] ?? []) as $oi => $option) {
                    DB::table('form_field_options')->insert([
                        'field_id' => $fieldId, 'value' => $option['value'], 'label' => $j($option['label']), 'sort' => $oi, 'active' => (bool) ($option['active'] ?? true),
                    ]);
                }
                if (($field['file_requirement'] ?? null) !== null) {
                    $r = $field['file_requirement'];
                    DB::table('form_file_requirements')->insert([
                        'field_id' => $fieldId, 'document_type' => $r['document_type'], 'min_files' => $r['min'] ?? 0, 'max_files' => $r['max'] ?? 1,
                        'max_size_kb' => $r['max_size_kb'] ?? (int) config('portak_forms.file.max_size_kb'), 'mimes' => $j($r['mimes']), 'required_when' => $j($r['required_when'] ?? null),
                    ]);
                }
            }
        }
        foreach (array_values($content['conditions'] ?? []) as $ci => $c) {
            DB::table('form_conditions')->insert([
                'form_version_id' => $versionId, 'target' => $c['target'], 'effect' => $c['effect'], 'expression' => $j($c['expression']), 'sort' => $ci,
            ]);
        }
    }

    /** Round-trips stdClass placeholders into plain arrays so the content can be validated/stored again. */
    private function plain(array $content): array
    {
        return json_decode((string) json_encode($content), true);
    }
}
