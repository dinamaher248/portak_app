<?php

declare(strict_types=1);

namespace App\Modules\Forms\Services;

use App\Modules\Forms\Engine\FormSchema;
use App\Support\Api\ApiDomainException;
use Illuminate\Support\Facades\DB;

/** Finds the form a customer must render for a service: the ACTIVE service's bound definition, published version. */
final class FormCatalogue
{
    /** @return array{service: object, version: object, schema: array<string, mixed>} */
    public function forService(string $serviceKey, string $country): array
    {
        $service = DB::table('services')->where('key', $serviceKey)->where('country_code', strtoupper($country))->where('status', 'active')->first();
        $version = $service === null ? null : DB::table('service_form_bindings as b')
            ->join('form_versions as v', 'v.form_definition_id', '=', 'b.form_definition_id')
            ->where('b.service_id', $service->id)->where('v.status', 'published')->select('v.*')->first();

        if ($service === null || $version === null) {
            throw new ApiDomainException('form_not_available', 404, __('api.forms.form_not_available'));
        }

        return ['service' => $service, 'version' => $version, 'schema' => FormSchema::load((int) $version->id)];
    }
}
