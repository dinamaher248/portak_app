<?php

/*
| Row-level security coverage (Step 03). Any table that has one of these tenant columns MUST have RLS enabled,
| forced and at least one policy, or be listed in `exempt` with a written reason. tests/Feature/Rls/RlsCoverageTest
| enforces this against the live schema, so a new business module cannot ship a tenant table without RLS.
*/
return [
    'tenant_columns' => ['organization_id', 'owner_user_id'],

    // table => reason (reviewed by a human; keep empty unless truly justified)
    'exempt' => [
        'organization_memberships' => 'TEMPORARY (S3 only): protected in S4 of Step 03.',
    ],
];
