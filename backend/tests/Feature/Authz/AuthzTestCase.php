<?php

declare(strict_types=1);

namespace Tests\Feature\Authz;

use App\Models\User;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Auth\Services\TokenIssuer;
use App\Modules\Roles\Authorization\ActingContext;
use App\Modules\Roles\Authorization\ActingContextResolver;
use App\Modules\Roles\Services\RoleCatalogSynchronizer;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\Feature\Auth\AuthTestCase;
use Tests\Support\TenantProbeItem;

/**
 * Adds a tenant probe table, test-only routes using the REAL middleware chain, probe permissions and
 * all audiences as issuable (production keeps customer_app + staff_dashboard only, D-07).
 */
abstract class AuthzTestCase extends AuthTestCase
{
    /** Real chain, in the documented order. */
    protected const ORG_CHAIN = ['api', 'auth:sanctum', 'token.audience:transport_portal', 'account.active', 'rls.session', 'acting.organization'];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'portak_auth.issuable_audiences' => Audience::values(),
            'portak_authorization.permissions' => (array) config('portak_authorization.permissions') + ['probe.read' => false, 'probe.write' => false],
            'portak_authorization.role_permissions' => array_merge((array) config('portak_authorization.role_permissions'), [
                'transport_owner' => array_merge((array) (config('portak_authorization.role_permissions')['transport_owner'] ?? []), ['probe.read', 'probe.write']),
                'transport_dispatcher' => ['probe.read'],
                // The grant ceiling (hard rule 4) means an admin may only grant roles whose permissions it holds.
                'admin' => array_merge((array) (config('portak_authorization.role_permissions')['admin'] ?? []), ['probe.read', 'probe.write']),
            ]),
        ]);
        app(RoleCatalogSynchronizer::class)->sync();

        Schema::create('tenant_probe_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->string('name');
            $table->timestamps();
        });

        Route::middleware([...self::ORG_CHAIN, 'permission:probe.read'])->get('/api/_p/items', fn () => TenantProbeItem::query()->orderBy('id')->pluck('name'));
        Route::middleware([...self::ORG_CHAIN, 'permission:probe.read'])->get('/api/_p/items/{item}', fn (TenantProbeItem $item) => $item->only(['id', 'name']));
        Route::middleware([...self::ORG_CHAIN, 'permission:probe.write'])->post('/api/_p/items', function (\Illuminate\Http\Request $r) {
            // Deliberately passes client input through: the scope must still stamp the acting organisation.
            return TenantProbeItem::query()->create($r->only(['name', 'organization_id']))->only(['id', 'organization_id']);
        });
        Route::middleware([...self::ORG_CHAIN, 'permission:probe.write'])->put('/api/_p/items/{item}', function (TenantProbeItem $item, \Illuminate\Http\Request $r) {
            $item->update($r->only(['name']));

            return $item->only(['id', 'name']);
        });
        Route::middleware([...self::ORG_CHAIN, 'permission:probe.write'])->delete('/api/_p/items/{item}', function (TenantProbeItem $item) {
            $item->delete();

            return ['deleted' => true];
        });
        Route::middleware(['api', 'auth:sanctum', 'token.audience:driver_app', 'account.active', 'rls.session', 'acting.organization', 'permission:probe.read'])->get('/api/_p/driver-items', fn () => ['ok' => true]);
        Route::middleware(['api', 'auth:sanctum', 'token.audience:staff_dashboard', 'account.active', 'rls.session', 'acting.organization', 'permission:organizations.organization.read'])->get('/api/_p/staff-orgs', fn () => ['ok' => true]);
        Route::middleware(['api', 'auth:sanctum', 'token.audience:staff_dashboard', 'account.active', 'rls.session', 'acting.organization', 'permission:probe.read'])->get('/api/_p/staff-probe', fn () => ['ok' => true]);
        foreach (['customer_app' => 'customer', 'staff_dashboard' => 'staff', 'transport_portal' => 'transport'] as $audience => $name) {
            Route::middleware(['api', 'auth:sanctum', 'token.audience:'.$audience, 'account.active', 'rls.session', 'acting.organization'])
                ->get('/api/_p/rls-settings-'.$name, fn () => [
                    'settings' => (array) \Illuminate\Support\Facades\DB::selectOne(
                        "select current_setting('app.current_user', true) as current_user_id, current_setting('app.current_org', true) as current_org, current_setting('app.audience', true) as audience, current_setting('app.platform_access', true) as platform_access, current_setting('app.subject_user', true) as subject_user"
                    ),
                    'level' => \Illuminate\Support\Facades\DB::transactionLevel(),
                ]);
        }
        Route::middleware(['api', 'auth:sanctum', 'token.audience:customer_app', 'account.active', 'rls.session', 'acting.organization'])->get('/api/_p/customer', fn () => ['ok' => true]);
    }

    /** Real OTP login for an audience; returns the plain token. */
    protected function loginAs(User $user, string $audience): string
    {
        if ($audience === 'staff_dashboard') {
            // Staff always complete a second factor (D-06): drive the real flow with the fake verifier.
            $this->bindFakeVerifier();
            [$id, $proof] = $this->startStaffLogin($user);

            return (string) $this->postJson('/api/v1/auth/second-factor/verify', ['auth_challenge_id' => $id, 'proof' => $proof])->assertOk()->json('data.token');
        }

        $code = $this->requestCode($user->phone, $audience);

        return (string) $this->verifyCode($user->phone, $code, $audience)->assertOk()->json('data.token');
    }

    /** Sanctum caches the resolved user per app instance; reset so each call authenticates its own token. */
    protected function getAs(string $token, string $uri)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson($uri);
    }

    protected function sendAs(string $token, string $method, string $uri, array $data = [], array $headers = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->withHeaders($headers)->json($method, $uri, $data);
    }

    /** A live ActingContext for a user on an audience (real token + real resolver). */
    protected function contextFor(User $user, Audience $audience): ActingContext
    {
        $token = app(TokenIssuer::class)->issue($user, $audience, \App\Modules\Auth\Enums\Assurance::NotRequired, 'ctx')->accessToken;

        return app(ActingContextResolver::class)->resolve($user, $token, $audience);
    }

    protected function item(\App\Modules\Organizations\Models\Organization $org, string $name): int
    {
        return (int) \Illuminate\Support\Facades\DB::table('tenant_probe_items')->insertGetId([
            'organization_id' => $org->getKey(), 'name' => $name, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
