<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeleteMessageReactionRequest;
use App\Http\Requests\StoreMessageReactionRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\MessageReactionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;

class MessageReactionController extends Controller
{
    public function store(
        StoreMessageReactionRequest $request,
        Conversation $conversation,
        Message $message,
        MessageReactionService $reactions,
    ): JsonResponse {
        $user = $request->user();
        $other = $conversation->otherParticipant($user);

        if ($other === null) {
            throw new AuthorizationException;
        }

        $aggregates = $reactions->set(
            $message,
            $user,
            (int) $other->getKey(),
            $request->validated('emoji'),
        );

        return response()->json(['data' => ['reactions' => $aggregates]]);
    }

    public function destroy(
        DeleteMessageReactionRequest $request,
        Conversation $conversation,
        Message $message,
        MessageReactionService $reactions,
    ): JsonResponse {
        return response()->json([
            'data' => [
                'reactions' => $reactions->remove($message, $request->user()),
            ],
        ]);
    }
}
