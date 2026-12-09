<?php

declare(strict_types=1);

namespace App\Modules\Auth\Support;

final class Phone
{
    /** E.164 only: "+", non-zero first digit, 8 to 15 digits in total. */
    public const PATTERN = '/^\+[1-9]\d{7,14}$/';

    /** "+249911111111" -> "+2499*****111" (for logs and audit records only). */
    public static function mask(string $phone): string
    {
        $length = strlen($phone);

        return $length <= 7 ? str_repeat('*', $length) : substr($phone, 0, 5).str_repeat('*', $length - 8).substr($phone, -3);
    }
}
