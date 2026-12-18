<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use App\Modules\Forms\Services\FormAuthoringService;
use App\Modules\Quotes\Services\FeeRuleService;
use App\Modules\Services\Services\ServiceCatalogue;
use Illuminate\Support\Facades\DB;

/** Step 06 fixtures: live seeded services with a trivial published form, fee rules and ready-to-submit requests. */
trait BuildsShipments
{
    protected function trivialContent(): array
    {
        return ['sections' => [['key' => 'main', 'title' => ['en' => 'Main', 'ar' => 'رئيسي'], 'fields' => [
            ['key' => 'note', 'type' => 'text', 'label' => ['en' => 'Note', 'ar' => 'ملاحظة'], 'required' => false],
        ]]], 'conditions' => []];
    }

    /** Publishes a trivial form for a SEEDED service, binds it and activates the service. */
    protected function goLive(string $key, int $actor): void
    {
        $forms = app(FormAuthoringService::class);
        $catalogue = app(ServiceCatalogue::class);
        $serviceId = (int) DB::table('services')->where('key', $key)->where('country_code', 'SD')->value('id');
        $created = $forms->createDefinition(['key' => 'live-'.str_replace('_', '-', $key), 'name' => ['en' => 'Live', 'ar' => 'حي']], $this->trivialContent(), $actor);
        $forms->publish($created['version_id'], $actor);
        $catalogue->bindForm($serviceId, $created['definition_id'], $actor);
        $catalogue->setStatus($serviceId, 'active', $actor);
    }

    /** Publishes the SEEDED draft form of a service as it is (real fields, files included) and activates the service. */
    protected function goLiveSeeded(string $key, int $actor): void
    {
        $serviceId = (int) DB::table('services')->where('key', $key)->where('country_code', 'SD')->value('id');
        $definition = (int) DB::table('service_form_bindings')->where('service_id', $serviceId)->value('form_definition_id');
        $version = (int) DB::table('form_versions')->where('form_definition_id', $definition)->where('status', 'draft')->value('id');
        app(FormAuthoringService::class)->publish($version, $actor);
        app(ServiceCatalogue::class)->setStatus($serviceId, 'active', $actor);
    }

    /** @param list<string> $services */
    protected function liveCatalogue(array $services = ['sea_freight', 'customs_clearance', 'inland_transport', 'shipment_insurance']): void
    {
        $actor = $this->staff([], 'admin')->id;
        foreach (array_merge(['import_already_purchased'], $services) as $key) {
            $this->goLive($key, $actor);
        }
    }

    protected function feeRule(string $service, int $amountMinor, ?string $from = null, ?string $to = null): array
    {
        return app(FeeRuleService::class)->create([
            'service' => $service, 'country' => 'SD', 'currency' => 'SDG', 'amount_minor' => $amountMinor,
            'label' => ['en' => "Fee {$service}", 'ar' => "رسوم {$service}"], 'valid_from' => $from, 'valid_to' => $to,
        ], $this->staff([], 'admin')->id);
    }

    protected function fillForm(string $token, string $service): string
    {
        return (string) $this->sendAs($token, 'POST', "/api/v1/customer/services/{$service}/submissions", ['form_version' => 1, 'answers' => ['note' => 'x']])->assertStatus(201)->json('data.id');
    }

    /** A request with the given services, every form filled and attached, NOT yet submitted. @param list<string> $services */
    protected function draftRequest(string $token, array $services): string
    {
        $id = (string) $this->sendAs($token, 'POST', '/api/v1/customer/shipment-requests', ['entry_path' => 'already_purchased'])->assertStatus(201)->json('data.id');
        $this->sendAs($token, 'PUT', "/api/v1/customer/shipment-requests/{$id}/services", ['services' => $services])->assertOk();
        $this->sendAs($token, 'PUT', "/api/v1/customer/shipment-requests/{$id}/forms", ['submission_id' => $this->fillForm($token, 'import_already_purchased')])->assertOk();
        foreach ($services as $s) {
            $this->sendAs($token, 'PUT', "/api/v1/customer/shipment-requests/{$id}/forms", ['submission_id' => $this->fillForm($token, $s), 'service' => $s])->assertOk();
        }

        return $id;
    }

    /** Submitted, quote drafted, issued by staff. @param list<string> $services @return array{request: string, quote: string} */
    protected function issuedQuote(string $customerToken, string $staffToken, array $services = ['sea_freight', 'customs_clearance']): array
    {
        foreach ($services as $s) {
            if (DB::table('fee_rules')->join('services', 'services.id', '=', 'fee_rules.service_id')->where('services.key', $s)->doesntExist()) {
                $this->feeRule($s, 100_000);
            }
        }
        $id = $this->draftRequest($customerToken, $services);
        $this->sendAs($customerToken, 'POST', "/api/v1/customer/shipment-requests/{$id}/submit")->assertOk();
        $quote = (string) DB::table('customer_quotes')->where('request_id', $id)->value('id');
        $this->sendAs($staffToken, 'POST', "/api/v1/admin/quotes/{$quote}/issue")->assertOk();

        return ['request' => $id, 'quote' => $quote];
    }

    protected function customerToken(?User $user = null): string
    {
        return $this->loginAs($user ?? $this->customer(), 'customer_app');
    }

    protected function staffToken(string $role = 'admin'): string
    {
        return $this->loginAs($this->staff([], $role), 'staff_dashboard');
    }
}
