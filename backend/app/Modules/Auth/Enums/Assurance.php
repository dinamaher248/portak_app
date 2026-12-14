<?php

declare(strict_types=1);

namespace App\Modules\Auth\Enums;

/** Second-factor assurance level carried by a token. It only ever restricts access. */
enum Assurance: string
{
    case Verified = 'verified';
    case Bypassed = 'bypassed';
    case NotRequired = 'not_required';

    public const ABILITY_PREFIX = 'second_factor:';

    public function ability(): string
    {
        return self::ABILITY_PREFIX.$this->value;
    }

    public static function fromAbility(string $ability): ?self
    {
        return str_starts_with($ability, self::ABILITY_PREFIX)
            ? self::tryFrom(substr($ability, strlen(self::ABILITY_PREFIX)))
            : null;
    }
}
