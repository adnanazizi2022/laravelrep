<?php

namespace App\Http\Controllers;

use App\Http\Requests\NotificationIndexRequest;
use App\Notifications\NewMessageNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    public function index(NotificationIndexRequest $request): JsonResponse
    {
        $paginator = $request->user()
            ->notifications()
            ->where('type', NewMessageNotification::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->pageSize());

        $data = $paginator->getCollection()
            ->map(fn (DatabaseNotification $notification): ?array => $this->present($notification))
            ->filter()
            ->values();

        return response()->json([
            'data' => $data,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        $count = $request->user()
            ->unreadNotifications()
            ->where('type', NewMessageNotification::class)
            ->count();

        return response()->json(['data' => ['unread_count' => $count]]);
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $record = $request->user()
            ->notifications()
            ->whereKey($notification)
            ->where('type', NewMessageNotification::class)
            ->first();

        if (! $record instanceof DatabaseNotification || $this->present($record) === null) {
            abort(404);
        }

        $record->markAsRead();

        return response()->json([
            'data' => [
                'id' => $record->getKey(),
                'read_at' => $record->read_at?->toISOString(),
            ],
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = $request->user()
            ->unreadNotifications()
            ->update(['read_at' => now()]);

        return response()->json(['data' => ['updated' => $updated]]);
    }

    /**
     * @return array{id: string, conversation_id: int, message_id: int, event_type: string, read_at: string|null, created_at: string|null}|null
     */
    private function present(DatabaseNotification $notification): ?array
    {
        $rawData = $notification->getRawOriginal('data');

        if ($notification->type !== NewMessageNotification::class || ! is_string($rawData)) {
            return null;
        }

        $data = json_decode($rawData, true);

        if (! is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        $keys = array_keys($data);
        sort($keys);

        if ($keys !== ['conversation_id', 'event_type', 'message_id']
            || ! is_int($data['conversation_id'])
            || $data['conversation_id'] < 1
            || ! is_int($data['message_id'])
            || $data['message_id'] < 1
            || $data['event_type'] !== NewMessageNotification::EVENT_TYPE) {
            return null;
        }

        return [
            'id' => (string) $notification->getKey(),
            'conversation_id' => $data['conversation_id'],
            'message_id' => $data['message_id'],
            'event_type' => $data['event_type'],
            'read_at' => $notification->read_at?->toISOString(),
            'created_at' => $notification->created_at?->toISOString(),
        ];
    }
}
