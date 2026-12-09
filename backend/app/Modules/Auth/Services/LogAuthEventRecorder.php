<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Contracts\AuthEventRecorder;
use Illuminate\Support\Facades\Log;

/**
 * Interim audit hook: structured log lines with an allow-list of non-sensitive keys, until the Audit
 * module (Step 04) provides the append-only table. Anything outside the allow-list is dropped.
 */
final class LogAuthEventRecorder implements AuthEventRecorder
{
    private const ALLOWED = ['user_id', 'audience', 'assurance', 'outcome', 'phone_masked', 'email_masked', 'identifier_type', 'challenge_id', 'device_id'];

    public function record(string $event, array $context = []): void
    {
        $safe = [];
        foreach (self::ALLOWED as $key) {
            if (array_key_exists($key, $context) && (is_scalar($context[$key]) || $context[$key] === null)) {
                $safe[$key] = $context[$key];
            }
        }

        Log::info('auth.event', ['event' => $event] + $safe);
    }
}
