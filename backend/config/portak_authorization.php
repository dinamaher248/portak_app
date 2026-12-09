<?php

/*
| Authorization catalogue (Phase 1, Step 02B). Roles, permissions and the audience->role map are PROPOSED
| (docs/03 §5). A role contributes permissions to a token only if it is valid for the token's audience.
| Business modules add their own permissions later; nothing here invents business rules.
*/

$all = [
    'organizations.organization.read', 'organizations.organization.create', 'organizations.organization.update',
    'organizations.organization.suspend', 'organizations.membership.read', 'organizations.membership.grant',
    'organizations.membership.revoke', 'organizations.platform_membership.grant', 'organizations.platform_membership.revoke',
    'users.user.read', 'users.user.create', 'users.user.suspend', 'roles.role.read', 'roles.permission.read',
];

$admin = array_values(array_diff($all, ['organizations.platform_membership.grant', 'organizations.platform_membership.revoke']));

return [
    // key => [scope, organization_type]
    'roles' => [
        'customer' => ['customer', null],
        'super_admin' => ['platform', null],
        'admin' => ['platform', null],
        'operations' => ['platform', null],
        'finance' => ['platform', null],
        'support' => ['platform', null],
        'warehouse_manager' => ['platform', null],
        'customs_broker' => ['organization', 'customs_office'],
        'customs_staff' => ['organization', 'customs_office'],
        'transport_owner' => ['organization', 'transport_company'],
        'transport_dispatcher' => ['organization', 'transport_company'],
        'transport_accountant' => ['organization', 'transport_company'],
        'driver' => ['organization', 'transport_company'],
        'china_partner_admin' => ['organization', 'china_partner'],
        'china_partner_staff' => ['organization', 'china_partner'],
    ],

    // Every 02B permission is protected: none may ever be attached to an organisation-scope role.
    'permissions' => array_fill_keys($all, true),

    'role_permissions' => [
        'super_admin' => $all,
        'admin' => $admin,
        'operations' => ['organizations.organization.read', 'organizations.membership.read', 'users.user.read'],
        'finance' => ['organizations.organization.read', 'users.user.read'],
        'support' => ['organizations.organization.read', 'users.user.read'],
    ],

    'audience_roles' => [
        'customer_app' => ['customer'],
        'staff_dashboard' => ['super_admin', 'admin', 'operations', 'finance', 'support', 'warehouse_manager'],
        'broker_app' => ['customs_broker', 'customs_staff'],
        'driver_app' => ['driver'],
        'transport_portal' => ['transport_owner', 'transport_dispatcher', 'transport_accountant'],
        'china_partner_portal' => ['china_partner_admin', 'china_partner_staff'],
        'storage_partner_portal' => [], // O34: no roles defined
    ],

    // Audiences whose requests act inside ONE organisation (token.acting_organization_id applies).
    'organization_audiences' => ['broker_app', 'driver_app', 'transport_portal', 'china_partner_portal', 'storage_partner_portal'],
];
