<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Http\Requests\SendMessageRequest;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\UserBlock;
use App\Services\ConversationTypingState;
use App\Services\MessageReactionService;
use App\Services\SendConversationMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MessageController extends Controller
{
    public function index(
        Request $request,
        Conversation $conversation,
        ConversationTypingState $typingState,
        MessageReactionService $reactions,
    ): JsonResponse {
        Gate::authorize('view', $conversation);

        $validated = $request->validate([
            'cursor' => ['sometimes', 'nullable', 'string', 'max:1024'],
        ]);
        $otherParticipant = $conversation->participantRecords()
            ->where('user_id', '!=', $request->user()->getKey())
            ->first(['user_id', 'last_read_message_id']);
        $otherParticipantReadCursor = $otherParticipant?->last_read_message_id;
        $otherParticipantReadCursor = $otherParticipantReadCursor === null
            ? null
            : (int) $otherParticipantReadCursor;
        $blocked = $otherParticipant !== null
            && UserBlock::blocksEitherWay(
                $request->user()->getKey(),
                $otherParticipant->user_id,
            );

        if ($blocked) {
            $typingState->clearConversation($conversation);
        }

        $messages = $conversation->messages()
            ->select(['id', 'conversation_id', 'sender_user_id', 'body', 'created_at'])
            ->orderByDesc('id')
            ->cursorPaginate(50, ['*'], 'cursor', $validated['cursor'] ?? null);
        $messageIds = array_values(collect($messages->items())
            ->map(fn (Message $message): int => (int) $message->getKey())
            ->all());
        $reactionAggregates = $reactions->aggregatesForMessages(
            $messageIds,
            (int) $request->user()->getKey(),
        );

        $data = collect($messages->items())
            ->reverse()
            ->map(fn (Message $message): array => [
                'id' => $message->getKey(),
                'body' => $message->body,
                'is_mine' => $message->sender_user_id === $request->user()->getKey(),
                'read_status' => $message->sender_user_id !== $request->user()->getKey()
                    ? null
                    : ($otherParticipantReadCursor !== null
                        && $message->getKey() <= $otherParticipantReadCursor
                            ? 'read'
                            : 'sent'),
                'reactions' => $reactionAggregates[(int) $message->getKey()] ?? [],
                'created_at' => $message->created_at?->toISOString(),
            ])
            ->values();

        return response()->json([
            'data' => $data,
            'other_participant_typing' => ! $blocked
                && $otherParticipant instanceof ConversationParticipant
                && $typingState->isTyping(
                    $conversation,
                    $otherParticipant->user_id,
                ),
            'next_cursor' => $messages->nextCursor()?->encode(),
            'previous_cursor' => $messages->previousCursor()?->encode(),
            'has_more_pages' => $messages->hasMorePages(),
        ]);
    }

    public function store(
        SendMessageRequest $request,
        Conversation $conversation,
        SendConversationMessage $sendMessage,
    ): JsonResponse {
        $message = $sendMessage->execute(
            $request->user(),
            $conversation,
            $request->validated('body'),
        );

        return response()->json([
            'data' => [
                'id' => $message->getKey(),
                'body' => $message->body,
                'is_mine' => true,
                'read_status' => 'sent',
                'reactions' => [],
                'created_at' => $message->created_at?->toISOString(),
            ],
        ], 201);
    }
}
