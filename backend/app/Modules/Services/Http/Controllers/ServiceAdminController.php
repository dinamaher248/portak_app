<?php

declare(strict_types=1);

namespace App\Modules\Services\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Services\Services\ServiceCatalogue;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Staff management of the service catalogue (permissions in routes; mutations need a verified second factor). */
class ServiceAdminController extends Controller
{
    public function __construct(private readonly ServiceCatalogue $catalogue)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['country' => ['sometimes', 'string', 'size:2'], 'status' => ['sometimes', 'in:draft,active,retired'], 'kind' => ['sometimes', 'in:request_type,fulfilment_service']]);

        return ApiResponse::success($this->catalogue->adminList($f['country'] ?? null, $f['status'] ?? null, $f['kind'] ?? null));
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate([
            'key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,59}$/'],
            'kind' => ['required', 'in:request_type,fulfilment_service'],
            'country' => ['required', 'string', 'size:2'],
            'name' => ['required', 'array:en,ar'], 'name.en' => ['required', 'string', 'max:150'], 'name.ar' => ['required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'array:en,ar'], 'description.en' => ['sometimes', 'string', 'max:1000'], 'description.ar' => ['sometimes', 'string', 'max:1000'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ]);
        $id = $this->catalogue->create($d, (int) $request->user()->getKey());

        return ApiResponse::success(['id' => $id], null, 201);
    }

    public function update(Request $request, int $service): JsonResponse
    {
        $d = $request->validate([
            'name' => ['sometimes', 'array:en,ar'], 'name.en' => ['required_with:name', 'string', 'max:150'], 'name.ar' => ['required_with:name', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'array:en,ar'], 'description.en' => ['sometimes', 'string', 'max:1000'], 'description.ar' => ['sometimes', 'string', 'max:1000'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ]);
        $this->catalogue->update($service, $d, (int) $request->user()->getKey());

        return ApiResponse::success(['id' => $service]);
    }

    public function activate(Request $request, int $service): JsonResponse
    {
        $this->catalogue->setStatus($service, 'active', (int) $request->user()->getKey());

        return ApiResponse::success(['id' => $service, 'status' => 'active']);
    }

    public function retire(Request $request, int $service): JsonResponse
    {
        $this->catalogue->setStatus($service, 'retired', (int) $request->user()->getKey());

        return ApiResponse::success(['id' => $service, 'status' => 'retired']);
    }

    public function bindForm(Request $request, int $service): JsonResponse
    {
        $d = $request->validate(['form_definition_id' => ['required', 'integer', 'min:1']]);
        $this->catalogue->bindForm($service, (int) $d['form_definition_id'], (int) $request->user()->getKey());

        return ApiResponse::success(['id' => $service, 'form_definition_id' => (int) $d['form_definition_id']]);
    }

    public function setPath(Request $request, int $service, string $path): JsonResponse
    {
        validator(['path' => $path] + $request->all(), [
            'path' => ['required', Rule::in(ServiceCatalogue::PATHS)], 'mode' => ['required', Rule::in(ServiceCatalogue::MODES)],
        ])->validate();
        $this->catalogue->setPathMode($service, $path, (string) $request->input('mode'), (int) $request->user()->getKey());

        return ApiResponse::success(['id' => $service, 'entry_path' => $path, 'mode' => $request->input('mode')]);
    }
}
