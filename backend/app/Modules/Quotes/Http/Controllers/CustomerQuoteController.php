<?php

declare(strict_types=1);

namespace App\Modules\Quotes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Quotes\Services\QuoteService;
use App\Modules\Roles\Authorization\ActingContextHolder;
use App\Modules\Roles\Support\AuthzException;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Flutter TrackingRepository.decideQuote: the customer sees issued quotes only and decides the PRICE (no money moves). */
class CustomerQuoteController extends Controller
{
    public function __construct(private readonly QuoteService $quotes, private readonly ActingContextHolder $holder)
    {
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->quotes->showForCustomer($this->ctx(), $id));
    }

    public function accept(string $id): JsonResponse
    {
        return ApiResponse::success($this->quotes->accept($this->ctx(), $id));
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:500']]);

        return ApiResponse::success($this->quotes->reject($this->ctx(), $id, $d['reason'] ?? null));
    }

    private function ctx(): \App\Modules\Roles\Authorization\ActingContext
    {
        return $this->holder->get() ?? throw new AuthzException('permission_denied', 403);
    }
}
