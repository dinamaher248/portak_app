<?php

declare(strict_types=1);

namespace Tests\Feature\Forms;

use App\Modules\Forms\Engine\SubmissionValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\BuildsForms;
use Tests\TestCase;

/** Step 05 / D5-06: server-authoritative validation against one exact version (golden cases). */
final class SubmissionValidatorTest extends TestCase
{
    use BuildsForms;
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function schema(?array $content = null): array
    {
        $content ??= $this->formContent();
        // The shape FormSchema::content() returns: defaults filled in.
        foreach ($content['sections'] as &$section) {
            foreach ($section['fields'] as &$f) {
                $f += ['required' => false, 'help' => null, 'validation' => [], 'default' => null, 'sensitivity' => 'normal', 'options' => [], 'file_requirement' => null];
                foreach ($f['options'] as &$o) {
                    $o += ['active' => true];
                }
                if ($f['file_requirement'] !== null) {
                    $f['file_requirement'] += ['required_when' => null];
                }
            }
        }

        return $content;
    }

    /** @param array<string, mixed> $answers @param array<string, list<array<string, mixed>>> $files */
    private function check(array $answers, array $files = [], bool $strict = true, ?array $content = null): array
    {
        return (new SubmissionValidator())->validate($this->schema($content), $answers, $files, $strict);
    }

    /** @return array<string, list<string>> */
    private function errors(array $answers, array $files = [], bool $strict = true, ?array $content = null): array
    {
        try {
            $this->check($answers, $files, $strict, $content);
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('expected a validation error');
    }

    private function png(int $size = 10): array
    {
        return ['id' => 'f', 'mime' => 'image/png', 'size' => $size];
    }

    public function test_a_valid_submission_is_normalised(): void
    {
        $out = $this->check(['name' => '  Acme  ', 'kind' => 'a', 'qty' => '12.5', 'note' => 'ignored: section hidden once qty is filled']);

        $this->assertSame(['name' => 'Acme', 'kind' => 'a', 'qty' => 12.5], $out['answers']);
    }

    public function test_required_fields_are_enforced_in_strict_mode_only(): void
    {
        $errors = $this->errors([]);
        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('kind', $errors);
        $this->assertArrayHasKey('note', $errors);
        $this->assertArrayNotHasKey('qty', $errors);

        $this->assertSame([], $this->check([], [], false)['answers'], 'drafts may be incomplete');
    }

    public function test_drafts_still_reject_wrong_types_and_unknown_keys(): void
    {
        $this->assertArrayHasKey('qty', $this->errors(['qty' => 'abc'], [], false));
        $this->assertArrayHasKey('nope', $this->errors(['nope' => 'x'], [], false));
    }

    public function test_unknown_keys_and_file_keys_in_answers_are_rejected(): void
    {
        $e = $this->errors(['name' => 'A', 'kind' => 'a', 'note' => 'n', 'attach' => 'x', 'ghost' => 1]);
        $this->assertArrayHasKey('attach', $e);
        $this->assertArrayHasKey('ghost', $e);
        $this->assertArrayHasKey('name', $this->errors(['name' => 'A'], ['name' => [$this->png()]], false), 'files for a non-file field');
    }

    public function test_show_and_require_conditions_follow_the_answers(): void
    {
        $base = ['name' => 'A', 'note' => 'n'];

        // kind = a: `detail` is hidden, so a value sent for it is discarded and nothing is required.
        $out = $this->check($base + ['kind' => 'a', 'detail' => 'stale']);
        $this->assertArrayNotHasKey('detail', $out['answers']);

        // kind = b: `detail` becomes visible and required.
        $this->assertArrayHasKey('detail', $this->errors($base + ['kind' => 'b']));
        $this->assertSame('why', $this->check($base + ['kind' => 'b', 'detail' => 'why'])['answers']['detail']);
    }

    public function test_a_hidden_section_drops_its_fields_and_requirements(): void
    {
        $out = $this->check(['name' => 'A', 'kind' => 'a', 'qty' => 5]); // `note` (required) lives in section `extra`, hidden when qty is filled
        $this->assertArrayNotHasKey('note', $out['answers']);

        $this->assertArrayHasKey('note', $this->errors(['name' => 'A', 'kind' => 'a']));
    }

    public function test_a_value_that_is_hidden_does_not_feed_other_conditions(): void
    {
        // Visibility is evaluated in form order on FINAL values: a hidden answer counts as absent.
        $content = $this->formContent();
        $content['conditions'][] = ['target' => 'field:tax_id', 'effect' => 'show', 'expression' => ['op' => 'filled', 'left' => ['field' => 'detail']]];
        $out = $this->check(['name' => 'A', 'kind' => 'a', 'note' => 'n', 'detail' => 'stale', 'tax_id' => 'T1'], [], true, $content);

        $this->assertArrayNotHasKey('detail', $out['answers']);
        $this->assertArrayNotHasKey('tax_id', $out['answers']);
    }

    public function test_optional_effect_relaxes_a_static_requirement_but_require_wins(): void
    {
        $content = $this->formContent();
        $content['conditions'][] = ['target' => 'field:name', 'effect' => 'optional', 'expression' => ['op' => 'filled', 'left' => ['field' => 'kind']]];
        // `name` is positioned before `kind`: a condition may only look at EARLIER fields, so move the target to `note`.
        $content['conditions'][3] = ['target' => 'field:note', 'effect' => 'optional', 'expression' => ['op' => 'eq', 'left' => ['field' => 'kind'], 'right' => 'a']];
        array_pop($content['conditions']);

        $this->assertSame(['name' => 'A', 'kind' => 'a'], $this->check(['name' => 'A', 'kind' => 'a'], [], true, $content)['answers']);

        $content['conditions'][] = ['target' => 'field:note', 'effect' => 'require', 'expression' => ['op' => 'eq', 'left' => ['field' => 'kind'], 'right' => 'a']];
        $this->assertArrayHasKey('note', $this->errors(['name' => 'A', 'kind' => 'a'], [], true, $content));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string}> */
    public static function badValues(): iterable
    {
        yield 'text too long' => [['name' => str_repeat('x', 21)], 'name'];
        yield 'text wrong type' => [['name' => ['x']], 'name'];
        yield 'select unknown option' => [['kind' => 'zzz'], 'kind'];
        yield 'select inactive option' => [['kind' => 'old'], 'kind'];
        yield 'number below min' => [['qty' => 0], 'qty'];
        yield 'number above max' => [['qty' => 101], 'qty'];
        yield 'number too many decimals' => [['qty' => '1.25'], 'qty'];
        yield 'number not numeric' => [['qty' => '1e3'], 'qty'];
        yield 'number bool' => [['qty' => true], 'qty'];
    }

    /** @param array<string, mixed> $override */
    #[\PHPUnit\Framework\Attributes\DataProvider('badValues')]
    public function test_bad_values_are_reported_per_field(array $override, string $field): void
    {
        $this->assertArrayHasKey($field, $this->errors($override + ['name' => 'A', 'kind' => 'a', 'note' => 'n']));
    }

    public function test_every_other_type(): void
    {
        $t = ['en' => 'x', 'ar' => 'س'];
        $content = ['sections' => [['key' => 's', 'title' => $t, 'fields' => [
            ['key' => 'when', 'type' => 'date', 'label' => $t, 'validation' => ['min' => '2026-01-01', 'max' => '2026-12-31']],
            ['key' => 'flag', 'type' => 'boolean', 'label' => $t],
            ['key' => 'many', 'type' => 'multi_select', 'label' => $t, 'validation' => ['min_items' => 1, 'max_items' => 2], 'options' => [
                ['value' => 'x', 'label' => $t], ['value' => 'y', 'label' => $t], ['value' => 'z', 'label' => $t],
            ]],
            ['key' => 'origin', 'type' => 'country', 'label' => $t],
            ['key' => 'money', 'type' => 'currency', 'label' => $t],
            ['key' => 'mail', 'type' => 'email', 'label' => $t],
            ['key' => 'tel', 'type' => 'phone', 'label' => $t],
            ['key' => 'code', 'type' => 'text', 'label' => $t, 'validation' => ['pattern' => '^[0-9]{6,10}$']],
        ]]], 'conditions' => []];

        $ok = $this->check([
            'when' => '2026-06-15', 'flag' => false, 'many' => ['x', 'y', 'x'], 'origin' => 'sd', 'money' => 'sdg',
            'mail' => ' A@Example.COM ', 'tel' => '+249912345678', 'code' => '123456',
        ], [], true, $content)['answers'];
        $this->assertSame(['when' => '2026-06-15', 'flag' => false, 'many' => ['x', 'y'], 'origin' => 'SD', 'money' => 'SDG', 'mail' => 'a@example.com', 'tel' => '+249912345678', 'code' => '123456'], $ok);

        foreach ([
            ['when' => '2025-12-31'], ['when' => '2027-01-01'], ['when' => '2026-02-30'], ['when' => '15/06/2026'], ['flag' => 'true'], ['flag' => 1],
            ['many' => ['x', 'y', 'z']], ['many' => ['q']], ['many' => 'x'], ['origin' => 'ZZ'], ['money' => 'XXX'], ['mail' => 'nope'], ['tel' => '0912345678'], ['code' => '12ab'],
        ] as $bad) {
            $this->assertNotSame([], $this->errors($bad, [], false, $content), 'should reject '.json_encode($bad));
        }
    }

    public function test_file_rules(): void
    {
        $base = ['name' => 'A', 'kind' => 'a', 'note' => 'n'];

        $this->assertSame(['attach' => [$this->png()]], $this->check($base, ['attach' => [$this->png()]])['files']);
        $this->assertArrayHasKey('attach', $this->errors($base, ['attach' => [$this->png(), $this->png(), $this->png()]]), 'max 2');
        $this->assertArrayHasKey('attach', $this->errors($base, ['attach' => [['id' => 'f', 'mime' => 'text/html', 'size' => 1]]]), 'type');
        $this->assertArrayHasKey('attach', $this->errors($base, ['attach' => [$this->png(100 * 1024 + 1)]]), 'size');
        $this->assertSame(['attach' => [$this->png(100 * 1024)]], $this->check($base, ['attach' => [$this->png(100 * 1024)]])['files'], 'exactly at the limit');
        $this->assertArrayHasKey('attach', $this->errors($base + ['qty' => 60], []), 'a condition can make the attachment required');
        $this->assertSame([], $this->check($base + ['qty' => 60], [], false)['files'], 'a draft does not need it yet');
    }

    public function test_the_pattern_cannot_hang_or_escape_the_delimiter(): void
    {
        $this->assertTrue(SubmissionValidator::compilePattern('a~b'), 'the delimiter is escaped, not trusted');
        $this->assertFalse(SubmissionValidator::compilePattern('(unclosed'));
        $this->assertTrue(SubmissionValidator::isDate('2026-02-28'));
        $this->assertFalse(SubmissionValidator::isDate('2026-02-30'));
    }

    public function test_messages_follow_the_locale(): void
    {
        app()->setLocale('ar');
        $this->assertSame('هذا الحقل مطلوب.', $this->errors([])['name'][0]);
        app()->setLocale('en');
        $this->assertSame('This field is required.', $this->errors([])['name'][0]);
    }
}
