<?php

declare(strict_types=1);

namespace Tests\Feature\System;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsWithRuntimeRole;
use Tests\TestCase;

/** Step 04 / S5: countries and currencies (D4-08). */
final class ReferenceDataTest extends TestCase
{
    use InteractsWithRuntimeRole;
    use RefreshDatabase;

    public function test_sudan_and_the_sudanese_pound_are_seeded_and_public(): void
    {
        $countries = $this->getJson('/api/v1/reference/countries')->assertOk();
        $cache = (string) $countries->headers->get('Cache-Control'); // Symfony orders the directives itself
        $this->assertStringContainsString('public', $cache);
        $this->assertStringContainsString('max-age=3600', $cache);
        $this->assertContains('SD', collect($countries->json('data'))->pluck('code')->all());
        $sd = collect($countries->json('data'))->firstWhere('code', 'SD');
        $this->assertSame(['Sudan', 'السودان', '+249'], [$sd['name_en'], $sd['name_ar'], $sd['calling_code']]);

        $sdg = collect($this->getJson('/api/v1/reference/currencies')->assertOk()->json('data'))->firstWhere('code', 'SDG');
        $this->assertSame(2, $sdg['minor_unit_digits']);
        $this->assertSame('الجنيه السوداني', $sdg['name_ar']);
    }

    public function test_inactive_rows_are_not_listed(): void
    {
        DB::table('currencies')->where('code', 'SDG')->update(['is_active' => false]);

        $this->assertNotContains('SDG', collect($this->getJson('/api/v1/reference/currencies')->json('data'))->pluck('code')->all());
    }

    public function test_the_database_rejects_malformed_codes_and_digits_and_the_runtime_role_cannot_write(): void
    {
        $this->requirePostgres();
        $now = now();

        $this->assertDatabaseRefuses(fn () => DB::table('countries')->insert(['code' => 'sd', 'name_en' => 'x', 'name_ar' => 'x', 'calling_code' => '+1', 'created_at' => $now, 'updated_at' => $now]));
        $this->assertDatabaseRefuses(fn () => DB::table('currencies')->insert(['code' => 'ABC', 'name_en' => 'x', 'name_ar' => 'x', 'minor_unit_digits' => 9, 'created_at' => $now, 'updated_at' => $now]));

        $this->useRuntimeRole();
        $this->assertGreaterThan(0, DB::table('countries')->count(), 'the runtime role can read');
        $this->assertDatabaseRefuses(fn () => DB::table('countries')->insert(['code' => 'EG', 'name_en' => 'Egypt', 'name_ar' => 'مصر', 'calling_code' => '+20', 'created_at' => $now, 'updated_at' => $now]));
        $this->assertDatabaseRefuses(fn () => DB::table('currencies')->where('code', 'SDG')->update(['is_active' => false]));
        $this->assertDatabaseRefuses(fn () => DB::table('currencies')->where('code', 'SDG')->delete());
    }
}
