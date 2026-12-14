<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Models\UserNotification;
use App\Modules\Roles\Support\AuthzException;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** The caller's own in-app inbox. Every query is scoped to the authenticated user (and RLS enforces it again). */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['unread' => ['sometimes', 'boolean'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $page = UserNotification::query()->where('user_id', $request->user()->getKey())
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) $request->query('per_page', 25));

        return ApiResponse::success(collect($page->items())->map(fn (UserNotification $n): array => $this->present($n))->values()->all(), null, 200, [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return ApiResponse::success([
            'unread' => UserNotification::query()->where('user_id', $request->user()->getKey())->whereNull('read_at')->count(),
        ]);
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $row = Str::isUuid($notification)
            ? UserNotification::query()->where('user_id', $request->user()->getKey())->whereKey($notification)->first()
            : null;

        if ($row === null) {
            throw new AuthzException('notification_not_found', 404);
        }

        if ($row->read_at === null) {
            $row->forceFill(['read_at' => now()])->save();
        }

        return ApiResponse::success($this->present($row));
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $count = UserNotification::query()->where('user_id', $request->user()->getKey())->whereNull('read_at')->update(['read_at' => now()]);

        return ApiResponse::success(['updated' => $count]);
    }

    /** @return array<string, mixed> */
    private function present(UserNotification $n): array
    {
        $params = $n->params ?? [];
        $title = __("notifications.types.{$n->type}.title", $params);
        $body = __("notifications.types.{$n->type}.body", $params);

        return [
            'id' => $n->id,
            'type' => $n->type,
            'params' => $params === [] ? new \stdClass : $params,
            // null when the type has no text in the request language: clients may render from type + params themselves
            'title' => $title === "notifications.types.{$n->type}.title" ? null : $title,
            'body' => $body === "notifications.types.{$n->type}.body" ? null : $body,
            'organization_id' => $n->organization_id,
            'read_at' => $n->read_at?->toIso8601String(),
            'created_at' => $n->created_at?->toIso8601String(),
        ];
    }
}
