<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Enums\Audience;
use RuntimeException;

/**
 * Keyed hash (HMAC-SHA256 with the application key) of the code, bound to the challenge id, phone and
 * audience. A plain hash of a 6-digit code could be brute-forced offline from a database leak; the
 * key and the binding prevent that and prevent a hash being reused for another challenge/audience.
 */
final class OtpHasher
{
    public function hash(string $challengeId, string $phone, Audience $audience, string $code): string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw new RuntimeException('APP_KEY is not set; refusing to hash one-time codes.');
        }

        return hash_hmac('sha256', implode('|', [$challengeId, $phone, $audience->value, $code]), $key);
    }

    public function matches(string $expectedHash, string $challengeId, string $phone, Audience $audience, string $code): bool
    {
        return hash_equals($expectedHash, $this->hash($challengeId, $phone, $audience, $code));
    }
}
