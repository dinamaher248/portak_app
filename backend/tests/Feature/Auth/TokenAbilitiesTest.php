<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Auth\Enums\Assurance;
use App\Modules\Auth\Enums\Audience;
use App\Modules\Auth\Services\TokenIssuer;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Exact-ability enforcement. The routes below exist only in tests and use the real middleware aliases.
 * A wildcard token must never satisfy an audience or assurance check.
 */
final class TokenAbilitiesTest extends AuthTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', 'auth:sanctum', 'token.audience:customer_app'])->get('/api/_t/customer', fn () => ['ok' => true]);
        Route::middleware(['api', 'auth:sanctum', 'token.audience:staff_dashboard'])->get('/api/_t/staff', fn () => ['ok' => true]);
        Route::middleware(['api', 'auth:sanctum', 'token.audience:staff_dashboard', 'second_factor.verified'])->get('/api/_t/staff-verified', fn () => ['ok' => true]);
        Route::middleware(['api', 'auth:sanctum', 'second_factor.verified'])->get('/api/_t/verified-any', fn () => ['ok' => true]);
    }

    /** Sanctum's guard caches the resolved user per app instance; reset it so each call authenticates its own token. */
    private function getAs(string $token, string $uri): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson($uri);
    }

    private function tokenWith(User $user, array $abilities): string
    {
        return $user->createToken('t', $abilities)->plainTextToken;
    }

    public function test_token_issuer_produces_exactly_two_abilities_and_never_a_wildcard(): void
    {
        $issuer = app(TokenIssuer::class);
        $user = $this->customer();

        foreach (Audience::cases() as $audience) {
            foreach (Assurance::cases() as $assurance) {
                $abilities = $issuer->issue($user, $audience, $assurance, 'd')->accessToken->abilities;
                $this->assertSame([$audience->ability(), $assurance->ability()], $abilities);
                $this->assertNotContains('*', $abilities);
            }
        }
    }

    public function test_a_correct_token_passes(): void
    {
        $user = $this->customer();
        $token = $this->tokenWith($user, ['audience:customer_app', 'second_factor:not_required']);

        $this->getAs($token, '/api/_t/customer')->assertOk();
    }

    public function test_wrong_audience_is_rejected(): void
    {
        $user = $this->customer();
        $token = $this->tokenWith($user, ['audience:customer_app', 'second_factor:not_required']);
        $this->getAs($token, '/api/_t/staff')->assertStatus(403)->assertJsonPath('code', 'audience_mismatch');

        $staff = $this->staff();
        $token = $this->tokenWith($staff, ['audience:staff_dashboard', 'second_factor:verified']);
        $this->getAs($token, '/api/_t/customer')->assertStatus(403)->assertJsonPath('code', 'audience_mismatch');
    }

    /** @return array<string, array{list<mixed>}> */
    public static function malformedAbilitySets(): array
    {
        return [
            'wildcard only' => [['*']],
            'wildcard with audience' => [['*', 'audience:customer_app']],
            'wildcard with both' => [['*', 'audience:customer_app', 'second_factor:verified']],
            'audience only' => [['audience:customer_app']],
            'assurance only' => [['second_factor:verified']],
            'empty' => [[]],
            'duplicate audience' => [['audience:customer_app', 'audience:customer_app']],
            'two audiences' => [['audience:customer_app', 'audience:staff_dashboard']],
            'two assurances' => [['second_factor:verified', 'second_factor:bypassed']],
            'extra ability' => [['audience:customer_app', 'second_factor:verified', 'orders:read']],
            'unknown audience' => [['audience:nobody', 'second_factor:verified']],
            'unknown assurance' => [['audience:customer_app', 'second_factor:maybe']],
            'non-string ability' => [['audience:customer_app', 7]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('malformedAbilitySets')]
    public function test_malformed_ability_sets_are_rejected_by_every_check(array $abilities): void
    {
        $user = User::factory()->internal()->create();
        $token = $this->tokenWith($user, $abilities);

        foreach (['/api/_t/customer', '/api/_t/staff', '/api/_t/staff-verified', '/api/_t/verified-any', '/api/v1/auth/me'] as $uri) {
            $this->getAs($token, $uri)->assertStatus(403)->assertJsonPath('code', 'token_invalid_abilities');
        }
    }

    public function test_a_wildcard_token_is_not_a_super_token_even_for_sanctum_itself(): void
    {
        // Documents WHY custom checks exist: Sanctum's own tokenCan() treats "*" as matching everything.
        $user = $this->staff();
        $token = $user->createToken('t', ['*'])->accessToken;
        $this->assertTrue($token->can('second_factor:verified'));

        $plain = $this->tokenWith($user, ['*']);
        $this->getAs($plain, '/api/_t/staff-verified')->assertStatus(403);
    }

    public function test_bypassed_and_not_required_tokens_never_pass_the_verified_check_even_for_internal_users(): void
    {
        $internal = $this->staff();
        $customer = $this->customer();

        foreach (['second_factor:bypassed', 'second_factor:not_required'] as $assurance) {
            $token = $this->tokenWith($internal, ['audience:staff_dashboard', $assurance]);
            $this->getAs($token, '/api/_t/staff')->assertOk();                                   // audience ok
            $this->getAs($token, '/api/_t/staff-verified')->assertStatus(403)->assertJsonPath('code', 'second_factor_required');
            $this->getAs($token, '/api/_t/verified-any')->assertStatus(403)->assertJsonPath('code', 'second_factor_required');
        }

        $token = $this->tokenWith($customer, ['audience:customer_app', 'second_factor:not_required']);
        $this->getAs($token, '/api/_t/verified-any')->assertStatus(403)->assertJsonPath('code', 'second_factor_required');
    }

    public function test_only_the_verified_ability_passes_the_verified_check(): void
    {
        $staff = $this->staff();
        $token = $this->tokenWith($staff, ['audience:staff_dashboard', 'second_factor:verified']);

        $this->getAs($token, '/api/_t/staff-verified')->assertOk();
    }

    public function test_an_expired_token_is_unauthenticated(): void
    {
        $user = $this->customer();
        $token = $user->createToken('t', ['audience:customer_app', 'second_factor:not_required'], now()->addMinute())->plainTextToken;

        $this->travel(2)->minutes();

        $this->getAs($token, '/api/_t/customer')->assertStatus(401);
    }

    public function test_session_endpoints_require_a_token(): void
    {
        foreach (['/api/v1/auth/me', '/api/v1/auth/devices'] as $uri) {
            $this->getJson($uri)->assertStatus(401);
        }
    }

    public function test_no_route_uses_sanctums_wildcard_aware_ability_middleware(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                $name = is_string($middleware) ? $middleware : '';
                $this->assertDoesNotMatchRegularExpression(
                    '/^(abilities|ability)(:|$)|CheckAbilities|CheckForAnyAbility/',
                    $name,
                    'Route '.$route->uri().' uses a wildcard-aware ability middleware',
                );
            }
        }
    }

    public function test_application_code_never_calls_token_can_or_token_cant(): void
    {
        $offenders = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php' && preg_match('/->\s*(tokenCan|tokenCant)\s*\(/', (string) file_get_contents($file->getPathname())) === 1) {
                $offenders[] = $file->getPathname();
            }
        }

        $this->assertSame([], $offenders, 'tokenCan()/tokenCant() treat the wildcard as match-all; use the exact middleware instead.');
    }

    public function test_login_tokens_in_the_database_never_contain_a_wildcard(): void
    {
        $user = $this->customer();
        $this->loginCustomer($user);

        foreach (PersonalAccessToken::query()->get() as $token) {
            $this->assertNotContains('*', $token->abilities);
            $this->assertCount(2, $token->abilities);
        }
    }
}
