<?php

declare(strict_types=1);

namespace App\Modules\Quotes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Quotes\Services\FeeRuleService;
use App\Modules\Quotes\Services\QuoteService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Staff: quote drafting/issuing and fee rules. */
class AdminQuoteController extends Controller
{
    public function __construct(private readonly QuoteService $quotes, private readonly FeeRuleService $rules)
    {
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->quotes->showForStaff($id));
    }

    public function newVersion(Request $request, string $requestId): JsonResponse
    {
        return ApiResponse::success($this->quotes->newVersion($requestId, $this->actor($request)), null, 201);
    }

    public function replaceLines(Request $request, string $id): JsonResponse
    {
        $d = $request->validate([
            'lines' => ['required', 'array', 'max:'.config('portak_shipments.quote.max_lines')],
            'lines.*.service' => ['sometimes', 'nullable', 'string', 'regex:/^[a-z][a-z0-9_]{1,59}$/'],
            'lines.*.description' => ['required', 'array'], 'lines.*.description.en' => ['required', 'string', 'max:200'], 'lines.*.description.ar' => ['sometimes', 'string', 'max:200'],
            'lines.*.amount_minor' => ['required', 'integer', 'min:0', 'max:'.FeeRuleService::MAX_MINOR],
        ]);

        return ApiResponse::success($this->quotes->replaceLines($id, $d['lines'], $this->actor($request)));
    }

    /** Adds local-cost lines to a draft without touching the existing ones (Path 1 keeps its sourcing line). */
    public function appendLines(Request $request, string $id): JsonResponse
    {
        $d = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:'.config('portak_shipments.quote.max_lines')],
            'lines.*.service' => ['sometimes', 'nullable', 'string', 'regex:/^[a-z][a-z0-9_]{1,59}$/'],
            'lines.*.description' => ['required', 'array'], 'lines.*.description.en' => ['required', 'string', 'max:200'], 'lines.*.description.ar' => ['sometimes', 'string', 'max:200'],
            'lines.*.amount_minor' => ['required', 'integer', 'min:0', 'max:'.FeeRuleService::MAX_MINOR],
        ]);

        return ApiResponse::success($this->quotes->appendLines($id, $d['lines'], $this->actor($request)));
    }

    public function rebuild(Request $request, string $id): JsonResponse
    {
        return ApiResponse::success($this->quotes->rebuildFromRules($id, $this->actor($request)));
    }

    public function issue(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['validity_days' => ['sometimes', 'integer', 'min:1', 'max:60']]);

        return ApiResponse::success($this->quotes->issue($id, $this->actor($request), $d['validity_days'] ?? null));
    }

    public function withdraw(Request $request, string $id): JsonResponse
    {
        return ApiResponse::success($this->quotes->withdraw($id, $this->actor($request)));
    }

    // ---- fee rules

    public function rules(Request $request): JsonResponse
    {
        $d = $request->validate(['service' => ['sometimes', 'string', 'max:60'], 'country' => ['sometimes', 'string', 'size:2'], 'status' => ['sometimes', 'in:active,inactive']]);

        return ApiResponse::success($this->rules->list($d['service'] ?? null, $d['country'] ?? null, $d['status'] ?? null));
    }

    public function storeRule(Request $request): JsonResponse
    {
        $d = $request->validate([
            'service' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,59}$/'], 'country' => ['required', 'string', 'size:2'], 'currency' => ['required', 'string', 'size:3'],
            'amount_minor' => ['required', 'integer', 'min:1', 'max:'.FeeRuleService::MAX_MINOR],
            'label' => ['required', 'array'], 'label.en' => ['required', 'string', 'max:200'], 'label.ar' => ['sometimes', 'string', 'max:200'],
            'valid_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'valid_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
        ]);

        return ApiResponse::success($this->rules->create($d, $this->actor($request)), null, 201);
    }

    public function updateRule(Request $request, int $rule): JsonResponse
    {
        $d = $request->validate([
            'amount_minor' => ['sometimes', 'integer', 'min:1', 'max:'.FeeRuleService::MAX_MINOR],
            'label' => ['sometimes', 'array'], 'label.en' => ['required_with:label', 'string', 'max:200'], 'label.ar' => ['sometimes', 'string', 'max:200'],
            'valid_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'valid_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        return ApiResponse::success($this->rules->update($rule, $d, $this->actor($request)));
    }

    public function ruleStatus(Request $request, int $rule): JsonResponse
    {
        $d = $request->validate(['status' => ['required', 'in:active,inactive']]);

        return ApiResponse::success($this->rules->setStatus($rule, $d['status'], $this->actor($request)));
    }

    private function actor(Request $request): int
    {
        return (int) $request->user()->getKey();
    }
}
