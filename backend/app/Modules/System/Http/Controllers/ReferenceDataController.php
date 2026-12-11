<?php

declare(strict_types=1);

namespace App\Modules\System\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** Public, cacheable reference data (D4-08). Only active rows are listed. */
class ReferenceDataController extends Controller
{
    public function countries(): JsonResponse
    {
        $rows = DB::table('countries')->where('is_active', true)->orderBy('code')->get(['code', 'name_en', 'name_ar', 'calling_code']);

        return $this->cacheable($rows->map(fn ($r): array => (array) $r)->all());
    }

    public function currencies(): JsonResponse
    {
        $rows = DB::table('currencies')->where('is_active', true)->orderBy('code')->get(['code', 'name_en', 'name_ar', 'minor_unit_digits']);

        return $this->cacheable($rows->map(fn ($r): array => ['code' => $r->code, 'name_en' => $r->name_en, 'name_ar' => $r->name_ar, 'minor_unit_digits' => (int) $r->minor_unit_digits])->all());
    }

    /** @param array<int, array<string, mixed>> $data */
    private function cacheable(array $data): JsonResponse
    {
        return ApiResponse::success($data)->header('Cache-Control', 'public, max-age=3600');
    }
}
