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
    // Step 04, D4-03: the audit trail is readable by platform staff holding this permission only.
    'audit.read',
    // Step 05: the service catalogue and the dynamic form engine. Publishing is its own permission (D5-11).
    'services.service.read', 'services.service.manage', 'forms.definition.read', 'forms.definition.manage',
    'forms.version.publish', 'forms.submission.read',
    // Step 06: shipment requests, quotations, fee rules and shipments (D6-23). Issuing a quote and cancelling a shipment
    // are their own permissions; only admin/super_admin hold the fee-rule and cancel ones.
    'shipments.request.read', 'shipments.request.review', 'quotes.quote.manage', 'quotes.quote.issue',
    'quotes.fee_rule.read', 'quotes.fee_rule.manage', 'shipments.shipment.read', 'shipments.shipment.advance', 'shipments.shipment.cancel',
    // Step 07 (D7-17): staff side of transport and customs clearance. Settings and licences are admin-only.
    'transport.admin.read', 'transport.admin.offer', 'transport.admin.settings',
    'clearance.admin.read', 'clearance.admin.assign', 'clearance.admin.licence',
    // Step 08 (D8-20): money. Deposits, refunds and settlements are maker-checker (a different user approves). NO permission
    // exists to approve a customer's deduction or edit a ledger entry: those belong to the customer alone.
    'wallet.account.read', 'wallet.deposit.create', 'wallet.deposit.approve',
    'finance.charge.read', 'finance.refund.create', 'finance.refund.approve',
    'finance.settlement.manage', 'finance.settlement.approve', 'finance.report.read',
    // Step 09 (D9-21): Path 1 sourcing, Path 2 Bill of Lading review and manual international tracking (staff side).
    'sourcing.admin.read', 'sourcing.admin.manage', 'bl.admin.read', 'bl.admin.review', 'shipments.tracking.record',
];

// Step 07: NON-protected organisation-scope permissions (the 02B rule: protected permissions never reach organisation roles).
$org = [
    'transport.fleet.read', 'transport.fleet.manage', 'transport.job.read', 'transport.job.respond', 'transport.trip.assign',
    'driver.trip.read', 'driver.trip.respond', 'driver.trip.execute',
    'clearance.case.read', 'clearance.case.review', 'clearance.case.clear',
    'settlements.read', // Step 08: a transport company reads its own approved settlements
    'sourcing.job.read', 'sourcing.job.respond', // Step 09: a China Partner works its sourcing jobs
];

// `admin` also holds the two organisation-owner permissions: the grant ceiling (hard rule 4) forbids granting a role
// whose permissions the granter lacks. Without an acting organisation they do nothing for staff (the /org routes 403).
$admin = array_values(array_diff($all, ['organizations.platform_membership.grant', 'organizations.platform_membership.revoke']));
$admin = array_merge($admin, ['org.member.read', 'org.member.manage'], $org); // also the Step 07 organisation permissions (grant ceiling)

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
    // Step 03 adds the first two NON-protected permissions: organisation owners manage their OWN existing members.
    'permissions' => array_fill_keys($all, true) + ['org.member.read' => false, 'org.member.manage' => false] + array_fill_keys($org, false),

    'role_permissions' => [
        'super_admin' => $all,
        'admin' => $admin,
        'operations' => ['organizations.organization.read', 'organizations.membership.read', 'users.user.read', 'services.service.read', 'forms.definition.read', 'forms.submission.read',
            'shipments.request.read', 'shipments.request.review', 'quotes.quote.manage', 'quotes.quote.issue', 'quotes.fee_rule.read', 'shipments.shipment.read', 'shipments.shipment.advance',
            'transport.admin.read', 'transport.admin.offer', 'clearance.admin.read', 'clearance.admin.assign', 'finance.charge.read',
            'sourcing.admin.read', 'sourcing.admin.manage', 'bl.admin.read', 'bl.admin.review', 'shipments.tracking.record'],
        'finance' => ['organizations.organization.read', 'users.user.read', 'shipments.request.read', 'quotes.fee_rule.read', 'shipments.shipment.read', 'transport.admin.read', 'clearance.admin.read',
            'wallet.account.read', 'wallet.deposit.create', 'wallet.deposit.approve', 'finance.charge.read', 'finance.refund.create', 'finance.refund.approve',
            'finance.settlement.manage', 'finance.settlement.approve', 'finance.report.read'],
        'support' => ['organizations.organization.read', 'users.user.read'],
        // Organisation owners (D3-08) manage the existing members of their own organisation.
        'transport_owner' => ['org.member.read', 'org.member.manage', 'settlements.read', 'transport.fleet.read', 'transport.fleet.manage', 'transport.job.read', 'transport.job.respond', 'transport.trip.assign'],
        'transport_dispatcher' => ['transport.fleet.read', 'transport.fleet.manage', 'transport.job.read', 'transport.job.respond', 'transport.trip.assign'],
        'transport_accountant' => ['transport.fleet.read', 'transport.job.read', 'settlements.read'],
        'driver' => ['driver.trip.read', 'driver.trip.respond', 'driver.trip.execute'],
        'china_partner_admin' => ['org.member.read', 'org.member.manage', 'sourcing.job.read', 'sourcing.job.respond'],
        'china_partner_staff' => ['sourcing.job.read', 'sourcing.job.respond'],
        'customs_broker' => ['org.member.read', 'org.member.manage', 'clearance.case.read', 'clearance.case.review', 'clearance.case.clear'],
        'customs_staff' => ['clearance.case.read', 'clearance.case.review'],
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

    // D3-08: the owner role of each organisation type. The last ACTIVE holder in an organisation can never be
    // suspended or revoked (change role, grant another owner first, or suspend the organisation instead).
    'organization_owner_roles' => [
        'transport_company' => 'transport_owner',
        'china_partner' => 'china_partner_admin',
        'customs_office' => 'customs_broker',
    ],

    // Audiences whose requests act inside ONE organisation (token.acting_organization_id applies).
    'organization_audiences' => ['broker_app', 'driver_app', 'transport_portal', 'china_partner_portal', 'storage_partner_portal'],
];
