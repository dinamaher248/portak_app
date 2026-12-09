<?php

declare(strict_types=1);

namespace App\Support\Audit;

/**
 * Interim audit hook (the append-only audit table arrives in Step 04). Security- and authority-relevant
 * actions (membership changes, context switches, user/organisation administration) are recorded here.
 */
interface AuditRecorder
{
    /** @param array<string, scalar|null> $context ids and codes only: never phone numbers, codes or tokens */
    public function record(string $event, array $context = []): void;
}
