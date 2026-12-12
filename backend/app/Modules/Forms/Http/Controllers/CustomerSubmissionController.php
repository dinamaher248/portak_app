<?php

declare(strict_types=1);

namespace App\Modules\Forms\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Forms\Services\FormSubmissionService;
use App\Modules\Roles\Authorization\ActingContext;
use App\Modules\Roles\Authorization\ActingContextHolder;
use App\Modules\Roles\Support\AuthzException;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A customer's own drafts and submissions. Ownership is enforced in the service and again by RLS. */
class CustomerSubmissionController extends Controller
{
    public function __construct(private readonly FormSubmissionService $submissions, private readonly ActingContextHolder $holder)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['status' => ['sometimes', 'in:draft,submitted'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return ApiResponse::success($this->submissions->mineList($this->context(), $d['status'] ?? null, (int) ($d['limit'] ?? 50)));
    }

    public function show(string $submission): JsonResponse
    {
        return ApiResponse::success($this->submissions->show($this->context(), $submission));
    }

    /** `draft: true` saves without full validation; otherwise the submission is validated strictly and submitted. */
    public function store(Request $request, string $service): JsonResponse
    {
        $d = $this->body($request, true);
        $country = strtoupper((string) ($request->query('country') ?? config('portak_forms.default_country')));
        $draft = (bool) ($d['draft'] ?? false);

        return ApiResponse::success($this->submissions->create($this->context(), $service, $country, $d, ! $draft), null, 201);
    }

    public function update(Request $request, string $submission): JsonResponse
    {
        return ApiResponse::success($this->submissions->updateDraft($this->context(), $submission, $this->body($request, true)));
    }

    public function submit(Request $request, string $submission): JsonResponse
    {
        return ApiResponse::success($this->submissions->submitDraft($this->context(), $submission, $this->body($request, false)));
    }

    public function destroy(string $submission): JsonResponse
    {
        $this->submissions->deleteDraft($this->context(), $submission);

        return ApiResponse::success(['id' => $submission]);
    }

    /** @return array<string, mixed> */
    private function body(Request $request, bool $versionRequired): array
    {
        return $request->validate([
            'form_version' => [$versionRequired ? 'required' : 'sometimes', 'integer', 'min:1'],
            'answers' => ['sometimes', 'array'], 'files' => ['sometimes', 'array'], 'draft' => ['sometimes', 'boolean'],
        ]);
    }

    private function context(): ActingContext
    {
        return $this->holder->get() ?? throw new AuthzException('permission_denied', 403);
    }
}
