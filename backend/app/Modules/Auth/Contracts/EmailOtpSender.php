<?php

declare(strict_types=1);

namespace App\Modules\Auth\Contracts;

/**
 * Delivers a one-time code by email. Same rules as OtpSender: implementations must never log the code,
 * the address or the message. No mail provider is chosen yet: only the null driver ships.
 */
interface EmailOtpSender
{
    public function send(string $email, string $code): void;
}
