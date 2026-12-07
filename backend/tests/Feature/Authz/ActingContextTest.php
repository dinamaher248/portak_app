<?php

declare(strict_types=1);

namespace Tests\Feature\Authz;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

final class ActingContextTest extends AuthzTestCase
{
    public function test_a_customer_has_a_platform_free_context(): void
    {
        $token = $this->loginCustomer($this->customer());

        $this->getAs($token, '/api/v1/auth/context')->assertOk()
            ->assertJsonPath('data.audience', 'customer_app')
            ->assertJsonPath('data.acting_organization', null)
            ->assertJsonPath('data.roles', ['customer'])
            ->assertJsonPath('data.permissions', []);
        $this->getAs($token, '/api/_p/customer')->assertOk();
    }

    public function test_exactly_one_eligible_organisation_is_selected_at_login(): void
    {
        $org = $this->organization();
        $user = $this->grant(User::factory()->create(), 'transport_owner', $org);

        $token = $this->loginAs($user, 'transport_portal');

        $this->getAs($token, '/api/v1/auth/context')->assertOk()
            ->assertJsonPath('data.acting_organization.id', $org->id)
            ->assertJsonPath('data.roles', ['transport_owner']);
        $this->assertSame($org->id, PersonalAccessToken::query()->firstOrFail()->acting_organization_id);
        $this->getAs($token, '/api/_p/items')->assertOk();
    }

    public function test_the_acting_organisation_is_never_a_token_ability(): void
    {
        $org = $this->organization();
        $user = $this->grant(User::factory()->create(), 'transport_owner', $org);
        $this->loginAs($user, 'transport_portal');

        $abilities = PersonalAccessToken::query()->firstOrFail()->abilities;
        $this->assertSame(['audience:transport_portal', 'second_factor:not_required'], $abilities);
    }

    public function test_with_several_organisations_nothing_is_selected_until_the_user_switches(): void
    {
        $a = $this->organization('transport_company', 'active', 'A');
        $b = $this->organization('transport_company', 'active', 'B');
        $user = $this->grant($this->grant(User::factory()->create(), 'transport_owner', $a), 'transport_dispatcher', $b);
        $token = $this->loginAs($user, 'transport_portal');

        $this->assertNull(PersonalAccessToken::query()->firstOrFail()->acting_organization_id);
        $this->getAs($token, '/api/_p/items')->assertStatus(403)->assertJsonPath('code', 'acting_organization_required');
        $this->getAs($token, '/api/v1/auth/context')->assertOk()->assertJsonCount(2, 'data.available_organizations')->assertJsonPath('data.permissions', []);

        $this->sendAs($token, 'PUT', '/api/v1/auth/acting-organization', ['organization_id' => $b->id])->assertOk()
            ->assertJsonPath('data.acting_organization.id', $b->id);
        // Dispatcher in B: read yes, write no (permissions come from the role in THE ACTING organisation only).
        $this->getAs($token, '/api/_p/items')->assertOk();
        $this->sendAs($token, 'POST', '/api/_p/items', ['name' => 'x'])->assertStatus(403)->assertJsonPath('code', 'permission_denied');

        $this->sendAs($token, 'PUT', '/api/v1/auth/acting-organization', ['organization_id' => $a->id])->assertOk();
        $this->sendAs($token, 'POST', '/api/_p/items', ['name' => 'x'])->assertOk();

        $this->sendAs($token, 'DELETE', '/api/v1/auth/acting-organization')->assertOk()->assertJsonPath('data.acting_organization', null);
        $this->getAs($token, '/api/_p/items')->assertStatus(403)->assertJsonPath('code', 'acting_organization_required');
    }

    public function test_switching_to_a_non_member_organisation_is_a_404_and_changes_nothing(): void
    {
        $mine = $this->organization('transport_company', 'active', 'Mine');
        $other = $this->organization('transport_company', 'active', 'Other');
        $user = $this->grant(User::factory()->create(), 'transport_owner', $mine);
        $token = $this->loginAs($user, 'transport_portal');

        $this->sendAs($token, 'PUT', '/api/v1/auth/acting-organization', ['organization_id' => $other->id])->assertStatus(404);
        $this->sendAs($token, 'PUT', '/api/v1/auth/acting-organization', ['organization_id' => 999999])->assertStatus(404);
        $this->assertSame($mine->id, PersonalAccessToken::query()->firstOrFail()->acting_organization_id);
    }

    public function test_switching_is_not_applicable_to_audiences_without_organisations(): void
    {
        $org = $this->organization();
        $customer = $this->customer();
        $token = $this->loginCustomer($customer);

        $this->sendAs($token, 'PUT', '/api/v1/auth/acting-organization', ['organization_id' => $org->id])
            ->assertStatus(422)->assertJsonPath('code', 'acting_organization_not_applicable');
    }

    public function test_a_switch_only_changes_the_current_token(): void
    {
        $a = $this->organization('transport_company', 'active', 'A');
        $b = $this->organization('transport_company', 'active', 'B');
        $user = $this->grant($this->grant(User::factory()->create(), 'transport_owner', $a), 'transport_owner', $b);
        $first = $this->loginAs($user, 'transport_portal');
        $second = $this->loginAs($user, 'transport_portal');

        $this->sendAs($first, 'PUT', '/api/v1/auth/acting-organization', ['organization_id' => $a->id])->assertOk();

        $this->getAs($second, '/api/_p/items')->assertStatus(403)->assertJsonPath('code', 'acting_organization_required');
    }

    public function test_selecting_an_organisation_without_membership_grants_nothing(): void
    {
        $mine = $this->organization('transport_company', 'active', 'Mine');
        $foreign = $this->organization('transport_company', 'active', 'Foreign');
        $user = $this->grant(User::factory()->create(), 'transport_owner', $mine);
        $token = $this->loginAs($user, 'transport_portal');

        // Forge the selection straight in the database.
        DB::table('personal_access_tokens')->update(['acting_organization_id' => $foreign->id]);

        $this->getAs($token, '/api/_p/items')->assertStatus(403)->assertJsonPath('code', 'acting_organization_invalid');
        $this->assertNull(PersonalAccessToken::query()->firstOrFail()->acting_organization_id, 'invalid selection is cleared');
    }

    public function test_roles_count_only_when_valid_for_the_token_audience(): void
    {
        // R8: an independent driver is owner AND driver of one organisation.
        $org = $this->organization();
        $user = $this->grant($this->grant(User::factory()->create(), 'transport_owner', $org), 'driver', $org);

        $portal = $this->loginAs($user, 'transport_portal');
        $driver = $this->loginAs($user, 'driver_app');

        $this->getAs($portal, '/api/v1/auth/context')->assertJsonPath('data.roles', ['transport_owner']);
        $this->getAs($driver, '/api/v1/auth/context')->assertJsonPath('data.roles', ['driver']);
        $this->getAs($portal, '/api/_p/items')->assertOk();
        // The owner's permissions must NOT leak into the driver_app token.
        $this->getAs($driver, '/api/_p/driver-items')->assertStatus(403)->assertJsonPath('code', 'permission_denied');
    }

    public function test_forged_organisation_hints_in_headers_query_or_body_are_ignored(): void
    {
        $mine = $this->organization('transport_company', 'active', 'Mine');
        $other = $this->organization('transport_company', 'active', 'Other');
        $this->item($other, 'secret');
        $mineItem = $this->item($mine, 'mine');
        $user = $this->grant(User::factory()->create(), 'transport_owner', $mine);
        $token = $this->loginAs($user, 'transport_portal');

        $headers = ['X-Acting-Organization' => (string) $other->id, 'X-Organization-Id' => (string) $other->id];
        $this->sendAs($token, 'GET', '/api/_p/items?organization_id='.$other->id.'&acting_organization_id='.$other->id, [], $headers)
            ->assertOk()->assertExactJson(['mine']);

        $created = $this->sendAs($token, 'POST', '/api/_p/items', ['name' => 'n', 'organization_id' => $other->id], $headers)->assertOk();
        $this->assertSame($mine->id, $created->json('organization_id'));
        $this->assertNotNull($mineItem);
    }

    public function test_an_account_suspended_after_login_is_refused_on_the_next_request(): void
    {
        $user = $this->customer();
        $token = $this->loginCustomer($user);
        $user->forceFill(['status' => 'suspended'])->save();

        $this->getAs($token, '/api/v1/auth/me')->assertStatus(403)->assertJsonPath('code', 'account_suspended');
        $this->getAs($token, '/api/_p/customer')->assertStatus(403)->assertJsonPath('code', 'account_suspended');
    }

    public function test_every_authorization_error_code_is_translated_in_english_and_arabic(): void
    {
        $codes = [
            'acting_organization_required', 'acting_organization_invalid', 'acting_organization_not_applicable', 'audience_not_eligible',
            'permission_denied', 'permission_not_grantable', 'membership_exists', 'last_super_admin', 'invalid_status_transition',
            'already_revoked', 'role_not_found', 'role_organization_mismatch', 'organization_unavailable', 'self_membership_change', 'user_exists',
        ];

        foreach (['en', 'ar'] as $locale) {
            $strings = require base_path("lang/$locale/api.php");
            foreach ($codes as $code) {
                $this->assertNotEmpty($strings['authz'][$code] ?? null, "missing $locale authz.$code");
            }
        }
    }
}
