<?php

declare(strict_types=1);

namespace App\Modules\Auth\Contracts;

/** Audit hook. Context must only contain non-sensitive values (never codes, proofs, hashes or state). */
interface AuthEventRecorder
{
    /** @param array<string, scalar|null> $context */
    public function record(string $event, array $context = []): void;
}
