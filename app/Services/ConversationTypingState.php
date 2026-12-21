<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

class ConversationTypingState
{
    private const TTL_SECONDS = 9;

    private const MINIMUM_WRITE_INTERVAL_SECONDS = 2;

    public function update(Conversation $conversation, User $user, bool $typing): void
    {
        $cache = $this->cache();
        $key = $this->key($conversation, $user->getKey());

        if (! $typing) {
            $cache->forget($key);

            return;
        }

        $now = now();
        $lastUpdate = $cache->get($key);

        if (
            is_int($lastUpdate)
            && $lastUpdate >= $now->getTimestamp() - self::MINIMUM_WRITE_INTERVAL_SECONDS
        ) {
            return;
        }

        $cache->put($key, $now->getTimestamp(), $now->addSeconds(self::TTL_SECONDS));
    }

    public function isTyping(Conversation $conversation, int $userId): bool
    {
        $timestamp = $this->cache()->get($this->key($conversation, $userId));

        return is_int($timestamp)
            && $timestamp >= now()->getTimestamp() - self::TTL_SECONDS;
    }

    public function clearConversation(Conversation $conversation): void
    {
        $this->cache()->forget($this->key($conversation, $conversation->participant_low_user_id));
        $this->cache()->forget($this->key($conversation, $conversation->participant_high_user_id));
    }

    private function cache(): Repository
    {
        return Cache::store(app()->environment('testing') ? 'array' : 'file');
    }

    private function key(Conversation $conversation, int $userId): string
    {
        return 'messaging:typing:'.$conversation->getKey().':'.$userId;
    }
}
