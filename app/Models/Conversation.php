<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $participant_low_user_id
 * @property int $participant_high_user_id
 */
#[Fillable([])]
class Conversation extends Model
{
    /**
     * @return BelongsToMany<User, $this, ConversationParticipant>
     */
    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'conversation_participants')
            ->using(ConversationParticipant::class)
            ->withPivot(['id', 'archived_at', 'last_read_message_id'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<ConversationParticipant, $this>
     */
    public function participantRecords(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * @return HasOne<Message, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    public function containsParticipant(User $user): bool
    {
        return $this->participantRecords()
            ->where('user_id', $user->getKey())
            ->exists();
    }

    public function otherParticipant(User $user): ?User
    {
        return $this->participants()
            ->whereKeyNot($user->getKey())
            ->first();
    }
}
