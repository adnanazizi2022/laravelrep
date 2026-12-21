<?php

namespace App\Models;

use App\Enums\MessageReportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $conversation_id
 * @property int|null $message_id
 * @property int $reporter_user_id
 * @property int $reported_user_id
 * @property string $reason
 * @property string|null $details
 * @property MessageReportStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $reporter
 * @property-read User $reportedUser
 * @property-read MessageReportAudit|null $latestModerationAudit
 */
#[Fillable([])]
class MessageReport extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MessageReportStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    /**
     * @return HasMany<MessageReportAudit, $this>
     */
    public function moderationAudits(): HasMany
    {
        return $this->hasMany(MessageReportAudit::class);
    }

    /**
     * @return HasOne<MessageReportAudit, $this>
     */
    public function latestModerationAudit(): HasOne
    {
        return $this->hasOne(MessageReportAudit::class)->latestOfMany();
    }
}
