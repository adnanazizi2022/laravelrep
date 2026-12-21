<?php

namespace App\Models;

use App\Enums\MessageReportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $message_report_id
 * @property int $moderator_user_id
 * @property MessageReportStatus $previous_status
 * @property MessageReportStatus $new_status
 * @property string|null $moderator_note
 * @property Carbon|null $created_at
 */
#[Fillable([])]
class MessageReportAudit extends Model
{
    public const UPDATED_AT = null;

    public const CREATED_AT = 'created_at';

    protected $table = 'message_report_audits';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'previous_status' => MessageReportStatus::class,
            'new_status' => MessageReportStatus::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Moderation audit entries are immutable.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Moderation audit entries are immutable.');
        });
    }

    /**
     * @return BelongsTo<MessageReport, $this>
     */
    public function report(): BelongsTo
    {
        return $this->belongsTo(MessageReport::class, 'message_report_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderator_user_id');
    }
}
