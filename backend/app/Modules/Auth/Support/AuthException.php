<?php

declare(strict_types=1);

namespace App\Modules\Auth\Support;

use App\Support\Api\ApiDomainException;

/** Authentication failure whose message comes from lang `api.auth.<code>`. */
final class AuthException extends ApiDomainException
{
    public function __construct(string $errorCode, int $status, ?string $messageKey = null)
    {
        parent::__construct($errorCode, $status, __('api.auth.'.($messageKey ?? $errorCode)));
    }
}
