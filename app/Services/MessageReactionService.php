<?php

namespace App\Services;

use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class MessageReactionService
{
    /**
     * @param  list<int>  $messageIds
     * @return array<int, list<array{emoji: string, count: int, reacted_by_me: bool}>>
     */
    public function aggregatesForMessages(array $messageIds, int $userId): array
    {
        if ($messageIds === []) {
            return [];
        }

        $rows = DB::table('message_reactions')
            ->select(['message_id', 'emoji'])
            ->selectRaw('COUNT(*) AS count')
            ->selectRaw(
                'MAX(CASE WHEN user_id = ? THEN 1 ELSE 0 END) AS reacted_by_me',
                [$userId],
            )
            ->whereIn('message_id', $messageIds)
            ->groupBy('message_id', 'emoji')
            ->orderBy('message_id')
            ->orderBy('emoji')
            ->get();

        $aggregates = [];

        foreach ($rows as $row) {
            $aggregates[(int) $row->message_id][] = [
                'emoji' => (string) $row->emoji,
                'count' => (int) $row->count,
                'reacted_by_me' => (bool) $row->reacted_by_me,
            ];
        }

        return $aggregates;
    }

    /**
     * @return list<array{emoji: string, count: int, reacted_by_me: bool}>
     */
    public function set(
        Message $message,
        User $user,
        int $otherUserId,
        string $emoji,
    ): array {
        DB::transaction(function () use ($message, $user, $otherUserId, $emoji): void {
            $userIds = [$user->getKey(), $otherUserId];
            sort($userIds);

            User::query()
                ->whereKey($userIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            if (UserBlock::blocksEitherWay($user->getKey(), $otherUserId)) {
                throw new AuthorizationException;
            }

            $now = now();

            MessageReaction::query()->upsert(
                [[
                    'message_id' => $message->getKey(),
                    'user_id' => $user->getKey(),
                    'emoji' => $emoji,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]],
                ['message_id', 'user_id'],
                ['emoji', 'updated_at'],
            );
        }, attempts: 3);

        return $this->aggregatesForMessages(
            [(int) $message->getKey()],
            (int) $user->getKey(),
        )[(int) $message->getKey()] ?? [];
    }

    /**
     * @return list<array{emoji: string, count: int, reacted_by_me: bool}>
     */
    public function remove(Message $message, User $user): array
    {
        $message->reactions()
            ->where('user_id', $user->getKey())
            ->delete();

        return $this->aggregatesForMessages(
            [(int) $message->getKey()],
            (int) $user->getKey(),
        )[(int) $message->getKey()] ?? [];
    }
}
