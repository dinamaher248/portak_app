<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;

/**
 * TEMPORARY (02A): which user may authenticate for which audience. Only customer_app (non-internal
 * users) and staff_dashboard (users flagged is_internal) are issuable. 02B replaces the is_internal
 * flag with roles and organisation memberships; this is NOT a business rule about drivers/partners.
 */
final class AudienceEligibility
{
    public function userFor(string $phone, Audience $audience): ?User
    {
        $internal = match ($audience) {
            Audience::CustomerApp => false,
            Audience::StaffDashboard => true,
            default => null,
        };

        if ($internal === null || ! $audience->isIssuable()) {
            return null;
        }

        return User::query()
            ->where('phone', $phone)
            ->where('status', 'active')
            ->where('is_internal', $internal)
            ->first();
    }
}
