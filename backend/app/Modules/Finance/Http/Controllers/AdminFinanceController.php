<?php

declare(strict_types=1);

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Services\ChargeService;
use App\Modules\Finance\Services\DepositService;
use App\Modules\Finance\Services\FinanceReportService;
use App\Modules\Finance\Services\RefundService;
use App\Modules\Finance\Services\SettlementService;
use App\Modules\Wallet\Services\WalletService;
use App\Support\Api\ApiResponse;
use App\Support\Api\ResolvesActing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Staff side of money. Maker-checker everywhere; no route here can debit a wallet or touch a ledger entry. */
class AdminFinanceController extends Controller
{
    use ResolvesActing;

    public function __construct(
        private readonly WalletService $wallets,
        private readonly ChargeService $charges,
        private readonly DepositService $deposits,
        private readonly RefundService $refunds,
        private readonly SettlementService $settlements,
        private readonly FinanceReportService $report,
    ) {
    }

    // ---- wallets (read only)
    public function wallets(Request $request): JsonResponse
    {
        $d = $request->validate(['user_id' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return ApiResponse::success($this->wallets->adminAccounts(isset($d['user_id']) ? (int) $d['user_id'] : null, (int) ($d['limit'] ?? 50)));
    }

    public function walletLedger(Request $request, int $accountId): JsonResponse
    {
        $d = $request->validate(['limit' => ['sometimes', 'integer', 'min:1', 'max:100'], 'before_id' => ['sometimes', 'integer', 'min:1']]);

        return ApiResponse::success($this->wallets->ledgerOf($accountId, (int) ($d['limit'] ?? 30), isset($d['before_id']) ? (int) $d['before_id'] : null));
    }

    // ---- charges (read only)
    public function charges(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'in:proposed,approved,paid,void'], 'shipment_id' => ['sometimes', 'uuid'], 'source' => ['sometimes', 'in:quote_line,customs_duties'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return ApiResponse::success($this->charges->adminList($d['status'] ?? null, $d['shipment_id'] ?? null, $d['source'] ?? null, (int) ($d['limit'] ?? 50)));
    }

    // ---- deposits
    public function deposits(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'in:pending,approved,rejected'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return ApiResponse::success($this->deposits->list($d['status'] ?? null, (int) ($d['limit'] ?? 50)));
    }

    public function createDeposit(Request $request): JsonResponse
    {
        $d = $request->validate([
            'customer_id' => ['required', 'integer', 'min:1'], 'currency' => ['required', 'string', 'size:3'], 'amount_minor' => ['required', 'integer', 'min:1'],
            'method' => ['required', 'string', 'max:14'], 'external_reference' => ['sometimes', 'nullable', 'string', 'max:80'], 'note' => ['sometimes', 'nullable', 'string', 'max:300'],
        ]);

        return ApiResponse::success($this->deposits->create($this->uid(), (int) $d['customer_id'], strtoupper($d['currency']), (int) $d['amount_minor'], $d['method'], $d['external_reference'] ?? null, $d['note'] ?? null), null, 201);
    }

    public function approveDeposit(string $id): JsonResponse
    {
        return ApiResponse::success($this->deposits->approve($this->uid(), $id));
    }

    public function rejectDeposit(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:300']]);

        return ApiResponse::success($this->deposits->reject($this->uid(), $id, $d['reason']));
    }

    // ---- refunds
    public function refunds(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'in:pending,approved,rejected'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return ApiResponse::success($this->refunds->list($d['status'] ?? null, (int) ($d['limit'] ?? 50)));
    }

    public function createRefund(Request $request): JsonResponse
    {
        $d = $request->validate(['charge_id' => ['required', 'uuid'], 'amount_minor' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:300']]);

        return ApiResponse::success($this->refunds->create($this->uid(), $d['charge_id'], (int) $d['amount_minor'], $d['reason']), null, 201);
    }

    public function approveRefund(string $id): JsonResponse
    {
        return ApiResponse::success($this->refunds->approve($this->uid(), $id));
    }

    public function rejectRefund(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:300']]);

        return ApiResponse::success($this->refunds->reject($this->uid(), $id, $d['reason']));
    }

    // ---- settlements
    public function settlements(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'in:draft,submitted,approved,paid'], 'organization_id' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return ApiResponse::success($this->settlements->adminList($d['status'] ?? null, isset($d['organization_id']) ? (int) $d['organization_id'] : null, (int) ($d['limit'] ?? 50)));
    }

    public function settlement(string $id): JsonResponse
    {
        return ApiResponse::success($this->settlements->show($id));
    }

    public function createSettlement(Request $request): JsonResponse
    {
        $d = $request->validate(['organization_id' => ['required', 'integer', 'min:1'], 'currency' => ['required', 'string', 'size:3'], 'period_start' => ['required', 'date_format:Y-m-d'], 'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start']]);

        return ApiResponse::success($this->settlements->create($this->uid(), (int) $d['organization_id'], strtoupper($d['currency']), $d['period_start'], $d['period_end']), null, 201);
    }

    public function addLine(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['trip_id' => ['required', 'uuid'], 'amount_minor' => ['required', 'integer', 'min:1'], 'note' => ['sometimes', 'nullable', 'string', 'max:200']]);

        return ApiResponse::success($this->settlements->addLine($this->uid(), $id, $d['trip_id'], (int) $d['amount_minor'], $d['note'] ?? null), null, 201);
    }

    public function removeLine(string $id, int $lineId): JsonResponse
    {
        return ApiResponse::success($this->settlements->removeLine($this->uid(), $id, $lineId));
    }

    public function submitSettlement(string $id): JsonResponse
    {
        return ApiResponse::success($this->settlements->submit($this->uid(), $id));
    }

    public function approveSettlement(string $id): JsonResponse
    {
        return ApiResponse::success($this->settlements->approve($this->uid(), $id));
    }

    public function rejectSettlement(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:300']]);

        return ApiResponse::success($this->settlements->reject($this->uid(), $id, $d['reason']));
    }

    public function paySettlement(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['payment_reference' => ['required', 'string', 'max:80']]);

        return ApiResponse::success($this->settlements->markPaid($this->uid(), $id, $d['payment_reference']));
    }

    // ---- report
    public function summary(Request $request): JsonResponse
    {
        $d = $request->validate(['currency' => ['sometimes', 'string', 'size:3']]);

        return ApiResponse::success($this->report->summary(strtoupper($d['currency'] ?? 'SDG')));
    }
}
