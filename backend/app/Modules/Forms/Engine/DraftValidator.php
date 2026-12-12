<?php

declare(strict_types=1);

namespace App\Modules\Forms\Engine;

/**
 * Structural validation of an authoring payload (the whole content of one DRAFT version).
 * Returns errors as path => list of codes; an empty array means the payload can be stored and, later, published.
 */
final class DraftValidator
{
    private const KEY = '/^[a-z][a-z0-9_]{0,59}$/';

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, list<string>>
     */
    public function validate(array $payload): array
    {
        $errors = [];
        $limits = (array) config('portak_forms.limits');
        $add = function (string $path, string $code) use (&$errors): void {
            $errors[$path][] = $code;
        };

        $sections = $payload['sections'] ?? null;
        if (! is_array($sections) || ! array_is_list($sections) || $sections === []) {
            return ['sections' => ['sections_required']];
        }
        if (count($sections) > $limits['sections']) {
            return ['sections' => ['too_many_sections']];
        }

        $fieldPos = [];   // field key => position
        $sectionPos = []; // section key => position of its first field (or the section itself)
        $fieldTypes = [];
        $sectionKeys = [];
        $pos = 0;
        $totalFields = 0;

        foreach ($sections as $si => $section) {
            $sp = "sections.{$si}";
            if (! is_array($section)) {
                $add($sp, 'invalid');

                continue;
            }
            $sk = $section['key'] ?? null;
            if (! is_string($sk) || preg_match(self::KEY, $sk) !== 1) {
                $add("{$sp}.key", 'key_invalid');
            } elseif (isset($sectionKeys[$sk])) {
                $add("{$sp}.key", 'key_duplicate');
            } else {
                $sectionKeys[$sk] = true;
                $sectionPos[$sk] = $pos;
            }
            $this->i18n($section['title'] ?? null, "{$sp}.title", true, $add);

            $fields = $section['fields'] ?? [];
            if (! is_array($fields) || ! array_is_list($fields)) {
                $add("{$sp}.fields", 'invalid');

                continue;
            }
            foreach ($fields as $fi => $field) {
                $fp = "{$sp}.fields.{$fi}";
                $totalFields++;
                if (! is_array($field)) {
                    $add($fp, 'invalid');

                    continue;
                }
                $pos++;
                $key = $field['key'] ?? null;
                if (! is_string($key) || preg_match(self::KEY, $key) !== 1) {
                    $add("{$fp}.key", 'key_invalid');
                } elseif (isset($fieldPos[$key])) {
                    $add("{$fp}.key", 'key_duplicate');
                } else {
                    $fieldPos[$key] = $pos;
                }
                $type = $field['type'] ?? null;
                if (! is_string($type) || ! in_array($type, FieldTypes::ALL, true)) {
                    $add("{$fp}.type", 'type_invalid');
                    $type = null;
                } elseif (is_string($key)) {
                    $fieldTypes[$key] = $type;
                }
                $this->i18n($field['label'] ?? null, "{$fp}.label", true, $add);
                $this->i18n($field['help'] ?? null, "{$fp}.help", false, $add);
                if (isset($field['required']) && ! is_bool($field['required'])) {
                    $add("{$fp}.required", 'invalid');
                }
                if (isset($field['sensitivity']) && ! in_array($field['sensitivity'], ['normal', 'restricted'], true)) {
                    $add("{$fp}.sensitivity", 'invalid');
                }
                if ($type !== null) {
                    $this->rules($type, $field['validation'] ?? null, "{$fp}.validation", $add);
                    $this->options($type, $field['options'] ?? null, "{$fp}.options", $add, $limits['options']);
                    $this->fileRequirement($type, $field['file_requirement'] ?? null, "{$fp}.file_requirement", $add, $fieldPos);
                    if (array_key_exists('default', $field) && $field['default'] !== null && ! is_scalar($field['default']) && ! (is_array($field['default']) && array_is_list($field['default']))) {
                        $add("{$fp}.default", 'invalid');
                    }
                }
            }
            if ($fields === []) {
                // A section with no fields still occupies a position for forward-reference checks.
                $pos++;
            }
        }
        if ($totalFields === 0) {
            $add('sections', 'fields_required');
        }
        if ($totalFields > $limits['fields']) {
            $add('sections', 'too_many_fields');
        }

        $conditions = $payload['conditions'] ?? [];
        if (! is_array($conditions) || ! array_is_list($conditions) || count($conditions) > $limits['conditions']) {
            $add('conditions', 'invalid');

            return $errors;
        }
        foreach ($conditions as $ci => $c) {
            $cp = "conditions.{$ci}";
            if (! is_array($c)) {
                $add($cp, 'invalid');

                continue;
            }
            $target = $c['target'] ?? null;
            $effect = $c['effect'] ?? null;
            $targetPos = null;
            if (! is_string($target) || preg_match('/^(field|section):([a-z][a-z0-9_]{0,59})$/', $target, $m) !== 1) {
                $add("{$cp}.target", 'target_invalid');
            } elseif ($m[1] === 'field' && isset($fieldPos[$m[2]])) {
                $targetPos = $fieldPos[$m[2]];
            } elseif ($m[1] === 'section' && isset($sectionPos[$m[2]])) {
                $targetPos = $sectionPos[$m[2]] + 1; // a section is positioned just before its first field
                if (in_array($effect, ['require', 'optional'], true)) {
                    $add("{$cp}.effect", 'effect_not_for_section');
                }
            } else {
                $add("{$cp}.target", 'target_unknown');
            }
            if (! in_array($effect, ['show', 'hide', 'require', 'optional'], true)) {
                $add("{$cp}.effect", 'effect_invalid');
            }
            $this->expression($c['expression'] ?? null, "{$cp}.expression", $add, $fieldPos, $targetPos, is_string($target) ? $target : '');
        }

        return $errors;
    }

    /**
     * @param  callable(string, string): void  $add
     * @param  array<string, int>  $fieldPos
     */
    public function expression(mixed $expression, string $path, callable $add, array $fieldPos, ?int $beforePos, string $self = ''): void
    {
        $refs = [];
        $count = 0;
        $error = Expression::check($expression, $refs, $count);
        if ($error !== null) {
            $add($path, $error);

            return;
        }
        foreach ($refs as $ref) {
            if (! isset($fieldPos[$ref])) {
                $add($path, 'reference_unknown');
            } elseif ($beforePos !== null && $fieldPos[$ref] >= $beforePos) {
                // D5-06: a condition may only look at answers that come EARLIER in the form, so one ordered pass
                // evaluates visibility exactly (no cycles, no self reference).
                $add($path, 'reference_not_earlier');
            }
        }
    }

    /** @param callable(string, string): void $add */
    private function i18n(mixed $value, string $path, bool $required, callable $add): void
    {
        if ($value === null) {
            if ($required) {
                $add($path, 'required');
            }

            return;
        }
        if (! is_array($value) || array_diff(array_keys($value), ['en', 'ar']) !== []) {
            $add($path, 'i18n_invalid');

            return;
        }
        foreach (['en', 'ar'] as $lang) {
            $text = $value[$lang] ?? null;
            if ($required && (! is_string($text) || trim($text) === '')) {
                $add($path, 'i18n_missing_'.$lang);
            } elseif ($text !== null && (! is_string($text) || mb_strlen($text) > 500)) {
                $add($path, 'i18n_invalid');
            }
        }
    }

    /** @param callable(string, string): void $add */
    private function rules(string $type, mixed $rules, string $path, callable $add): void
    {
        if ($rules === null || $rules === []) {
            return;
        }
        if (! is_array($rules) || array_is_list($rules)) {
            $add($path, 'invalid');

            return;
        }
        $allowed = FieldTypes::RULES[$type] ?? [];
        foreach ($rules as $name => $value) {
            if (! in_array($name, $allowed, true)) {
                $add("{$path}.{$name}", 'rule_not_allowed');

                continue;
            }
            $ok = match ($name) {
                'min_length', 'max_length', 'min_items', 'max_items' => is_int($value) && $value >= 0 && $value <= 5000,
                'decimals' => is_int($value) && $value >= 0 && $value <= 6,
                'min', 'max' => $type === FieldTypes::DATE ? $this->dateRule($value) : (is_int($value) || is_float($value)),
                'pattern' => is_string($value) && strlen($value) <= 200 && SubmissionValidator::compilePattern($value),
                default => false,
            };
            if (! $ok) {
                $add("{$path}.{$name}", 'rule_invalid');
            }
        }
        foreach ([['min_length', 'max_length'], ['min_items', 'max_items'], ['min', 'max']] as [$lo, $hi]) {
            if (isset($rules[$lo], $rules[$hi]) && is_numeric($rules[$lo]) && is_numeric($rules[$hi]) && $rules[$lo] > $rules[$hi]) {
                $add($path, 'rule_range_invalid');
            }
        }
    }

    private function dateRule(mixed $value): bool
    {
        return $value === 'today' || (is_string($value) && SubmissionValidator::isDate($value));
    }

    /** @param callable(string, string): void $add */
    private function options(string $type, mixed $options, string $path, callable $add, int $max): void
    {
        if (! FieldTypes::hasOptions($type)) {
            if ($options !== null && $options !== []) {
                $add($path, 'options_not_allowed');
            }

            return;
        }
        if (! is_array($options) || ! array_is_list($options) || $options === []) {
            $add($path, 'options_required');

            return;
        }
        if (count($options) > $max) {
            $add($path, 'too_many_options');

            return;
        }
        $seen = [];
        foreach ($options as $i => $o) {
            $value = is_array($o) ? ($o['value'] ?? null) : null;
            if (! is_string($value) || preg_match('/^[A-Za-z0-9_.\-]{1,100}$/', $value) !== 1) {
                $add("{$path}.{$i}.value", 'option_value_invalid');
            } elseif (isset($seen[$value])) {
                $add("{$path}.{$i}.value", 'option_duplicate');
            } else {
                $seen[$value] = true;
            }
            $this->i18n(is_array($o) ? ($o['label'] ?? null) : null, "{$path}.{$i}.label", true, $add);
            if (is_array($o) && isset($o['active']) && ! is_bool($o['active'])) {
                $add("{$path}.{$i}.active", 'invalid');
            }
        }
    }

    /**
     * @param  callable(string, string): void  $add
     * @param  array<string, int>  $fieldPos
     */
    private function fileRequirement(string $type, mixed $req, string $path, callable $add, array $fieldPos): void
    {
        if ($type !== FieldTypes::FILE) {
            if ($req !== null) {
                $add($path, 'file_requirement_not_allowed');
            }

            return;
        }
        if (! is_array($req)) {
            $add($path, 'file_requirement_required');

            return;
        }
        $cfg = (array) config('portak_forms.file');
        $docType = $req['document_type'] ?? null;
        if (! is_string($docType) || preg_match('/^[a-z][a-z0-9_]{1,59}$/', $docType) !== 1) {
            $add("{$path}.document_type", 'invalid');
        }
        $min = $req['min'] ?? 0;
        $max = $req['max'] ?? 1;
        $limit = (int) config('portak_forms.limits.files_per_field');
        if (! is_int($min) || ! is_int($max) || $min < 0 || $max < 1 || $max > $limit || $min > $max) {
            $add($path, 'file_count_invalid');
        }
        $size = $req['max_size_kb'] ?? $cfg['max_size_kb'];
        if (! is_int($size) || $size < 1 || $size > $cfg['max_size_kb']) {
            $add("{$path}.max_size_kb", 'invalid');
        }
        $mimes = $req['mimes'] ?? null;
        if (! is_array($mimes) || ! array_is_list($mimes) || $mimes === [] || array_diff($mimes, $cfg['mimes']) !== []) {
            $add("{$path}.mimes", 'mimes_invalid');
        }
        if (isset($req['required_when'])) {
            $this->expression($req['required_when'], "{$path}.required_when", $add, $fieldPos, PHP_INT_MAX);
        }
    }
}
