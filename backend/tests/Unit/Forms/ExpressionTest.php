<?php

declare(strict_types=1);

namespace Tests\Unit\Forms;

use App\Modules\Forms\Engine\Expression;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Step 05 / D5-06: the closed condition grammar. Pure: no framework, no database. */
final class ExpressionTest extends TestCase
{
    /** @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: bool}> */
    public static function evaluations(): iterable
    {
        $f = fn (string $k): array => ['field' => $k];

        yield 'eq string' => [['op' => 'eq', 'left' => $f('a'), 'right' => 'x'], ['a' => 'x'], true];
        yield 'eq different' => [['op' => 'eq', 'left' => $f('a'), 'right' => 'x'], ['a' => 'y'], false];
        yield 'eq absent is not x' => [['op' => 'eq', 'left' => $f('a'), 'right' => 'x'], [], false];
        yield 'neq absent' => [['op' => 'neq', 'left' => $f('a'), 'right' => 'x'], [], true];
        yield 'eq int float' => [['op' => 'eq', 'left' => $f('a'), 'right' => 2], ['a' => 2.0], true];
        yield 'eq never loose' => [['op' => 'eq', 'left' => $f('a'), 'right' => 0], ['a' => 'abc'], false];
        yield 'eq string 1 vs int 1' => [['op' => 'eq', 'left' => $f('a'), 'right' => 1], ['a' => '1'], false];
        yield 'gt numbers' => [['op' => 'gt', 'left' => $f('a'), 'right' => 5], ['a' => 6], true];
        yield 'gt equal' => [['op' => 'gt', 'left' => $f('a'), 'right' => 5], ['a' => 5], false];
        yield 'lt numbers' => [['op' => 'lt', 'left' => $f('a'), 'right' => 5], ['a' => 4.5], true];
        yield 'lt absent is false' => [['op' => 'lt', 'left' => $f('a'), 'right' => 5], [], false];
        yield 'gt absent is false' => [['op' => 'gt', 'left' => $f('a'), 'right' => 5], [], false];
        yield 'gt dates' => [['op' => 'gt', 'left' => $f('d'), 'right' => '2026-01-01'], ['d' => '2026-06-01'], true];
        yield 'gt mixed types' => [['op' => 'gt', 'left' => $f('a'), 'right' => 5], ['a' => 'zzz'], false];
        yield 'in scalar' => [['op' => 'in', 'left' => $f('a'), 'right' => ['x', 'y']], ['a' => 'y'], true];
        yield 'in miss' => [['op' => 'in', 'left' => $f('a'), 'right' => ['x', 'y']], ['a' => 'z'], false];
        yield 'in multi select any' => [['op' => 'in', 'left' => $f('a'), 'right' => ['x']], ['a' => ['q', 'x']], true];
        yield 'filled' => [['op' => 'filled', 'left' => $f('a')], ['a' => 'v'], true];
        yield 'filled false boolean counts' => [['op' => 'filled', 'left' => $f('a')], ['a' => false], true];
        yield 'filled empty string' => [['op' => 'filled', 'left' => $f('a')], ['a' => ''], false];
        yield 'filled empty list' => [['op' => 'filled', 'left' => $f('a')], ['a' => []], false];
        yield 'and' => [['op' => 'and', 'args' => [['op' => 'filled', 'left' => $f('a')], ['op' => 'eq', 'left' => $f('b'), 'right' => 1]]], ['a' => 'v', 'b' => 1], true];
        yield 'and one false' => [['op' => 'and', 'args' => [['op' => 'filled', 'left' => $f('a')], ['op' => 'eq', 'left' => $f('b'), 'right' => 1]]], ['a' => 'v', 'b' => 2], false];
        yield 'or' => [['op' => 'or', 'args' => [['op' => 'eq', 'left' => $f('a'), 'right' => 1], ['op' => 'eq', 'left' => $f('b'), 'right' => 1]]], ['b' => 1], true];
        yield 'not' => [['op' => 'not', 'arg' => ['op' => 'filled', 'left' => $f('a')]], [], true];
    }

    /** @param array<string, mixed> $expr @param array<string, mixed> $answers */
    #[DataProvider('evaluations')]
    public function test_evaluation(array $expr, array $answers, bool $expected): void
    {
        $refs = [];
        $this->assertNull(Expression::check($expr, $refs), 'the fixture itself must be a valid expression');
        $this->assertSame($expected, Expression::evaluate($expr, $answers));
    }

    /** @return iterable<string, array{0: mixed}> */
    public static function invalid(): iterable
    {
        yield 'not an array' => ['eq'];
        yield 'unknown op' => [['op' => 'exec', 'left' => 1]];
        yield 'extra key' => [['op' => 'eq', 'left' => ['field' => 'a'], 'right' => 1, 'code' => 'x']];
        yield 'operand with extra key' => [['op' => 'eq', 'left' => ['field' => 'a', 'fn' => 'x'], 'right' => 1]];
        yield 'bad field key' => [['op' => 'filled', 'left' => ['field' => 'A b']]];
        yield 'filled needs a field' => [['op' => 'filled', 'left' => 'literal']];
        yield 'in needs a list' => [['op' => 'in', 'left' => ['field' => 'a'], 'right' => 'x']];
        yield 'in with nested array' => [['op' => 'in', 'left' => ['field' => 'a'], 'right' => [['x']]]];
        yield 'empty and' => [['op' => 'and', 'args' => []]];
        yield 'not without arg' => [['op' => 'not']];
        yield 'array literal' => [['op' => 'eq', 'left' => ['field' => 'a'], 'right' => [1]]];
    }

    #[DataProvider('invalid')]
    public function test_malformed_expressions_are_rejected(mixed $expr): void
    {
        $refs = [];
        $this->assertNotNull(Expression::check($expr, $refs));
    }

    public function test_depth_and_size_are_bounded(): void
    {
        $deep = ['op' => 'filled', 'left' => ['field' => 'a']];
        for ($i = 0; $i < Expression::MAX_DEPTH + 2; $i++) {
            $deep = ['op' => 'not', 'arg' => $deep];
        }
        $refs = [];
        $this->assertSame('expression_too_complex', Expression::check($deep, $refs));

        $wide = ['op' => 'or', 'args' => array_fill(0, 20, ['op' => 'or', 'args' => array_fill(0, 3, ['op' => 'filled', 'left' => ['field' => 'a']])])];
        $refs = [];
        $this->assertSame('expression_too_complex', Expression::check($wide, $refs));
    }

    public function test_references_are_collected(): void
    {
        $refs = [];
        Expression::check(['op' => 'and', 'args' => [['op' => 'eq', 'left' => ['field' => 'a'], 'right' => ['field' => 'b']], ['op' => 'filled', 'left' => ['field' => 'c']]]], $refs);
        $this->assertSame(['a', 'b', 'c'], $refs);
    }
}
