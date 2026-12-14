<?php

declare(strict_types=1);

namespace App\Modules\Roles\Authorization;

use LogicException;

/**
 * For tenant-owned models (table has organization_id). Reads are scoped to the acting organisation (so route-model
 * binding of a foreign id is a 404) and new rows are always stamped with it (any supplied organization_id is overwritten).
 */
trait OrganizationScoped
{
    public static function bootOrganizationScoped(): void
    {
        static::addGlobalScope(new OrganizationScope());

        static::creating(function ($model): void {
            $context = app(ActingContextHolder::class)->get();

            if ($context === null || $context->organization === null) {
                throw new LogicException('Creating an organisation-scoped row without an acting organisation context.');
            }

            // The acting organisation is authoritative: whatever organization_id the caller supplied (for example
            // through mass assignment of client input) is overwritten, so a row can never be created for another tenant.
            $model->organization_id = $context->organization->getKey();
        });
    }
}
