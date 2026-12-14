<?php

declare(strict_types=1);

namespace App\Modules\Services\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Forms\Services\FormCatalogue;
use App\Modules\Services\Services\ServiceCatalogue;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What a customer can choose and fill in: active services with a published form, for one country (default Sudan). */
class CustomerCatalogueController extends Controller
{
    public function __construct(private readonly ServiceCatalogue $catalogue, private readonly FormCatalogue $forms)
    {
    }

    public function services(Request $request): JsonResponse
    {
        $data = $request->validate(['country' => ['sometimes', 'string', 'size:2'], 'path' => ['sometimes', 'string', 'in:'.implode(',', ServiceCatalogue::PATHS)]]);

        return ApiResponse::success($this->catalogue->customerServices($this->country($data), $data['path'] ?? null));
    }

    public function importPaths(Request $request): JsonResponse
    {
        $data = $request->validate(['country' => ['sometimes', 'string', 'size:2']]);

        return ApiResponse::success($this->catalogue->importPaths($this->country($data)));
    }

    public function form(Request $request, string $service): JsonResponse
    {
        $data = $request->validate(['country' => ['sometimes', 'string', 'size:2']]);
        $form = $this->forms->forService($service, $this->country($data));

        return ApiResponse::success([
            'service' => ['key' => $form['service']->key, 'name' => json_decode((string) $form['service']->name, true)],
            'form' => $form['schema'],
        ]);
    }

    /** @param array<string, mixed> $data */
    private function country(array $data): string
    {
        return strtoupper((string) ($data['country'] ?? config('portak_forms.default_country')));
    }
}
