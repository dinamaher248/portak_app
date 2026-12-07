<?php

declare(strict_types=1);

namespace App\Support\Audit;

use Illuminate\Support\Facades\Log;

/** Writes allow-listed, non-secret keys to the log channel until the audit table exists. */
final class LogAuditRecorder implements AuditRecorder
{
    private const ALLOWED = [
        'actor_user_id', 'subject_user_id', 'organization_id', 'membership_id', 'role', 'status', 'from', 'to',
        'audience', 'token_id', 'reason_code', 'outcome', 'count',
    ];

    public function record(string $event, array $context = []): void
    {
        Log::info('audit.'.$event, array_intersect_key($context, array_flip(self::ALLOWED)));
    }
}
