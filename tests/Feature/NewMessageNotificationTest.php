<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\NewMessageNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Tests\TestCase;

class NewMessageNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_is_persisted_for_the_intended_user_via_database_channel(): void
    {
        $recipient = User::factory()->create();
        $notification = new NewMessageNotification(123, 456);

        $this->assertSame(['database'], $notification->via($recipient));

        $recipient->notify($notification);

        $stored = $recipient->notifications()->firstOrFail();

        $this->assertInstanceOf(DatabaseNotification::class, $stored);
        $this->assertSame((int) $recipient->getKey(), (int) $stored->notifiable_id);
        $this->assertSame(User::class, $stored->notifiable_type);
        $this->assertTrue(Str::isUuid($stored->getKey()));
        $this->assertSame([
            'conversation_id' => 123,
            'message_id' => 456,
            'event_type' => NewMessageNotification::EVENT_TYPE,
        ], $stored->data);
    }

    public function test_notification_payload_excludes_message_text_and_personal_information(): void
    {
        $recipient = User::factory()->create();
        $recipient->notify(new NewMessageNotification(123, 456));

        $payload = $recipient->notifications()->firstOrFail()->data;

        $this->assertSame([
            'conversation_id',
            'message_id',
            'event_type',
        ], array_keys($payload));
        $this->assertArrayNotHasKey('body', $payload);
        $this->assertArrayNotHasKey('message', $payload);
        $this->assertArrayNotHasKey('name', $payload);
        $this->assertArrayNotHasKey('email', $payload);
        $this->assertArrayNotHasKey('phone', $payload);
    }

    public function test_new_notification_starts_unread(): void
    {
        $recipient = User::factory()->create();
        $recipient->notify(new NewMessageNotification(123, 456));

        $this->assertNull($recipient->notifications()->firstOrFail()->read_at);
        $this->assertSame(1, $recipient->unreadNotifications()->count());
    }
}
