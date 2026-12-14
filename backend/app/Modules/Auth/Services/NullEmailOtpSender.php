<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Contracts\EmailOtpSender;

/** Delivers nothing and records nothing. The default until a mail channel is chosen. */
final class NullEmailOtpSender implements EmailOtpSender
{
    public function send(string $email, string $code): void
    {
    }
}
