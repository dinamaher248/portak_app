<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use Illuminate\Support\Facades\Log;

/**
 * Produces the one-time code. The ONLY place that knows about the manual-test code.
 *
 * The fixed test code replaces the random code (everything after that - hashing, storage, TTL,
 * single use, attempt limit, throttling - is the normal path) and is honoured only when ALL hold:
 *   1. the application environment is local or testing (evaluated at call time);
 *   2. the phone is in PORTAK_OTP_TEST_PHONES (exact E.164 match; empty list = feature off);
 *   3. PORTAK_OTP_TEST_CODE is a well-formed code.
 * In any other environment the settings are ignored even if present.
 */
final class OtpCodeGenerator
{
    private const TEST_ENVIRONMENTS = ['local', 'testing'];

    public function generate(string $phone): string
    {
        return $this->fixedCodeFor($phone) ?? $this->random();
    }

    private function length(): int
    {
        return (int) config('portak_auth.otp.length', 6);
    }

    private function random(): string
    {
        return str_pad((string) random_int(0, (10 ** $this->length()) - 1), $this->length(), '0', STR_PAD_LEFT);
    }

    private function fixedCodeFor(string $phone): ?string
    {
        if (! app()->environment(self::TEST_ENVIRONMENTS)) {
            return null;
        }

        $code = (string) config('portak_auth.otp.test_code', '');
        $phones = array_values(array_filter(array_map('trim', explode(',', (string) config('portak_auth.otp.test_phones', '')))));

        if ($phones === [] || preg_match('/^\d{'.$this->length().'}$/', $code) !== 1) {
            return null;
        }

        return in_array($phone, $phones, true) ? $code : null;
    }

    /** Logs a security warning (variable names only, never values) if test settings exist outside local/testing. */
    public static function warnIfTestSettingsPresentOutsideDevelopment(): void
    {
        if (app()->environment(self::TEST_ENVIRONMENTS)) {
            return;
        }

        $present = array_keys(array_filter([
            'PORTAK_OTP_TEST_PHONES' => (string) config('portak_auth.otp.test_phones', '') !== '',
            'PORTAK_OTP_TEST_CODE' => (string) config('portak_auth.otp.test_code', '') !== '',
        ]));

        if ($present !== []) {
            Log::warning('OTP test settings are present outside local/testing and are ignored.', ['variables' => $present]);
        }
    }
}
