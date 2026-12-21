<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

class NewMessageNotification extends Notification
{
    public const EVENT_TYPE = 'new_message';

    public function __construct(
        private readonly int $conversationId,
        private readonly int $messageId,
    ) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{conversation_id: int, message_id: int, event_type: string}
     */
    public function toDatabase(User $notifiable): array
    {
        return [
            'conversation_id' => $this->conversationId,
            'message_id' => $this->messageId,
            'event_type' => self::EVENT_TYPE,
        ];
    }
}
