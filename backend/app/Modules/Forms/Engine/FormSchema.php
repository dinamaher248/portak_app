<?php

declare(strict_types=1);

namespace App\Modules\Forms\Engine;

use Illuminate\Support\Facades\DB;

/**
 * The canonical, renderable content of ONE form version: sections, fields, options, conditions, file requirements.
 * The same array is what the client renders, what the validator checks and what the checksum covers.
 */
final class FormSchema
{
    /** @return array{sections: list<array<string, mixed>>, conditions: list<array<string, mixed>>} */
    public static function content(int $versionId): array
    {
        $sections = DB::table('form_sections')->where('form_version_id', $versionId)->orderBy('sort')->orderBy('id')->get();
        $fields = DB::table('form_fields')->where('form_version_id', $versionId)->orderBy('sort')->orderBy('id')->get();
        $fieldIds = $fields->pluck('id')->all();
        $options = $fieldIds === [] ? collect() : DB::table('form_field_options')->whereIn('field_id', $fieldIds)->orderBy('sort')->orderBy('id')->get()->groupBy('field_id');
        $files = $fieldIds === [] ? collect() : DB::table('form_file_requirements')->whereIn('field_id', $fieldIds)->get()->keyBy('field_id');
        $fieldsBySection = $fields->groupBy('section_id');

        $out = [];
        foreach ($sections as $section) {
            $list = [];
            foreach ($fieldsBySection->get($section->id, collect()) as $f) {
                $req = $files->get($f->id);
                $list[] = [
                    'key' => $f->key,
                    'type' => $f->type,
                    'label' => self::json($f->label),
                    'help' => self::json($f->help),
                    'required' => (bool) $f->required,
                    'validation' => self::json($f->validation) ?? new \stdClass(),
                    'default' => self::json($f->default_value),
                    'sensitivity' => $f->sensitivity,
                    'options' => $options->get($f->id, collect())->map(fn ($o): array => [
                        'value' => $o->value, 'label' => self::json($o->label), 'active' => (bool) $o->active,
                    ])->values()->all(),
                    'file_requirement' => $req === null ? null : [
                        'document_type' => $req->document_type,
                        'min' => (int) $req->min_files,
                        'max' => (int) $req->max_files,
                        'max_size_kb' => (int) $req->max_size_kb,
                        'mimes' => self::json($req->mimes),
                        'required_when' => self::json($req->required_when),
                    ],
                ];
            }
            $out[] = ['key' => $section->key, 'title' => self::json($section->title), 'fields' => $list];
        }

        $conditions = DB::table('form_conditions')->where('form_version_id', $versionId)->orderBy('sort')->orderBy('id')->get()
            ->map(fn ($c): array => ['target' => $c->target, 'effect' => $c->effect, 'expression' => self::json($c->expression)])->values()->all();

        return ['sections' => $out, 'conditions' => $conditions];
    }

    /** @return array<string, mixed> the content plus the version header */
    public static function load(int $versionId): array
    {
        $v = DB::table('form_versions')->where('id', $versionId)->first();
        $definition = DB::table('form_definitions')->where('id', $v->form_definition_id)->value('key');

        return [
            'definition' => $definition,
            'version' => (int) $v->version_no,
            'status' => $v->status,
            'checksum' => $v->schema_checksum,
        ] + self::content($versionId);
    }

    /** @param array{sections: list<array<string, mixed>>, conditions: list<array<string, mixed>>} $content */
    public static function checksum(array $content): string
    {
        return 'sha256:'.hash('sha256', (string) json_encode(self::canonical($content), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    /** Key-sorted recursively; lists keep their order (order is meaningful: sort, options, conditions). */
    private static function canonical(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $value = (array) $value;
        }
        if (! is_array($value)) {
            return $value;
        }
        $value = array_map(fn ($v) => self::canonical($v), $value);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value === [] ? new \stdClass() : $value;
    }

    private static function json(mixed $value): mixed
    {
        return is_string($value) ? json_decode($value, true) : $value;
    }
}
