<?php

declare(strict_types=1);

namespace App\Support\Audit;

/** Authority-relevant actions (membership, user and organisation administration, context switches): CRITICAL. */
final class DbAuditRecorder implements AuditRecorder
{
    public function __construct(private readonly AuditLogWriter $writer)
    {
    }

    public function record(string $event, array $context = []): void
    {
        $this->writer->write($event, $context, true);
    }
}
