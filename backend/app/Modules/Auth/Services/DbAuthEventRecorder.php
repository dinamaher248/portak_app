<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Contracts\AuthEventRecorder;
use App\Support\Audit\AuditLogWriter;

/** Authentication events (OTP, login outcomes): informational (D4-10), stored as `auth.<event>`. */
final class DbAuthEventRecorder implements AuthEventRecorder
{
    public function __construct(private readonly AuditLogWriter $writer)
    {
    }

    public function record(string $event, array $context = []): void
    {
        $this->writer->write('auth.'.$event, $context, false);
    }
}
