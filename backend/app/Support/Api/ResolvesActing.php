<?php

declare(strict_types=1);

namespace App\Support\Api;

use App\Modules\Roles\Authorization\ActingContext;
use App\Modules\Roles\Authorization\ActingContextHolder;
use App\Modules\Roles\Support\AuthzException;

/** Controllers of organisation portals: the acting context (and its organisation) of this request. */
trait ResolvesActing
{
    protected function ctx(): ActingContext
    {
        return app(ActingContextHolder::class)->get() ?? throw new AuthzException('permission_denied', 403);
    }

    protected function orgId(): int
    {
        return (int) ($this->ctx()->organization?->getKey() ?? throw new AuthzException('permission_denied', 403));
    }

    protected function uid(): int
    {
        return (int) $this->ctx()->user->getKey();
    }
}
