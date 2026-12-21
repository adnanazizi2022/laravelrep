<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\NewMessageNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_users_only_receive_their_allowlisted_notifications(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->notify($first, 10, 20);
        $this->notify($second, 30, 40);

        $response = $this->actingAs($first)
            ->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.conversation_id', 10)
            ->assertJsonPath('data.0.message_id', 20)
            ->assertJsonPath('data.0.event_type', NewMessageNotification::EVENT_TYPE)
            ->assertJsonMissingPath('data.0.body')
            ->assertJsonMissingPath('data.0.name')
            ->assertJsonMissingPath('data.0.email')
            ->assertJsonMissingPath('data.0.phone')
            ->assertJsonMissingPath('data.0.data');

        $this->assertSame(
            ['id', 'conversation_id', 'message_id', 'event_type', 'read_at', 'created_at'],
            array_keys($response->json('data.0')),
        );
    }

    public function test_notification_routes_require_authentication_and_verified_email(): void
    {
        $this->get(route('notifications.index'))
            ->assertRedirect(route('login'));
        $this->get(route('notifications.unread-count'))
            ->assertRedirect(route('login'));
        $this->patch(route('notifications.read-all'))
            ->assertRedirect(route('login'));

        $unverified = User::factory()->unverified()->create();

        $this->actingAs($unverified)
            ->get(route('notifications.index'))
            ->assertRedirect(route('verification.notice'));
        $this->get(route('notifications.unread-count'))
            ->assertRedirect(route('verification.notice'));
        $this->patch(route('notifications.read-all'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_notification_pagination_defaults_to_fifteen_and_rejects_page_sizes_over_fifty(): void
    {
        $user = User::factory()->create();

        for ($index = 1; $index <= 20; $index++) {
            $notification = $this->notify($user, $index, $index);
            $notification->forceFill([
                'created_at' => Carbon::now()->subMinutes(20 - $index),
            ])->save();
        }

        $this->actingAs($user)
            ->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 20)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.conversation_id', 20)
            ->assertJsonPath('data.14.conversation_id', 6);

        $this->getJson(route('notifications.index', ['page' => 2]))
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 2);

        $this->getJson(route('notifications.index', ['per_page' => 50]))
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.per_page', 50);
        $this->getJson(route('notifications.index', ['per_page' => 51]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
        $this->getJson(route('notifications.index', ['per_page' => 0]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    }

    public function test_unread_count_counts_only_the_authenticated_users_unread_message_notifications(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $unread = $this->notify($first, 1, 1);
        $read = $this->notify($first, 2, 2);
        $read->markAsRead();
        $this->notify($second, 3, 3);

        $this->actingAs($first)
            ->getJson(route('notifications.unread-count'))
            ->assertOk()
            ->assertExactJson(['data' => ['unread_count' => 1]]);

        $this->assertNull($unread->fresh()->read_at);
    }

    public function test_user_can_mark_one_owned_notification_as_read(): void
    {
        $user = User::factory()->create();
        $notification = $this->notify($user, 1, 2);

        $this->actingAs($user)
            ->patchJson(route('notifications.read', $notification->getKey()))
            ->assertOk()
            ->assertJsonPath('data.id', $notification->getKey())
            ->assertJsonStructure(['data' => ['id', 'read_at']]);

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_mark_all_read_changes_only_current_users_unread_notifications(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $firstUnread = $this->notify($first, 1, 2);
        $firstRead = $this->notify($first, 3, 4);
        $firstRead->markAsRead();
        $secondUnread = $this->notify($second, 5, 6);

        $this->actingAs($first)
            ->patchJson(route('notifications.read-all'))
            ->assertOk()
            ->assertJsonPath('data.updated', 1);

        $this->assertNotNull($firstUnread->fresh()->read_at);
        $this->assertNotNull($firstRead->fresh()->read_at);
        $this->assertNull($secondUnread->fresh()->read_at);
    }

    public function test_another_users_notification_uuid_cannot_be_read_or_modified(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $notification = $this->notify($owner, 1, 2);

        $this->actingAs($attacker)
            ->patchJson(route('notifications.read', $notification->getKey()))
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
        $this->assertSame(0, $attacker->notifications()->count());
    }

    public function test_invalid_notification_type_or_payload_is_not_exposed_or_marked_read(): void
    {
        $user = User::factory()->create();
        $invalidPayload = $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => NewMessageNotification::class,
            'data' => [
                'conversation_id' => 1,
                'message_id' => 2,
                'event_type' => NewMessageNotification::EVENT_TYPE,
                'body' => 'must not escape',
            ],
        ]);
        $invalidType = $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\UntrustedNotification',
            'data' => [
                'conversation_id' => 3,
                'message_id' => 4,
                'event_type' => NewMessageNotification::EVENT_TYPE,
            ],
        ]);

        $this->actingAs($user)
            ->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertDontSee('must not escape');

        $this->patchJson(route('notifications.read', $invalidPayload->getKey()))
            ->assertNotFound();
        $this->patchJson(route('notifications.read', $invalidType->getKey()))
            ->assertNotFound();
        $this->assertNull($invalidPayload->fresh()->read_at);
        $this->assertNull($invalidType->fresh()->read_at);
    }

    private function notify(
        User $user,
        int $conversationId,
        int $messageId,
    ): DatabaseNotification {
        $user->notify(new NewMessageNotification($conversationId, $messageId));

        return $user->notifications()
            ->where('data->message_id', $messageId)
            ->firstOrFail();
    }
}
