<?php

declare(strict_types=1);

namespace App\Modules\Auth\Contracts;

/**
 * Delivers a one-time code. Implementations must never log the code or the message text.
 * No real provider (SMS/WhatsApp) is chosen yet (O38): only the null driver ships.
 */
interface OtpSender
{
    public function send(string $phone, string $code): void;
}
