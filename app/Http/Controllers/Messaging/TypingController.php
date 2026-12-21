<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateConversationTypingRequest;
use App\Models\Conversation;
use App\Models\UserBlock;
use App\Services\ConversationTypingState;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;

class TypingController extends Controller
{
    public function update(
        UpdateConversationTypingRequest $request,
        Conversation $conversation,
        ConversationTypingState $typingState,
    ): JsonResponse {
        $user = $request->user();
        $other = $conversation->otherParticipant($user);

        if ($other === null) {
            throw new AuthorizationException;
        }

        $typing = $request->validated('typing');

        if (UserBlock::blocksEitherWay($user->getKey(), $other->getKey())) {
            $typingState->clearConversation($conversation);

            if ($typing) {
                throw new AuthorizationException;
            }

            return response()->json(['data' => ['typing' => false]]);
        }

        $typingState->update($conversation, $user, $typing);

        return response()->json(['data' => ['typing' => $typing]]);
    }
}
