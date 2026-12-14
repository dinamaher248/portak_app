<?php

declare(strict_types=1);

namespace App\Modules\Roles\Authorization;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use LogicException;

/** Restricts every query to the acting organisation. Without an organisation context it THROWS (never "all rows"). */
final class OrganizationScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(ActingContextHolder::class)->get();

        if ($context === null || $context->organization === null) {
            throw new LogicException('Organisation-scoped query without an acting organisation context.');
        }

        $builder->where($model->qualifyColumn('organization_id'), $context->organization->getKey());
    }
}
