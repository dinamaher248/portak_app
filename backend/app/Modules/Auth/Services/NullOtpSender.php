<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Contracts\OtpSender;

/** Delivers nothing and records nothing. The default until a delivery channel is chosen (O38). */
final class NullOtpSender implements OtpSender
{
    public function send(string $phone, string $code): void
    {
    }
}
