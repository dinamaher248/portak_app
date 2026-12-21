<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Support\LoginIdentifier;
use Illuminate\Support\Facades\Log;

/**
 * Produces the one-time code. The ONLY place that knows about the manual-test code.
 *
 * The fixed test code replaces the random code (everything after that - hashing, storage, TTL,
 * single use, attempt limit, throttling - is the normal path) and is honoured only when ALL hold:
 *   1. the application environment is local or testing (evaluated at call time);
 *   2. the identifier is in PORTAK_OTP_TEST_PHONES (exact E.164 match) or PORTAK_OTP_TEST_EMAILS (exact, case-insensitive);
 *      an empty list = feature off;
 *   3. PORTAK_OTP_TEST_CODE is a well-formed code.
 * In any other environment the settings are ignored even if present.
 */
final class OtpCodeGenerator
{
    private const TEST_ENVIRONMENTS = ['local', 'testing'];

    public function generate(LoginIdentifier $identifier): string
    {
        return $this->fixedCodeFor($identifier) ?? $this->random();
    }

    private function length(): int
    {
        return (int) config('portak_auth.otp.length', 6);
    }

    private function random(): string
    {
        return str_pad((string) random_int(0, (10 ** $this->length()) - 1), $this->length(), '0', STR_PAD_LEFT);
    }

    private function fixedCodeFor(LoginIdentifier $identifier): ?string
    {
        if (! app()->environment(self::TEST_ENVIRONMENTS)) {
            return null;
        }

        $code = (string) config('portak_auth.otp.test_code', '');
        $phones = array_values(array_filter(array_map('trim', explode(',', (string) config($identifier->isEmail() ? 'portak_auth.otp.test_emails' : 'portak_auth.otp.test_phones', '')))));
        $phones = $identifier->isEmail() ? array_map('mb_strtolower', $phones) : $phones;

        if ($phones === [] || preg_match('/^\d{'.$this->length().'}$/', $code) !== 1) {
            return null;
        }

        return in_array($identifier->value, $phones, true) ? $code : null;
    }

    /** True when any fixed-code setting (phones, emails or code) is present; used by portak:preflight in production. */
    public static function testSettingsConfigured(): bool
    {
        return trim((string) config('portak_auth.otp.test_phones')) !== '' || trim((string) config('portak_auth.otp.test_emails')) !== '' || trim((string) config('portak_auth.otp.test_code')) !== '';
    }

    /** Logs a security warning (variable names only, never values) if test settings exist outside local/testing. */
    public static function warnIfTestSettingsPresentOutsideDevelopment(): void
    {
        if (app()->environment(self::TEST_ENVIRONMENTS)) {
            return;
        }

        $present = array_keys(array_filter([
            'PORTAK_OTP_TEST_PHONES' => (string) config('portak_auth.otp.test_phones', '') !== '',
            'PORTAK_OTP_TEST_EMAILS' => (string) config('portak_auth.otp.test_emails', '') !== '',
            'PORTAK_OTP_TEST_CODE' => (string) config('portak_auth.otp.test_code', '') !== '',
        ]));

        if ($present !== []) {
            Log::warning('OTP test settings are present outside local/testing and are ignored.', ['variables' => $present]);
        }
    }
}
