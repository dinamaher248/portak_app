<?php

declare(strict_types=1);

namespace App\Modules\Shipments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Quotes\Services\QuoteService;
use App\Modules\Roles\Authorization\ActingContext;
use App\Modules\Roles\Authorization\ActingContextHolder;
use App\Modules\Roles\Support\AuthzException;
use App\Modules\Services\Services\ServiceCatalogue;
use App\Modules\Shipments\Services\ShipmentRequestService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A customer's shipment requests (Flutter ShipmentRepository: drafts, saveDraft, deleteDraft, submit -> reference). */
class CustomerShipmentRequestController extends Controller
{
    public function __construct(private readonly ShipmentRequestService $requests, private readonly QuoteService $quotes, private readonly ActingContextHolder $holder)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'string', 'max:20'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return ApiResponse::success($this->requests->mineList($this->context(), $d['status'] ?? null, (int) ($d['limit'] ?? 50)));
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate(['entry_path' => ['required', 'string', 'in:'.implode(',', ServiceCatalogue::PATHS)]]);

        return ApiResponse::success($this->requests->create($this->context(), $d['entry_path']), null, 201);
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->requests->show($this->context(), $id));
    }

    public function services(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['services' => ['required', 'array', 'max:20'], 'services.*' => ['string', 'regex:/^[a-z][a-z0-9_]{1,59}$/']]);

        return ApiResponse::success($this->requests->selectServices($this->context(), $id, array_values($d['services'])));
    }

    /** `service` omitted = the request's root form. */
    public function attachForm(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['submission_id' => ['required', 'uuid'], 'service' => ['sometimes', 'nullable', 'string', 'regex:/^[a-z][a-z0-9_]{1,59}$/']]);

        return ApiResponse::success($this->requests->attachForm($this->context(), $id, $d['submission_id'], $d['service'] ?? null));
    }

    public function submit(string $id): JsonResponse
    {
        return ApiResponse::success($this->requests->submit($this->context(), $id));
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:200']]);

        return ApiResponse::success($this->requests->cancel($this->context(), $id, $d['reason'] ?? null));
    }

    public function quotes(string $id): JsonResponse
    {
        return ApiResponse::success($this->quotes->listForCustomer($this->context(), $id));
    }

    private function context(): ActingContext
    {
        return $this->holder->get() ?? throw new AuthzException('permission_denied', 403);
    }
}
