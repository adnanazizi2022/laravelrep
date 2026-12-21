<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateConversationReadCursorRequest;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Interest;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\StartConversationFromInterest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ConversationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $conversations = ConversationParticipant::query()
            ->where('user_id', $user->getKey())
            ->with([
                'conversation.participants:id',
                'conversation.participants.profile:id,user_id,full_name',
                'conversation.latestMessage:messages.id,messages.conversation_id,messages.sender_user_id,messages.body,messages.created_at',
            ])
            ->orderByDesc(Conversation::query()
                ->select('updated_at')
                ->whereColumn('conversations.id', 'conversation_participants.conversation_id'))
            ->paginate(20)
            ->through(fn (ConversationParticipant $participant): array => $this->conversationData(
                $participant->conversation,
                $participant,
                $user,
            ));

        return response()->json($conversations);
    }

    public function storeFromInterest(
        Request $request,
        Interest $interest,
        StartConversationFromInterest $startConversation,
    ): JsonResponse {
        $conversation = $startConversation->execute($request->user(), $interest);
        Gate::authorize('view', $conversation);

        $participant = $this->participantRecord($conversation, $request->user());

        return response()->json([
            'data' => $this->conversationData($conversation, $participant, $request->user()),
        ]);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('view', $conversation);
        $participant = $this->participantRecord($conversation, $request->user());

        $conversation->load([
            'participants:id',
            'participants.profile:id,user_id,full_name',
            'latestMessage:messages.id,messages.conversation_id,messages.sender_user_id,messages.body,messages.created_at',
        ]);

        return response()->json([
            'data' => $this->conversationData($conversation, $participant, $request->user()),
        ]);
    }

    public function archive(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('archive', $conversation);
        $this->updateArchiveState($conversation, $request->user(), true);

        return response()->json(['data' => ['archived' => true]]);
    }

    public function restore(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('archive', $conversation);
        $this->updateArchiveState($conversation, $request->user(), false);

        return response()->json(['data' => ['archived' => false]]);
    }

    public function updateReadCursor(
        UpdateConversationReadCursorRequest $request,
        Conversation $conversation,
    ): JsonResponse {
        Gate::authorize('updateReadCursor', $conversation);
        $messageId = (int) $request->validated('message_id');

        $participant = DB::transaction(function () use ($conversation, $request, $messageId): ConversationParticipant {
            $participant = $this->participantRecord(
                $conversation,
                $request->user(),
                lockForUpdate: true,
            );

            if ($participant->last_read_message_id === null
                || $messageId > $participant->last_read_message_id) {
                $participant->last_read_message_id = $messageId;
                $participant->save();
            }

            return $participant;
        });

        return response()->json([
            'data' => ['last_read_message_id' => $participant->last_read_message_id],
        ]);
    }

    private function participantRecord(
        Conversation $conversation,
        User $user,
        bool $lockForUpdate = false,
    ): ConversationParticipant {
        $query = $conversation->participantRecords()
            ->where('user_id', $user->getKey());

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    private function updateArchiveState(
        Conversation $conversation,
        User $user,
        bool $archive,
    ): void {
        DB::transaction(function () use ($conversation, $user, $archive): void {
            $participant = $this->participantRecord($conversation, $user, lockForUpdate: true);
            $participant->archived_at = $archive ? Carbon::now() : null;
            $participant->save();
        });
    }

    /**
     * @return array{id: int, archived: bool, last_read_message_id: int|null, unread: bool, last_message: array{preview: string, created_at: string|null}|null, my_block_id: int|null, other_participant: array{id: int|null, display_name: string|null}}
     */
    private function conversationData(
        Conversation $conversation,
        ConversationParticipant $participant,
        User $user,
    ): array {
        $other = $conversation->participants
            ->first(fn (User $participant): bool => $participant->getKey() !== $user->getKey());
        $lastMessage = $conversation->latestMessage;

        return [
            'id' => $conversation->getKey(),
            'archived' => $participant->archived_at !== null,
            'last_read_message_id' => $participant->last_read_message_id,
            'unread' => $lastMessage !== null
                && $lastMessage->sender_user_id !== $user->getKey()
                && ($participant->last_read_message_id === null
                    || $lastMessage->getKey() > $participant->last_read_message_id),
            'last_message' => $lastMessage === null ? null : [
                'preview' => mb_strimwidth($lastMessage->body, 0, 180, '...'),
                'created_at' => $lastMessage->created_at?->toISOString(),
            ],
            'my_block_id' => $other === null ? null : UserBlock::query()
                ->where('blocker_user_id', $user->getKey())
                ->where('blocked_user_id', $other->getKey())
                ->value('id'),
            'other_participant' => [
                'id' => $other?->getKey(),
                'display_name' => $other?->profile?->full_name,
            ],
        ];
    }
}
