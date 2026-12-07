<?php

declare(strict_types=1);

namespace App\Modules\Roles\Authorization;

use LogicException;

/**
 * For tenant-owned models (table has organization_id). Reads are scoped to the acting organisation (so route-model
 * binding of a foreign id is a 404) and new rows are stamped with it; a mismatching organization_id is refused.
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

            if ($model->organization_id === null) {
                $model->organization_id = $context->organization->getKey();
            } elseif ((int) $model->organization_id !== (int) $context->organization->getKey()) {
                throw new LogicException('organization_id does not match the acting organisation.');
            }
        });
    }
}
