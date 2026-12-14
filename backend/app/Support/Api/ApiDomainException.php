<?php

declare(strict_types=1);

namespace App\Support\Api;

use RuntimeException;

/**
 * A deliberate, client-facing failure with a stable machine-readable code (e.g. "otp_invalid").
 * Rendered by ApiExceptionRenderer into the standard error envelope.
 */
class ApiDomainException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly int $status,
        string $message,
    ) {
        parent::__construct($message);
    }
}
