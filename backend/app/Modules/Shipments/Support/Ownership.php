<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Support;

use App\Modules\Roles\Authorization\ActingContext;

/** Defence in depth next to RLS: the requesting user, or a member acting for the owning organisation. */
final class Ownership
{
    public static function allows(object $row, ActingContext $context): bool
    {
        return (int) $row->customer_id === (int) $context->user->getKey()
            || ($row->organization_id !== null && $context->organization !== null && (int) $row->organization_id === (int) $context->organization->getKey());
    }
}
