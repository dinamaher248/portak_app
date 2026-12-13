<?php

declare(strict_types=1);

namespace App\Support\Identifiers;

use Illuminate\Support\Facades\DB;

/**
 * Human-quotable identifiers (request reference, quote reference, tracking number): a prefix and 8 Crockford base32
 * characters (no I, L, O, U), 40 bits from the CSPRNG. Uniqueness is guaranteed by the column's unique index; the
 * generator re-draws on the (practically impossible) collision.
 */
final class Reference
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public static function make(string $prefix, string $table, string $column): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $bytes = random_bytes(5);
            $value = '';
            $bits = '';
            foreach (str_split($bytes) as $byte) {
                $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
            }
            foreach (str_split($bits, 5) as $chunk) {
                $value .= self::ALPHABET[bindec($chunk)];
            }
            $candidate = $prefix.'-'.$value;
            if (! DB::table($table)->where($column, $candidate)->exists()) {
                return $candidate;
            }
        }

        throw new \RuntimeException('Could not generate a unique reference.');
    }
}
