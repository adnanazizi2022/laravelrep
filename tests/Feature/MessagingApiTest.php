<?php

namespace Tests\Feature;

use App\Enums\FamilyInvitationStatus;
use App\Enums\InterestStatus;
use App\Models\Conversation;
use App\Models\FamilyInvitation;
use App\Models\Interest;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\User;
use App\Models\UserBlock;
use App\Notifications\NewMessageNotification;
use App\Services\SendConversationMessage;
use App\Services\StartConversationFromInterest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MessagingApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_unverified_users_are_denied_by_messaging_routes(): void
    {
        $first = $this->user();
        $second = $this->user();
        $conversation = $this->conversation($first, $second);

        $this->get(route('messaging.conversations.index'))
            ->assertRedirect(route('login'));
        $this->get(route('messaging.page'))
            ->assertRedirect(route('login'));
        $this->get(route('messaging.conversations.show', $conversation))
            ->assertRedirect(route('login'));

        $unverified = $this->user(verified: false);
        $this->actingAs($unverified)
            ->get(route('messaging.conversations.index'))
            ->assertRedirect(route('verification.notice'));
        $this->get(route('messaging.page'))
            ->assertRedirect(route('verification.notice'));
        $this->postJson(route('messaging.messages.store', $conversation), ['body' => 'hello'])
            ->assertForbidden();
    }

    public function test_only_conversation_participants_can_view_details_and_message_history(): void
    {
        $first = $this->user();
        $second = $this->user();
        $third = $this->user();
        $conversation = $this->conversation($first, $second);
        $this->message($conversation, $second, 'private conversation content');

        $this->actingAs($first)
            ->getJson(route('messaging.conversations.show', $conversation))
            ->assertOk()
            ->assertJsonPath('data.id', $conversation->id)
            ->assertJsonPath('data.other_participant.id', $second->id)
            ->assertJsonMissingPath('data.other_participant.email')
            ->assertJsonMissingPath('data.other_participant.phone');

        $this->getJson(route('messaging.messages.index', $conversation))
            ->assertOk()
            ->assertJsonPath('data.0.body', 'private conversation content')
            ->assertJsonMissingPath('data.0.sender_user_id')
            ->assertJsonMissingPath('data.0.email')
            ->assertJsonMissingPath('data.0.phone')
            ->assertJsonMissingPath('data.0.password');

        $this->getJson(route('messaging.conversations.index'))
            ->assertOk()
            ->assertJsonPath('data.0.other_participant.id', $second->id)
            ->assertJsonPath('data.0.last_message.preview', 'private conversation content')
            ->assertJsonPath('data.0.unread', true)
            ->assertJsonMissingPath('data.0.other_participant.email')
            ->assertJsonMissingPath('data.0.other_participant.phone')
            ->assertJsonMissingPath('data.0.other_participant.password');

        $this->actingAs($third)
            ->getJson(route('messaging.conversations.show', $conversation))
            ->assertForbidden();
        $this->getJson(route('messaging.messages.index', $conversation))
            ->assertForbidden();
        $this->postJson(route('messaging.messages.store', $conversation), [
            'body' => 'unauthorized message',
        ])->assertForbidden();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_messaging_pages_render_only_for_authenticated_verified_participants(): void
    {
        $first = $this->user();
        $second = $this->user();
        $third = $this->user();
        $conversation = $this->conversation($first, $second);

        $this->actingAs($first)
            ->get(route('messaging.page'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('messaging/index'));

        $this->get(route('messaging.conversation-page', $conversation))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('messaging/show')
                ->where('conversationId', $conversation->id));

        $this->actingAs($third)
            ->get(route('messaging.conversation-page', $conversation))
            ->assertForbidden();
    }

    public function test_starting_a_conversation_requires_an_accepted_interest_between_the_accounts(): void
    {
        $first = $this->user();
        $second = $this->user();
        $pending = $this->interest($first, $second);

        $this->actingAs($first)
            ->postJson(route('messaging.conversations.from-interest', $pending))
            ->assertForbidden();
        $this->assertDatabaseCount('conversations', 0);

        $pending->status = InterestStatus::Accepted;
        $pending->responded_at = Carbon::now();
        $pending->save();

        $this->postJson(route('messaging.conversations.from-interest', $pending))
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['id', 'archived', 'last_read_message_id', 'other_participant' => ['display_name']],
            ]);
        $this->assertDatabaseCount('conversations', 1);
    }

    public function test_messages_reject_empty_oversized_and_forged_sender_input(): void
    {
        $first = $this->user();
        $second = $this->user();
        $conversation = $this->conversation($first, $second);

        $this->actingAs($first)
            ->postJson(route('messaging.messages.store', $conversation), ['body' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');
        $this->postJson(route('messaging.messages.store', $conversation), [
            'body' => str_repeat('x', Message::MAX_BODY_LENGTH + 1),
        ])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->postJson(route('messaging.messages.store', $conversation), [
            'body' => 'forged',
            'sender_user_id' => $second->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('sender_user_id');
        $this->postJson(route('messaging.messages.store', $conversation), [
            'body' => 'forged',
            'participant_ids' => [$first->id, $second->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('participant_ids');

        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_successful_message_creates_one_private_notification_for_only_the_recipient(): void
    {
        $sender = $this->user();
        $recipient = $this->user();
        $conversation = $this->conversation($sender, $recipient);
        $messageBody = 'This private message must not enter notification data.';

        $this->actingAs($sender)
            ->postJson(route('messaging.messages.store', $conversation), [
                'body' => $messageBody,
            ])
            ->assertCreated()
            ->assertJsonPath('data.body', $messageBody);

        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame(0, $sender->notifications()->count());
        $this->assertSame(1, $recipient->notifications()->count());

        $payload = $recipient->notifications()->firstOrFail()->data;
        $message = $conversation->messages()->firstOrFail();

        $this->assertSame(NewMessageNotification::class, $recipient->notifications()->firstOrFail()->type);
        $this->assertSame([
            'conversation_id' => $conversation->id,
            'message_id' => $message->id,
            'event_type' => NewMessageNotification::EVENT_TYPE,
        ], $payload);
        $this->assertStringNotContainsString($messageBody, json_encode($payload));
        $this->assertArrayNotHasKey('name', $payload);
        $this->assertArrayNotHasKey('email', $payload);
        $this->assertArrayNotHasKey('phone', $payload);
        $this->assertNull($recipient->notifications()->firstOrFail()->read_at);
    }

    public function test_message_and_notification_roll_back_together(): void
    {
        $sender = $this->user();
        $recipient = $this->user();
        $conversation = $this->conversation($sender, $recipient);
        $rolledBack = false;

        try {
            DB::transaction(function () use ($sender, $conversation): void {
                app(SendConversationMessage::class)->execute(
                    $sender,
                    $conversation,
                    'This transaction will roll back.',
                );

                throw new \RuntimeException('Force outer transaction rollback.');
            });
        } catch (\RuntimeException $exception) {
            $rolledBack = $exception->getMessage() === 'Force outer transaction rollback.';
        }

        $this->assertTrue($rolledBack);
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_blocking_in_either_direction_prevents_sending_and_unblocking_is_owned(): void
    {
        $first = $this->user();
        $second = $this->user();
        $third = $this->user();
        $conversation = $this->conversation($first, $second);

        $created = $this->actingAs($second)
            ->postJson(route('messaging.blocks.store', $first))
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($first)
            ->postJson(route('messaging.messages.store', $conversation), ['body' => 'blocked'])
            ->assertForbidden();
        $this->assertDatabaseCount('notifications', 0);

        $this->actingAs($third)
            ->deleteJson(route('messaging.blocks.destroy', $created))
            ->assertForbidden();
        $this->actingAs($second);
        $this->deleteJson(route('messaging.blocks.destroy', $created))
            ->assertOk()
            ->assertJsonPath('data.unblocked', true);

        $this->postJson(route('messaging.messages.store', $conversation), ['body' => 'allowed again'])
            ->assertCreated();
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_reverse_block_keeps_messaging_disabled_after_the_current_user_unblocks(): void
    {
        $first = $this->user();
        $second = $this->user();
        $conversation = $this->conversation($first, $second);
        $this->block($first, $second);
        $reverseBlock = $this->block($second, $first);

        $this->actingAs($first)
            ->deleteJson(route('messaging.blocks.destroy', $reverseBlock))
            ->assertForbidden();

        $firstBlock = UserBlock::query()
            ->where('blocker_user_id', $first->id)
            ->firstOrFail();
        $this->deleteJson(route('messaging.blocks.destroy', $firstBlock))
            ->assertOk();

        $this->postJson(route('messaging.messages.store', $conversation), ['body' => 'still blocked'])
            ->assertForbidden();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_archive_and_read_cursor_updates_are_isolated_per_participant(): void
    {
        $first = $this->user();
        $second = $this->user();
        $conversation = $this->conversation($first, $second);
        $message = $this->message($conversation, $second, 'read cursor target');

        $this->actingAs($first)
            ->patchJson(route('messaging.conversations.archive', $conversation))
            ->assertOk()
            ->assertJsonPath('data.archived', true);
        $this->patchJson(route('messaging.conversations.read-cursor', $conversation), [
            'message_id' => $message->id,
        ])->assertOk()->assertJsonPath('data.last_read_message_id', $message->id);

        $firstParticipant = $conversation->participantRecords()
            ->where('user_id', $first->id)
            ->firstOrFail();
        $secondParticipant = $conversation->participantRecords()
            ->where('user_id', $second->id)
            ->firstOrFail();
        $this->assertNotNull($firstParticipant->archived_at);
        $this->assertNull($secondParticipant->archived_at);
        $this->assertSame($message->id, $firstParticipant->last_read_message_id);
        $this->assertNull($secondParticipant->last_read_message_id);

        $this->actingAs($second)
            ->patchJson(route('messaging.conversations.restore', $conversation))
            ->assertOk();
        $this->assertNotNull($firstParticipant->fresh()->archived_at);
        $this->assertNull($secondParticipant->fresh()->archived_at);
    }

    public function test_read_cursor_rejects_a_message_from_another_conversation(): void
    {
        $first = $this->user();
        $second = $this->user();
        $third = $this->user();
        $outsider = $this->user();
        $conversation = $this->conversation($first, $second);
        $otherConversation = $this->conversation($first, $third);
        $message = $this->message($otherConversation, $third, 'unrelated message');

        $this->actingAs($first)
            ->patchJson(route('messaging.conversations.read-cursor', $conversation), [
                'message_id' => $message->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('message_id');

        $this->actingAs($outsider)
            ->patchJson(route('messaging.conversations.read-cursor', $conversation), [
                'message_id' => $message->id,
            ])
            ->assertForbidden();
    }

    public function test_sender_sees_read_status_after_recipient_advances_their_cursor(): void
    {
        $sender = $this->user();
        $recipient = $this->user();
        $conversation = $this->conversation($sender, $recipient);
        $firstMessage = $this->message($conversation, $sender, 'first outgoing message');
        $secondMessage = $this->message($conversation, $sender, 'second outgoing message');

        $this->actingAs($sender)
            ->getJson(route('messaging.messages.index', $conversation))
            ->assertOk()
            ->assertJsonPath('data.0.read_status', 'sent')
            ->assertJsonPath('data.1.read_status', 'sent');

        $this->assertNull(
            $conversation->participantRecords()
                ->where('user_id', $sender->id)
                ->firstOrFail()
                ->last_read_message_id,
        );

        $this->patchJson(route('messaging.conversations.read-cursor', $conversation), [
            'message_id' => $firstMessage->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('message_id');

        $this->assertNull(
            $conversation->participantRecords()
                ->where('user_id', $sender->id)
                ->firstOrFail()
                ->last_read_message_id,
        );

        $this->actingAs($recipient)
            ->getJson(route('messaging.messages.index', $conversation))
            ->assertOk()
            ->assertJsonPath('data.0.read_status', null)
            ->assertJsonPath('data.1.read_status', null);

        $this->patchJson(route('messaging.conversations.read-cursor', $conversation), [
            'message_id' => $secondMessage->id,
        ])->assertOk()->assertJsonPath(
            'data.last_read_message_id',
            $secondMessage->id,
        );

        $this->patchJson(route('messaging.conversations.read-cursor', $conversation), [
            'message_id' => $firstMessage->id,
        ])->assertOk()->assertJsonPath(
            'data.last_read_message_id',
            $secondMessage->id,
        );

        $this->actingAs($sender)
            ->getJson(route('messaging.messages.index', $conversation))
            ->assertOk()
            ->assertJsonPath('data.0.read_status', 'read')
            ->assertJsonPath('data.1.read_status', 'read')
            ->assertJsonMissingPath('data.0.email')
            ->assertJsonMissingPath('data.1.password');
    }

    public function test_participants_can_add_change_and_view_aggregated_reactions(): void
    {
        $first = $this->user();
        $second = $this->user();
        $conversation = $this->conversation($first, $second);
        $message = $this->message($conversation, $first, 'A message to react to');
        $storeUrl = route('messaging.messages.reactions.store', [
            'conversation' => $conversation,
            'message' => $message,
        ]);

        $this->actingAs($first)
            ->postJson($storeUrl, ['emoji' => '👍'])
            ->assertOk()
            ->assertJsonPath('data.reactions.0.emoji', '👍')
            ->assertJsonPath('data.reactions.0.count', 1)
            ->assertJsonPath('data.reactions.0.reacted_by_me', true);

        $this->postJson($storeUrl, ['emoji' => '❤️'])
            ->assertOk()
            ->assertJsonPath('data.reactions.0.emoji', '❤️')
            ->assertJsonPath('data.reactions.0.reacted_by_me', true);
        $this->assertDatabaseCount('message_reactions', 1);
        $this->assertDatabaseHas('message_reactions', [
            'message_id' => $message->id,
            'user_id' => $first->id,
            'emoji' => '❤️',
        ]);

        $this->actingAs($second)
            ->postJson($storeUrl, ['emoji' => '👍'])
            ->assertOk();

        $firstResponse = $this->actingAs($first)
            ->getJson(route('messaging.messages.index', $conversation))
            ->assertOk()
            ->assertJsonCount(2, 'data.0.reactions')
            ->assertJsonFragment([
                'emoji' => '❤️',
                'count' => 1,
                'reacted_by_me' => true,
            ])
            ->assertJsonFragment([
                'emoji' => '👍',
                'count' => 1,
                'reacted_by_me' => false,
            ])
            ->assertJsonMissingPath('data.0.reactions.0.user_id')
            ->assertJsonMissingPath('data.0.reactions.0.email')
            ->assertJsonMissingPath('data.0.reactions.0.name');

        $this->assertSame('A message to react to', $firstResponse->json('data.0.body'));

        $this->actingAs($second)
            ->getJson(route('messaging.messages.index', $conversation))
            ->assertOk()
            ->assertJsonFragment([
                'emoji' => '❤️',
                'count' => 1,
                'reacted_by_me' => false,
            ])
            ->assertJsonFragment([
                'emoji' => '👍',
                'count' => 1,
                'reacted_by_me' => true,
            ]);
    }

    public function test_users_can_only_have_one_reaction_and_can_remove_their_own_reaction(): void
    {
        $first = $this->user();
        $second = $this->user();
        $conversation = $this->conversation($first, $second);
        $message = $this->message($conversation, $second, 'React or remove');
        $parameters = ['conversation' => $conversation, 'message' => $message];

        $this->actingAs($first)
            ->postJson(route('messaging.messages.reactions.store', $parameters), [
                'emoji' => '👍',
            ])
            ->assertOk();
        $this->postJson(route('messaging.messages.reactions.store', $parameters), [
            'emoji' => '😂',
        ])->assertOk();

        $this->assertDatabaseCount('message_reactions', 1);
        $this->assertDatabaseHas('message_reactions', [
            'message_id' => $message->id,
            'user_id' => $first->id,
            'emoji' => '😂',
        ]);

        $this->deleteJson(route('messaging.messages.reactions.destroy', $parameters))
            ->assertOk()
            ->assertJsonPath('data.reactions', []);
        $this->assertDatabaseCount('message_reactions', 0);

        $this->postJson(route('messaging.messages.reactions.store', $parameters), [
            'emoji' => '💯',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('emoji');
        $this->postJson(route('messaging.messages.reactions.store', $parameters), [
            'emoji' => '🙏',
            'user_id' => $second->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');
        $this->assertDatabaseCount('message_reactions', 0);
    }

    public function test_non_participants_cannot_read_or_change_message_reactions(): void
    {
        $first = $this->user();
        $second = $this->user();
        $outsider = $this->user();
        $conversation = $this->conversation($first, $second);
        $message = $this->message($conversation, $first, 'Private message');
        $parameters = ['conversation' => $conversation, 'message' => $message];

        $this->actingAs($first)
            ->postJson(route('messaging.messages.reactions.store', $parameters), [
                'emoji' => '🙏',
            ])
            ->assertOk();

        $this->actingAs($outsider)
            ->getJson(route('messaging.messages.index', $conversation))
            ->assertForbidden();
        $this->postJson(route('messaging.messages.reactions.store', $parameters), [
            'emoji' => '😂',
        ])->assertForbidden();
        $this->deleteJson(route('messaging.messages.reactions.destroy', $parameters))
            ->assertForbidden();

        $this->assertDatabaseCount('message_reactions', 1);
    }

    public function test_reaction_routes_reject_messages_from_another_conversation(): void
    {
        $first = $this->user();
        $second = $this->user();
        $third = $this->user();
        $fourth = $this->user();
        $conversation = $this->conversation($first, $second);
        $otherConversation = $this->conversation($third, $fourth);
        $message = $this->message($otherConversation, $third, 'Wrong conversation');
        $parameters = ['conversation' => $conversation, 'message' => $message];

        $this->actingAs($first)
            ->postJson(route('messaging.messages.reactions.store', $parameters), [
                'emoji' => '👍',
            ])
            ->assertForbidden();
        $this->deleteJson(route('messaging.messages.reactions.destroy', $parameters))
            ->assertForbidden();

        $this->assertDatabaseCount('message_reactions', 0);
    }

    public function test_blocked_participants_cannot_add_but_can_remove_reactions_and_unblocking_restores_eligibility(): void
    {
        $first = $this->user();
        $second = $this->user();
        $conversation = $this->conversation($first, $second);
        $message = $this->message($conversation, $first, 'Block policy');
        $parameters = ['conversation' => $conversation, 'message' => $message];
        $storeUrl = route('messaging.messages.reactions.store', $parameters);
        $deleteUrl = route('messaging.messages.reactions.destroy', $parameters);

        $this->actingAs($first)
            ->postJson($storeUrl, ['emoji' => '👍'])
            ->assertOk();
        $this->actingAs($second)
            ->postJson($storeUrl, ['emoji' => '❤️'])
            ->assertOk();

        $blockId = $this->actingAs($first)
            ->postJson(route('messaging.blocks.store', $second))
            ->assertCreated()
            ->json('data.id');

        $this->postJson($storeUrl, ['emoji' => '😂'])->assertForbidden();
        $this->actingAs($second)
            ->postJson($storeUrl, ['emoji' => '😮'])
            ->assertForbidden();

        $this->actingAs($first)->deleteJson($deleteUrl)->assertOk();
        $this->assertDatabaseCount('message_reactions', 1);
        $this->actingAs($second)->deleteJson($deleteUrl)->assertOk();
        $this->assertDatabaseCount('message_reactions', 0);

        $this->actingAs($first)
            ->deleteJson(route('messaging.blocks.destroy', $blockId))
            ->assertOk();
        $this->postJson($storeUrl, ['emoji' => '🙏'])->assertOk();
        $this->assertDatabaseCount('message_reactions', 1);
    }

    public function test_participants_can_update_typing_state_and_only_the_other_state_is_returned(): void
    {
        $first = $this->user();
        $second = $this->user();
        $conversation = $this->conversation($first, $second);

        $this->actingAs($first)
            ->postJson(route('messaging.conversations.typing', $conversation), [
                'typing' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.typing', true)
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.body');

        $this->getJson(route('messaging.messages.index', $conversation))
            ->assertOk()
            ->assertJsonPath('other_participant_typing', false);

        $this->actingAs($second)
            ->getJson(route('messaging.messages.index', $conversation))
            ->assertOk()
            ->assertJsonPath('other_participant_typing', true)
            ->assertJsonMissingPath('data.0.email')
            ->assertJsonMissingPath('data.0.body');
    }

    public function test_non_participants_cannot_update_or_read_typing_state(): void
    {
        $first = $this->user();
        $second = $this->user();
        $outsider = $this->user();
        $conversation = $this->conversation($first, $second);

        $this->actingAs($outsider)
            ->postJson(route('messaging.conversations.typing', $conversation), [
                'typing' => true,
            ])
            ->assertForbidden();

        $this->getJson(route('messaging.messages.index', $conversation))
            ->assertForbidden();
    }

    public function test_typing_false_removes_state_and_typing_state_expires_after_its_ttl(): void
    {
        $first = $this->user();
        $second = $this->user();
        $conversation = $this->conversation($first, $second);
        $url = route('messaging.conversations.typing', $conversation);

        $this->actingAs($first)
            ->postJson($url, ['typing' => true])
            ->assertOk();
        $this->postJson($url, ['typing' => false])
            ->assertOk()
            ->assertJsonPath('data.typing', false);

        $this->actingAs($second)
            ->getJson(route('messaging.messages.index', $conversation))
            ->assertOk()
            ->assertJsonPath('other_participant_typing', false);

        $this->actingAs($first)
            ->postJson($url, ['typing' => true])
            ->assertOk();

        $this->travel(10)->seconds();

        $this->actingAs($second)
            ->getJson(route('messaging.messages.index', $conversation))
            ->assertOk()
            ->assertJsonPath('other_participant_typing', false);
    }

    public function test_blocked_conversations_cannot_update_or_expose_typing_state(): void
    {
        $first = $this->user();
        $second = $this->user();
        $conversation = $this->conversation($first, $second);

        $this->actingAs($first)
            ->postJson(route('messaging.conversations.typing', $conversation), [
                'typing' => true,
            ])
            ->assertOk();

        $this->block($second, $first);

        $this->actingAs($second)
            ->getJson(route('messaging.messages.index', $conversation))
            ->assertOk()
            ->assertJsonPath('other_participant_typing', false);

        $this->actingAs($first)
            ->postJson(route('messaging.conversations.typing', $conversation), [
                'typing' => true,
            ])
            ->assertForbidden();
    }

    public function test_typing_requests_reject_message_content_and_store_only_a_timestamp(): void
    {
        $first = $this->user();
        $second = $this->user();
        $conversation = $this->conversation($first, $second);

        $this->actingAs($first)
            ->postJson(route('messaging.conversations.typing', $conversation), [
                'typing' => true,
                'text' => 'private text must not be stored',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('text');

        $this->postJson(route('messaging.conversations.typing', $conversation), [
            'typing' => true,
        ])->assertOk();

        $cachedValue = Cache::store('array')->get(
            'messaging:typing:'.$conversation->getKey().':'.$first->getKey(),
        );
        $this->assertIsInt($cachedValue);

        $this->getJson(route('messaging.messages.index', $conversation))
            ->assertOk()
            ->assertJsonMissingPath('text')
            ->assertJsonMissingPath('content')
            ->assertJsonMissingPath('body');
    }

    public function test_block_list_and_message_responses_do_not_expose_private_user_fields(): void
    {
        $first = $this->user();
        $second = $this->user();

        $first->profile()->create([
            'full_name' => 'Private Name',
            'gender' => 'female',
            'date_of_birth' => '1990-01-01',
            'country' => 'Example',
            'city' => 'Example City',
            'marital_status' => 'never_married',
            'bio' => 'Sensitive biography',
        ]);

        $this->actingAs($first)
            ->postJson(route('messaging.blocks.store', $second))
            ->assertCreated()
            ->assertJsonMissingPath('data.email')
            ->assertJsonMissingPath('data.password');

        $this->getJson(route('messaging.blocks.index'))
            ->assertOk()
            ->assertJsonMissingPath('data.0.email')
            ->assertJsonMissingPath('data.0.phone')
            ->assertJsonMissingPath('data.0.password')
            ->assertJsonMissingPath('data.0.bio')
            ->assertJsonMissingPath('data.0.date_of_birth');
    }

    public function test_reports_are_limited_to_the_other_conversation_participant_and_never_return_report_data(): void
    {
        $first = $this->user();
        $second = $this->user();
        $third = $this->user();
        $conversation = $this->conversation($first, $second);
        $message = $this->message($conversation, $second, 'reported content');

        $this->actingAs($first)
            ->postJson(route('messaging.reports.store', $conversation), [
                'reason' => 'inappropriate behavior',
                'details' => 'Please review this message.',
                'message_id' => $message->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.submitted', true)
            ->assertJsonMissingPath('data.reporter_user_id')
            ->assertJsonMissingPath('data.reported_user_id')
            ->assertJsonMissingPath('data.details');
        $this->assertDatabaseCount('message_reports', 1);

        $otherConversation = $this->conversation($third, $this->user());
        $this->postJson(route('messaging.reports.store', $otherConversation), [
            'reason' => 'unrelated',
        ])->assertForbidden();
        $this->actingAs($first)
            ->postJson(route('messaging.reports.store', $conversation), [
                'reason' => 'forged target',
                'reported_user_id' => $third->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reported_user_id');
        $this->getJson('/messaging/reports')->assertNotFound();

        $this->assertFalse(
            Gate::forUser($first)->allows('viewAny', MessageReport::class),
        );
    }

    public function test_family_member_does_not_gain_messaging_access(): void
    {
        $owner = $this->user();
        $familyMember = $this->user();
        $participant = $this->user();
        $conversation = $this->conversation($owner, $participant);
        $message = $this->message($conversation, $owner, 'Family-private reaction');
        $invitation = new FamilyInvitation;
        $invitation->owner_user_id = $owner->id;
        $invitation->invited_user_id = $familyMember->id;
        $invitation->relationship_type = 'parent';
        $invitation->status = FamilyInvitationStatus::Accepted;
        $invitation->permissions = ['view_limited_profile'];
        $invitation->responded_at = Carbon::now();
        $invitation->save();

        $this->actingAs($familyMember)
            ->getJson(route('messaging.conversations.show', $conversation))
            ->assertForbidden();
        $this->postJson(route('messaging.messages.store', $conversation), ['body' => 'unauthorized'])
            ->assertForbidden();
        $this->getJson(route('messaging.messages.index', $conversation))
            ->assertForbidden();
        $this->postJson(route('messaging.messages.reactions.store', [
            'conversation' => $conversation,
            'message' => $message,
        ]), ['emoji' => '👍'])->assertForbidden();
        $this->deleteJson(route('messaging.messages.reactions.destroy', [
            'conversation' => $conversation,
            'message' => $message,
        ]))->assertForbidden();
        $this->assertDatabaseCount('message_reactions', 0);
    }

    public function test_message_send_rate_limit_is_enforced(): void
    {
        $first = $this->user();
        $second = $this->user();
        $conversation = $this->conversation($first, $second);
        $this->actingAs($first);

        for ($count = 0; $count < 20; $count++) {
            $this->postJson(route('messaging.messages.store', $conversation), [
                'body' => "message {$count}",
            ])->assertCreated();
        }

        $this->postJson(route('messaging.messages.store', $conversation), ['body' => 'rate limited'])
            ->assertTooManyRequests();
        $this->assertDatabaseCount('messages', 20);
    }

    public function test_message_cursor_pagination_returns_each_page_in_chronological_order(): void
    {
        $first = $this->user();
        $second = $this->user();
        $conversation = $this->conversation($first, $second);

        for ($number = 1; $number <= 55; $number++) {
            $this->message($conversation, $first, "message {$number}");
        }

        $firstPage = $this->actingAs($first)
            ->getJson(route('messaging.messages.index', $conversation))
            ->assertOk();
        $firstData = $firstPage->json('data');
        $this->assertCount(50, $firstData);
        $this->assertSame('message 6', $firstData[0]['body']);
        $this->assertSame('message 55', $firstData[49]['body']);
        $this->assertTrue($firstPage->json('has_more_pages'));

        $cursor = $firstPage->json('next_cursor');
        $secondPage = $this->getJson(route('messaging.messages.index', [
            'conversation' => $conversation,
            'cursor' => $cursor,
        ]))->assertOk();
        $this->assertSame(['message 1', 'message 2', 'message 3', 'message 4', 'message 5'], array_column(
            $secondPage->json('data'),
            'body',
        ));
    }

    private function user(bool $verified = true): User
    {
        return User::factory()->create([
            'email_verified_at' => $verified ? Carbon::now() : null,
        ]);
    }

    private function interest(
        User $sender,
        User $recipient,
        InterestStatus $status = InterestStatus::Pending,
    ): Interest {
        $interest = new Interest;
        $interest->sender_user_id = $sender->id;
        $interest->recipient_user_id = $recipient->id;
        $interest->status = $status;
        $interest->responded_at = $status === InterestStatus::Pending ? null : Carbon::now();
        $interest->save();

        return $interest;
    }

    private function conversation(User $first, User $second): Conversation
    {
        return app(StartConversationFromInterest::class)->execute(
            $first,
            $this->interest($first, $second, InterestStatus::Accepted),
        );
    }

    private function message(Conversation $conversation, User $sender, string $body): Message
    {
        $message = new Message;
        $message->conversation_id = $conversation->id;
        $message->sender_user_id = $sender->id;
        $message->body = $body;
        $message->save();

        return $message;
    }

    private function block(User $blocker, User $blocked): UserBlock
    {
        $block = new UserBlock;
        $block->blocker_user_id = $blocker->getKey();
        $block->blocked_user_id = $blocked->getKey();
        $block->save();

        return $block;
    }
}
