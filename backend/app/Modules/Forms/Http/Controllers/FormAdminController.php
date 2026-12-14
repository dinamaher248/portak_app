<?php

declare(strict_types=1);

namespace App\Modules\Forms\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Forms\Engine\FormSchema;
use App\Modules\Forms\Services\FormAuthoringService;
use App\Modules\Forms\Services\FormSubmissionService;
use App\Support\Api\ApiDomainException;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Staff authoring of form definitions and versions, plus read access to submissions (restricted fields masked). */
class FormAdminController extends Controller
{
    public function __construct(private readonly FormAuthoringService $authoring, private readonly FormSubmissionService $submissions)
    {
    }

    public function index(): JsonResponse
    {
        $versions = DB::table('form_versions')->orderBy('version_no')->get()->groupBy('form_definition_id');

        return ApiResponse::success(DB::table('form_definitions')->orderBy('key')->get()->map(fn ($d): array => [
            'id' => (int) $d->id, 'key' => $d->key, 'name' => json_decode((string) $d->name, true), 'status' => $d->status,
            'versions' => $versions->get($d->id, collect())->map(fn ($v): array => $this->version($v))->values()->all(),
        ])->all());
    }

    public function showVersion(int $version): JsonResponse
    {
        $row = DB::table('form_versions')->where('id', $version)->first();
        if ($row === null) {
            throw new ApiDomainException('form_not_found', 404, __('api.forms.form_not_found'));
        }

        return ApiResponse::success($this->version($row) + ['content' => FormSchema::content($version)]);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate([
            'key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_-]{1,59}$/'],
            'name' => ['required', 'array:en,ar'], 'name.en' => ['required', 'string', 'max:150'], 'name.ar' => ['required', 'string', 'max:150'],
            'content' => ['sometimes', 'nullable', 'array'],
        ]);

        return ApiResponse::success($this->authoring->createDefinition($d, $d['content'] ?? null, (int) $request->user()->getKey()), null, 201);
    }

    public function newDraft(Request $request, int $definition): JsonResponse
    {
        return ApiResponse::success(['version_id' => $this->authoring->newDraft($definition, (int) $request->user()->getKey())], null, 201);
    }

    public function replaceDraft(Request $request, int $version): JsonResponse
    {
        $d = $request->validate(['content' => ['required', 'array']]);
        $this->authoring->replaceDraft($version, $d['content'], (int) $request->user()->getKey());

        return ApiResponse::success(['version_id' => $version]);
    }

    public function discardDraft(Request $request, int $version): JsonResponse
    {
        $this->authoring->discardDraft($version, (int) $request->user()->getKey());

        return ApiResponse::success(['version_id' => $version]);
    }

    public function publish(Request $request, int $version): JsonResponse
    {
        return ApiResponse::success($this->authoring->publish($version, (int) $request->user()->getKey()));
    }

    public function archive(Request $request, int $version): JsonResponse
    {
        $this->authoring->archive($version, (int) $request->user()->getKey());

        return ApiResponse::success(['version_id' => $version, 'status' => 'archived']);
    }

    public function preview(Request $request, int $version): JsonResponse
    {
        $d = $request->validate([
            'answers' => ['sometimes', 'array'], 'files' => ['sometimes', 'array'], 'strict' => ['sometimes', 'boolean'],
            'files.*' => ['array'], 'files.*.*.mime' => ['required', 'string', 'max:100'], 'files.*.*.size' => ['required', 'integer', 'min:0'],
        ]);
        $files = [];
        foreach ($d['files'] ?? [] as $field => $list) {
            foreach ($list as $i => $f) {
                $files[$field][] = ['id' => "preview-{$field}-{$i}", 'mime' => $f['mime'], 'size' => (int) $f['size']];
            }
        }

        return ApiResponse::success(['answers' => $this->authoring->preview($version, (array) ($d['answers'] ?? []), $files, (bool) ($d['strict'] ?? true))]);
    }

    public function submission(string $submission): JsonResponse
    {
        return ApiResponse::success($this->submissions->showForStaff($submission));
    }

    /** @return array<string, mixed> */
    private function version(object $v): array
    {
        return [
            'id' => (int) $v->id, 'definition_id' => (int) $v->form_definition_id, 'version' => (int) $v->version_no, 'status' => $v->status,
            'checksum' => $v->schema_checksum, 'published_at' => $v->published_at === null ? null : \Illuminate\Support\Carbon::parse($v->published_at)->toIso8601String(),
        ];
    }
}
