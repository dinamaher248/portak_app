<?php

declare(strict_types=1);

namespace App\Modules\Audit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Read-only audit trail for platform staff (`audit.read`, D4-03). Keyset pagination (newest first) because the table
 * only grows: pass `before_id` from `meta.next_before_id` for the next page. There is no write endpoint.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'event' => ['sometimes', 'string', 'max:100'],
            'event_prefix' => ['sometimes', 'string', 'max:100'],
            'actor_user_id' => ['sometimes', 'integer', 'min:1'],
            'subject_user_id' => ['sometimes', 'integer', 'min:1'],
            'organization_id' => ['sometimes', 'integer', 'min:1'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
            'before_id' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $limit = (int) ($filters['limit'] ?? 25);

        $rows = DB::table('audit_logs')
            ->when(isset($filters['event']), fn ($q) => $q->where('event', $filters['event']))
            ->when(isset($filters['event_prefix']), fn ($q) => $q->where('event', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['event_prefix']).'%'))
            ->when(isset($filters['actor_user_id']), fn ($q) => $q->where('actor_user_id', $filters['actor_user_id']))
            ->when(isset($filters['subject_user_id']), fn ($q) => $q->where('subject_user_id', $filters['subject_user_id']))
            ->when(isset($filters['organization_id']), fn ($q) => $q->where('organization_id', $filters['organization_id']))
            ->when(isset($filters['from']), fn ($q) => $q->where('occurred_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->where('occurred_at', '<=', $filters['to']))
            ->when(isset($filters['before_id']), fn ($q) => $q->where('id', '<', $filters['before_id']))
            ->orderByDesc('id')->limit($limit + 1)->get();

        $more = $rows->count() > $limit;
        $page = $rows->take($limit)->map(fn ($r): array => [
            'id' => (int) $r->id,
            'occurred_at' => \Illuminate\Support\Carbon::parse($r->occurred_at)->toIso8601String(),
            'event' => $r->event,
            'actor_user_id' => $r->actor_user_id,
            'subject_user_id' => $r->subject_user_id,
            'organization_id' => $r->organization_id,
            'audience' => $r->audience,
            'request_id' => $r->request_id,
            'outcome' => $r->outcome,
            'context' => $r->context === null ? null : json_decode((string) $r->context, true),
        ])->values()->all();

        return ApiResponse::success($page, null, 200, [
            'limit' => $limit,
            'next_before_id' => $more && $page !== [] ? end($page)['id'] : null,
        ]);
    }
}
