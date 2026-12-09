<?php

declare(strict_types=1);

namespace App\Modules\Auth\DTO;

use App\Modules\Auth\Enums\Assurance;
use App\Modules\Auth\Enums\Audience;

final readonly class TokenClaims
{
    public function __construct(public Audience $audience, public Assurance $assurance)
    {
    }
}
