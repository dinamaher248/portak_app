<?php

declare(strict_types=1);

namespace App\Modules\Auth\Enums;

/** Which app/web audience a token is for. Not a role and not an organisation membership. */
enum Audience: string
{
    case CustomerApp = 'customer_app';
    case DriverApp = 'driver_app';
    case BrokerApp = 'broker_app';
    case TransportPortal = 'transport_portal';
    case ChinaPartnerPortal = 'china_partner_portal';
    case StoragePartnerPortal = 'storage_partner_portal';
    case StaffDashboard = 'staff_dashboard';

    public const ABILITY_PREFIX = 'audience:';

    public function ability(): string
    {
        return self::ABILITY_PREFIX.$this->value;
    }

    public function isIssuable(): bool
    {
        return in_array($this->value, (array) config('portak_auth.issuable_audiences', []), true);
    }

    public static function fromAbility(string $ability): ?self
    {
        return str_starts_with($ability, self::ABILITY_PREFIX)
            ? self::tryFrom(substr($ability, strlen(self::ABILITY_PREFIX)))
            : null;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $a): string => $a->value, self::cases());
    }
}
