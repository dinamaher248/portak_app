<?php

declare(strict_types=1);

namespace App\Modules\Roles\Support;

use App\Support\Api\ApiDomainException;

/** Authorization/membership failure; message from lang `api.authz.<code>`. */
final class AuthzException extends ApiDomainException
{
    public function __construct(string $errorCode, int $status)
    {
        parent::__construct($errorCode, $status, __('api.authz.'.$errorCode));
    }
}
