<?php

declare(strict_types=1);

namespace App\Modules\Forms\Engine;

/**
 * The condition grammar (D5-06): a JSON AST over a closed set of operators. No code is ever stored or evaluated.
 *
 *   {"op":"eq|neq|gt|lt", "left":<operand>, "right":<operand>}
 *   {"op":"in",           "left":<operand>, "right":[scalar, ...]}
 *   {"op":"filled",       "left":<operand>}
 *   {"op":"and|or",       "args":[<node>, ...]}
 *   {"op":"not",          "arg":<node>}
 *
 * An operand is {"field":"<key>"} or a scalar literal.
 */
final class Expression
{
    public const MAX_DEPTH = 6;

    public const MAX_NODES = 40;

    /**
     * Structural check. Returns an error code or null; collects the referenced field keys into $refs.
     *
     * @param  list<string>  $refs
     */
    public static function check(mixed $node, array &$refs, int &$count = 0, int $depth = 0): ?string
    {
        if (! is_array($node) || ! isset($node['op']) || ! is_string($node['op'])) {
            return 'expression_invalid';
        }
        if ($depth > self::MAX_DEPTH || ++$count > self::MAX_NODES) {
            return 'expression_too_complex';
        }

        $op = $node['op'];
        $allowed = match ($op) {
            'eq', 'neq', 'gt', 'lt', 'in' => ['op', 'left', 'right'],
            'filled' => ['op', 'left'],
            'and', 'or' => ['op', 'args'],
            'not' => ['op', 'arg'],
            default => null,
        };
        if ($allowed === null || array_diff(array_keys($node), $allowed) !== []) {
            return 'expression_invalid';
        }

        switch ($op) {
            case 'and':
            case 'or':
                if (! isset($node['args']) || ! is_array($node['args']) || ! array_is_list($node['args']) || $node['args'] === [] || count($node['args']) > 20) {
                    return 'expression_invalid';
                }
                foreach ($node['args'] as $child) {
                    if (($e = self::check($child, $refs, $count, $depth + 1)) !== null) {
                        return $e;
                    }
                }

                return null;
            case 'not':
                return self::check($node['arg'] ?? null, $refs, $count, $depth + 1);
            case 'filled':
                return self::operand($node['left'] ?? null, $refs, true);
            case 'in':
                if (! isset($node['right']) || ! is_array($node['right']) || ! array_is_list($node['right']) || $node['right'] === [] || count($node['right']) > 100) {
                    return 'expression_invalid';
                }
                foreach ($node['right'] as $v) {
                    if (! is_scalar($v)) {
                        return 'expression_invalid';
                    }
                }

                return self::operand($node['left'] ?? null, $refs, true);
            default:
                return self::operand($node['left'] ?? null, $refs) ?? self::operand($node['right'] ?? null, $refs);
        }
    }

    /** @param list<string> $refs */
    private static function operand(mixed $operand, array &$refs, bool $mustBeField = false): ?string
    {
        if (is_array($operand)) {
            if (array_keys($operand) === ['field'] && is_string($operand['field']) && preg_match('/^[a-z][a-z0-9_]{0,59}$/', $operand['field']) === 1) {
                $refs[] = $operand['field'];

                return null;
            }

            return 'expression_invalid';
        }

        return ! $mustBeField && is_scalar($operand) ? null : 'expression_invalid';
    }

    /**
     * Evaluate an already validated expression. Absent/hidden answers are null.
     *
     * @param  array<string, mixed>  $answers
     */
    public static function evaluate(array $node, array $answers): bool
    {
        switch ($node['op']) {
            case 'and':
                foreach ($node['args'] as $child) {
                    if (! self::evaluate($child, $answers)) {
                        return false;
                    }
                }

                return true;
            case 'or':
                foreach ($node['args'] as $child) {
                    if (self::evaluate($child, $answers)) {
                        return true;
                    }
                }

                return false;
            case 'not':
                return ! self::evaluate($node['arg'], $answers);
            case 'filled':
                $v = self::value($node['left'], $answers);

                return $v !== null && $v !== '' && $v !== [];
            case 'in':
                $v = self::value($node['left'], $answers);
                foreach (is_array($v) ? $v : [$v] as $item) {
                    foreach ($node['right'] as $candidate) {
                        if (self::same($item, $candidate)) {
                            return true;
                        }
                    }
                }

                return false;
            case 'eq':
                return self::same(self::value($node['left'], $answers), self::value($node['right'], $answers));
            case 'neq':
                return ! self::same(self::value($node['left'], $answers), self::value($node['right'], $answers));
            case 'gt':
                return self::compare(self::value($node['left'], $answers), self::value($node['right'], $answers)) > 0;
            case 'lt':
                $c = self::compare(self::value($node['left'], $answers), self::value($node['right'], $answers));

                return $c !== null && $c < 0;
        }

        return false;
    }

    /** @param array<string, mixed> $answers */
    private static function value(mixed $operand, array $answers): mixed
    {
        return is_array($operand) ? ($answers[$operand['field']] ?? null) : $operand;
    }

    private static function same(mixed $a, mixed $b): bool
    {
        if (is_array($a) || is_array($b)) {
            return false;
        }
        if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
            return (float) $a === (float) $b;
        }

        return $a === $b;
    }

    /** @return int|null null when the operands are not comparable (gt then reads as false, lt as false) */
    private static function compare(mixed $a, mixed $b): ?int
    {
        if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
            return (float) $a <=> (float) $b;
        }
        if (is_string($a) && is_string($b)) {
            return strcmp($a, $b) <=> 0;
        }

        return null;
    }
}
