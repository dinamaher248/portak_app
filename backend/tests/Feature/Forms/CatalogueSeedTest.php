<?php

declare(strict_types=1);

namespace Tests\Feature\Forms;

use App\Modules\Forms\Services\FormAuthoringService;
use App\Modules\Services\Services\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Step 05 / D5-03: the PROPOSED catalogue arrives inactive, idempotent, and every seeded form is publishable. */
final class CatalogueSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_migration_seeds_inactive_services_with_draft_forms(): void
    {
        $services = DB::table('services')->orderBy('sort')->get();
        $this->assertSame(
            ['import_new_importer', 'import_already_shipped', 'import_already_purchased', 'sea_freight', 'customs_clearance', 'inland_transport', 'shipment_insurance', 'shipment_follow_up'],
            $services->pluck('key')->all(),
        );
        $this->assertSame(['draft'], $services->pluck('status')->unique()->values()->all(), 'nothing is customer-visible (O28)');
        $this->assertSame(['SD'], $services->pluck('country_code')->unique()->values()->all());
        $this->assertSame(3, $services->where('kind', 'request_type')->count());
        $this->assertSame(8, DB::table('service_form_bindings')->count());
        $this->assertSame(0, DB::table('form_versions')->where('status', '!=', 'draft')->count());
        $this->assertSame(0, DB::table('audit_logs')->count(), 'system seeding is not an authority action');
    }

    public function test_sync_is_idempotent_and_never_overwrites(): void
    {
        DB::table('services')->where('key', 'sea_freight')->update(['sort' => 999]);
        $before = DB::table('services')->count();

        $this->assertSame(['services' => 0, 'forms' => 0], app(CatalogueSeeder::class)->sync('SD'));
        $this->assertSame($before, DB::table('services')->count());
        $this->assertSame(999, (int) DB::table('services')->where('key', 'sea_freight')->value('sort'));

        $this->artisan('portak:catalogue:sync', ['country' => 'SD'])->expectsOutput('Created 0 service(s) and 0 draft form(s).')->assertExitCode(0);
        $this->assertSame(['services' => 0, 'forms' => 0], app(CatalogueSeeder::class)->sync('ZZ'), 'unknown country: nothing happens');
    }

    public function test_a_missing_service_is_recreated_without_touching_its_form(): void
    {
        $id = DB::table('services')->where('key', 'inland_transport')->value('id');
        DB::table('service_form_bindings')->where('service_id', $id)->delete();
        DB::table('service_entry_paths')->where('service_id', $id)->delete();
        DB::table('services')->where('id', $id)->delete();

        $this->assertSame(['services' => 1, 'forms' => 0], app(CatalogueSeeder::class)->sync('SD'));
        $this->assertSame(1, DB::table('form_definitions')->where('key', 'service-inland-transport')->count());
    }

    public function test_every_seeded_form_is_valid_and_can_be_published(): void
    {
        $forms = app(FormAuthoringService::class);
        foreach (DB::table('form_versions')->where('status', 'draft')->get() as $version) {
            $result = $forms->publish((int) $version->id, 1);
            $this->assertMatchesRegularExpression('/^sha256:[0-9a-f]{64}$/', $result['checksum']);
        }
        $this->assertSame(8, DB::table('form_versions')->where('status', 'published')->count());
    }

    public function test_the_customs_clearance_form_matches_the_flutter_contract(): void
    {
        // docs/api_readiness_report.md: path 3 asks for factory name and invoice number when customs clearance is chosen.
        $keys = DB::table('form_fields as f')->join('form_versions as v', 'v.id', '=', 'f.form_version_id')->join('form_definitions as d', 'd.id', '=', 'v.form_definition_id')
            ->where('d.key', 'service-customs-clearance')->pluck('f.key')->all();

        $this->assertContains('factory_name', $keys);
        $this->assertContains('invoice_number', $keys);
        $this->assertContains('commercial_invoice', $keys);
    }
}
