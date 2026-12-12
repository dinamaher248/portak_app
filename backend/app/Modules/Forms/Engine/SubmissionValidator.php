<?php

declare(strict_types=1);

namespace App\Modules\Forms\Engine;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Server-authoritative validation of answers against ONE exact form version (D5-06).
 *
 * Fields are walked in form order, so a condition (which may only look at EARLIER fields) always sees final values.
 * Answers for fields hidden by a condition are discarded, never stored. Unknown keys are rejected. $strict = false is
 * the draft mode: types, limits and unknown keys are still enforced, "required" and minimum file counts are not.
 */
final class SubmissionValidator
{
    /**
     * @param  array<string, mixed>  $schema  FormSchema::load() / ::content()
     * @param  array<string, mixed>  $answers
     * @param  array<string, list<array{id: string, mime: string, size: int}>>  $files  resolved files by file-field key
     * @return array{answers: array<string, mixed>, files: array<string, list<array{id: string, mime: string, size: int}>>}
     */
    public function validate(array $schema, array $answers, array $files, bool $strict): array
    {
        $errors = [];
        $fields = [];
        $sectionOf = [];
        foreach ($schema['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                $fields[$field['key']] = $field;
                $sectionOf[$field['key']] = $section['key'];
            }
        }

        foreach (array_keys($answers) as $key) {
            if (! is_string($key) || ! isset($fields[$key]) || $fields[$key]['type'] === FieldTypes::FILE) {
                $errors[(string) $key][] = $this->msg('unknown_field');
            }
        }
        foreach (array_keys($files) as $key) {
            if (! isset($fields[$key]) || $fields[$key]['type'] !== FieldTypes::FILE) {
                $errors[(string) $key][] = $this->msg('unknown_field');
            }
        }

        $byTarget = [];
        foreach ($schema['conditions'] as $c) {
            $byTarget[$c['target']][] = $c;
        }

        $effective = []; // visible, normalised answers so far (what conditions see)
        $outFiles = [];
        $sectionVisible = [];

        foreach ($schema['sections'] as $section) {
            $sectionVisible[$section['key']] = $this->visible($byTarget['section:'.$section['key']] ?? [], $effective);
            if (! $sectionVisible[$section['key']]) {
                continue;
            }

            foreach ($section['fields'] as $field) {
                $key = $field['key'];
                $conds = $byTarget['field:'.$key] ?? [];
                if (! $this->visible($conds, $effective)) {
                    continue;
                }

                $required = (bool) $field['required'];
                $require = $this->any($conds, 'require', $effective);
                $optional = $this->any($conds, 'optional', $effective);
                if ($require) {
                    $required = true;
                } elseif ($optional) {
                    $required = false;
                }

                if ($field['type'] === FieldTypes::FILE) {
                    $req = $field['file_requirement'];
                    if (($req['required_when'] ?? null) !== null && Expression::evaluate($req['required_when'], $effective)) {
                        $required = true;
                    }
                    $list = $files[$key] ?? [];
                    $min = max((int) $req['min'], $required ? 1 : 0);
                    if ($strict && count($list) < $min) {
                        $errors[$key][] = $this->msg('files_min', ['min' => $min]);
                    }
                    if (count($list) > (int) $req['max']) {
                        $errors[$key][] = $this->msg('files_max', ['max' => (int) $req['max']]);
                    }
                    foreach ($list as $f) {
                        if (! in_array($f['mime'], $req['mimes'], true)) {
                            $errors[$key][] = $this->msg('file_type');
                        } elseif ($f['size'] > (int) $req['max_size_kb'] * 1024) {
                            $errors[$key][] = $this->msg('file_size', ['max' => (int) $req['max_size_kb']]);
                        }
                    }
                    if ($list !== []) {
                        $outFiles[$key] = $list;
                    }

                    continue;
                }

                $value = $answers[$key] ?? null;
                if ($value === null || $value === '' || $value === []) {
                    if ($required && $strict) {
                        $errors[$key][] = $this->msg('required');
                    }

                    continue;
                }

                [$normalised, $error] = $this->normalise($field, $value);
                if ($error !== null) {
                    $errors[$key][] = $error;

                    continue;
                }
                $effective[$key] = $normalised;
            }
        }

        // Files given for a field that is hidden are silently dropped, like its answer.
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['answers' => $effective, 'files' => $outFiles];
    }

    /** @param list<array<string, mixed>> $conds @param array<string, mixed> $answers */
    private function visible(array $conds, array $answers): bool
    {
        if ($this->any($conds, 'hide', $answers)) {
            return false;
        }
        $show = array_filter($conds, fn ($c) => $c['effect'] === 'show');

        return $show === [] || $this->any($conds, 'show', $answers);
    }

    /** @param list<array<string, mixed>> $conds @param array<string, mixed> $answers */
    private function any(array $conds, string $effect, array $answers): bool
    {
        foreach ($conds as $c) {
            if ($c['effect'] === $effect && Expression::evaluate($c['expression'], $answers)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{0: mixed, 1: ?string} */
    private function normalise(array $field, mixed $value): array
    {
        $rules = (array) ($field['validation'] ?? []);
        $limits = (array) config('portak_forms.limits');

        switch ($field['type']) {
            case FieldTypes::TEXT:
            case FieldTypes::TEXTAREA:
                if (! is_string($value)) {
                    return [null, $this->msg('invalid_type')];
                }
                $v = trim($value);
                $len = mb_strlen($v);
                $max = (int) ($rules['max_length'] ?? ($field['type'] === FieldTypes::TEXT ? $limits['text_max'] : $limits['textarea_max']));
                if ($len > $max) {
                    return [null, $this->msg('too_long', ['max' => $max])];
                }
                if (isset($rules['min_length']) && $len < (int) $rules['min_length']) {
                    return [null, $this->msg('too_short', ['min' => (int) $rules['min_length']])];
                }
                if (isset($rules['pattern']) && ! $this->matches((string) $rules['pattern'], $v)) {
                    return [null, $this->msg('pattern')];
                }

                return [$v, null];
            case FieldTypes::EMAIL:
                $v = is_string($value) ? mb_strtolower(trim($value)) : '';

                return $v !== '' && mb_strlen($v) <= 254 && filter_var($v, FILTER_VALIDATE_EMAIL) !== false ? [$v, null] : [null, $this->msg('email')];
            case FieldTypes::PHONE:
                $v = is_string($value) ? trim($value) : '';

                return preg_match('/^\+[1-9]\d{6,14}$/', $v) === 1 ? [$v, null] : [null, $this->msg('phone')];
            case FieldTypes::NUMBER:
                return $this->number($rules, $value);
            case FieldTypes::DATE:
                return $this->date($rules, $value);
            case FieldTypes::BOOLEAN:
                return is_bool($value) ? [$value, null] : [null, $this->msg('invalid_type')];
            case FieldTypes::SELECT:
                return is_string($value) && $this->active($field, $value) ? [$value, null] : [null, $this->msg('option')];
            case FieldTypes::MULTI_SELECT:
                if (! is_array($value) || ! array_is_list($value)) {
                    return [null, $this->msg('invalid_type')];
                }
                foreach ($value as $item) {
                    if (! is_string($item) || ! $this->active($field, $item)) {
                        return [null, $this->msg('option')];
                    }
                }
                $value = array_values(array_unique($value));
                if (isset($rules['min_items']) && count($value) < (int) $rules['min_items']) {
                    return [null, $this->msg('too_few', ['min' => (int) $rules['min_items']])];
                }
                if (isset($rules['max_items']) && count($value) > (int) $rules['max_items']) {
                    return [null, $this->msg('too_many', ['max' => (int) $rules['max_items']])];
                }

                return [$value, null];
            case FieldTypes::COUNTRY:
                $v = is_string($value) ? strtoupper(trim($value)) : '';

                return $v !== '' && DB::table('countries')->where('code', $v)->where('is_active', true)->exists() ? [$v, null] : [null, $this->msg('country')];
            case FieldTypes::CURRENCY:
                $v = is_string($value) ? strtoupper(trim($value)) : '';

                return $v !== '' && DB::table('currencies')->where('code', $v)->where('is_active', true)->exists() ? [$v, null] : [null, $this->msg('currency')];
        }

        return [null, $this->msg('invalid_type')];
    }

    private function active(array $field, string $value): bool
    {
        foreach ($field['options'] as $o) {
            if ($o['value'] === $value && $o['active']) {
                return true;
            }
        }

        return false;
    }

    /** @return array{0: mixed, 1: ?string} */
    private function number(array $rules, mixed $value): array
    {
        if (is_string($value) && preg_match('/^-?\d{1,15}(\.\d{1,8})?$/', trim($value)) === 1) {
            $value = trim($value);
            $str = $value;
        } elseif (is_int($value) || (is_float($value) && is_finite($value))) {
            $str = is_int($value) ? (string) $value : rtrim(rtrim(sprintf('%.8F', $value), '0'), '.');
        } else {
            return [null, $this->msg('number')];
        }
        $decimals = str_contains($str, '.') ? strlen(substr($str, strpos($str, '.') + 1)) : 0;
        if (isset($rules['decimals']) && $decimals > (int) $rules['decimals']) {
            return [null, $this->msg('decimals', ['max' => (int) $rules['decimals']])];
        }
        $n = $decimals === 0 ? (int) $str : (float) $str;
        if (isset($rules['min']) && $n < $rules['min']) {
            return [null, $this->msg('min', ['min' => $rules['min']])];
        }
        if (isset($rules['max']) && $n > $rules['max']) {
            return [null, $this->msg('max', ['max' => $rules['max']])];
        }

        return [$n, null];
    }

    /** @return array{0: mixed, 1: ?string} */
    private function date(array $rules, mixed $value): array
    {
        if (! is_string($value) || ! self::isDate(trim($value))) {
            return [null, $this->msg('date')];
        }
        $v = trim($value);
        $bound = fn ($b): string => $b === 'today' ? now()->toDateString() : (string) $b;
        if (isset($rules['min']) && $v < $bound($rules['min'])) {
            return [null, $this->msg('date_min', ['min' => $bound($rules['min'])])];
        }
        if (isset($rules['max']) && $v > $bound($rules['max'])) {
            return [null, $this->msg('date_max', ['max' => $bound($rules['max'])])];
        }

        return [$v, null];
    }

    public static function isDate(string $value): bool
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();

        return $d !== false && $d->format('Y-m-d') === $value && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
    }

    /** True when $pattern compiles. The delimiter is fixed (~) and added here, never supplied by the author. */
    public static function compilePattern(string $pattern): bool
    {
        return @preg_match(self::delimited($pattern), '') !== false;
    }

    private function matches(string $pattern, string $value): bool
    {
        // Fail closed: a backtracking error counts as "does not match".
        return @preg_match(self::delimited($pattern), $value) === 1;
    }

    private static function delimited(string $pattern): string
    {
        return '~'.str_replace('~', '\~', $pattern).'~u';
    }

    /** @param array<string, scalar> $replace */
    private function msg(string $code, array $replace = []): string
    {
        return (string) __('forms.errors.'.$code, $replace);
    }
}
