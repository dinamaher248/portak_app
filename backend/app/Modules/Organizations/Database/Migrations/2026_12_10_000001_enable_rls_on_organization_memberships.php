<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;

/*
| Step 03, D3-07: organization_memberships is the first RLS-protected table (it holds privilege data).
|
|  read  : the user's own rows (current user, or the subject whose authority is being evaluated), the acting
|          organisation's rows, or live platform access
|  write : ONLY the acting organisation's rows or live platform access. A user can never insert/update/delete their own
|          membership through their own identity (the application also forbids self-grants).
|
| Platform-scope and customer rows have organization_id NULL, so an organisation can never see or touch them.
*/
return new class extends Migration
{
    public function up(): void
    {
        $own = '(user_id = '.TenantRls::CURRENT_USER.' OR user_id = '.TenantRls::SUBJECT_USER.')';
        $inOrg = '(organization_id IS NOT NULL AND '.TenantRls::orgExpr('organization_id').')';
        $manage = '('.$inOrg.' OR '.TenantRls::PLATFORM.')';

        TenantRls::custom('organization_memberships', [
            'memberships_select' => ['SELECT', '('.$own.' OR '.$manage.')', null],
            'memberships_insert' => ['INSERT', null, $manage],
            'memberships_update' => ['UPDATE', $manage, $manage],
            'memberships_delete' => ['DELETE', $manage, null],
        ]);
    }

    public function down(): void
    {
        TenantRls::disable('organization_memberships');
    }
};
