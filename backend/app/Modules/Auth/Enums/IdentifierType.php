<?php

declare(strict_types=1);

namespace App\Modules\Auth\Enums;

enum IdentifierType: string
{
    case Phone = 'phone';
    case Email = 'email';
}
