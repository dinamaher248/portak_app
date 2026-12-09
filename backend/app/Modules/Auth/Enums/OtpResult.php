<?php

declare(strict_types=1);

namespace App\Modules\Auth\Enums;

enum OtpResult
{
    case Ok;
    case Invalid;
    case Expired;
    case Locked;
}
