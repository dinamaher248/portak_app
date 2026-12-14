<?php

declare(strict_types=1);

namespace App\Modules\Roles\Authorization;

/** The single place permissions are checked. There is no super-admin shortcut and no global gate hook. */
final class PermissionChecker
{
    public function __construct(private readonly ActingContextHolder $holder)
    {
    }

    public function current(): ?ActingContext
    {
        return $this->holder->get();
    }

    public function allows(string $permission): bool
    {
        return $this->holder->get()?->can($permission) ?? false;
    }

    public function allowsIn(ActingContext $context, string $permission): bool
    {
        return $context->can($permission);
    }
}
