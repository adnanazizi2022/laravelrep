<?php

namespace Tests\Feature;

use App\Enums\FamilyInvitationStatus;
use App\Enums\InterestStatus;
use App\Enums\MessageReportStatus;
use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\FamilyInvitation;
use App\Models\Interest;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\SendConversationMessage;
use App\Services\StartConversationFromInterest;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MessagingFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_accepted_interest_creates_one_normalized_conversation_and_two_participants(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $interest = $this->interest($sender, $recipient, InterestStatus::Accepted);
        $lowUserId = min($sender->id, $recipient->id);
        $highUserId = max($sender->id, $recipient->id);

        $conversation = app(StartConversationFromInterest::class)
            ->execute($recipient, $interest);

        $this->assertDatabaseHas('conversations', [
            'id' => $conversation->id,
            'participant_low_user_id' => $lowUserId,
            'participant_high_user_id' => $highUserId,
        ]);
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('conversation_participants', 2);
        $this->assertDatabaseHas('conversation_participants', [
            'conversation_id' => $conversation->id,
            'user_id' => $sender->id,
        ]);
        $this->assertDatabaseHas('conversation_participants', [
            'conversation_id' => $conversation->id,
            'user_id' => $recipient->id,
        ]);

        $reversedAcceptedInterest = $this->interest(
            $recipient,
            $sender,
            InterestStatus::Accepted,
        );
        $sameConversation = app(StartConversationFromInterest::class)
            ->execute($sender, $reversedAcceptedInterest);

        $this->assertSame($conversation->id, $sameConversation->id);
        $this->assertDatabaseCount('conversations', 1);
    }

    public function test_only_accepted_interests_between_the_two_users_can_start_a_conversation(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $thirdUser = User::factory()->create();
        $pending = $this->interest($sender, $recipient);
        $accepted = $this->interest($sender, $thirdUser, InterestStatus::Accepted);

        $this->assertFalse(
            Gate::forUser($sender)->allows(
                'startFromInterest',
                [Conversation::class, $pending],
            ),
        );
        $this->assertFalse(
            Gate::forUser($recipient)->allows(
                'startFromInterest',
                [Conversation::class, $accepted],
            ),
        );

        try {
            app(StartConversationFromInterest::class)->execute($sender, $pending);
            $this->fail('A pending interest must not create a conversation.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('conversations', 0);
        }
    }

    public function test_only_conversation_participants_can_view_and_send_and_family_does_not_grant_access(): void
    {
        $owner = User::factory()->create();
        $participant = User::factory()->create();
        $thirdUser = User::factory()->create();
        $conversation = $this->conversation($owner, $participant);
        $message = $this->message($conversation, $owner);

        $familyInvitation = new FamilyInvitation;
        $familyInvitation->owner_user_id = $owner->getKey();
        $familyInvitation->invited_user_id = $thirdUser->getKey();
        $familyInvitation->relationship_type = 'parent';
        $familyInvitation->status = FamilyInvitationStatus::Accepted;
        $familyInvitation->permissions = ['view_limited_profile'];
        $familyInvitation->responded_at = Carbon::now();
        $familyInvitation->save();

        $this->assertTrue(Gate::forUser($owner)->allows('view', $conversation));
        $this->assertTrue(Gate::forUser($participant)->allows('view', $conversation));
        $this->assertTrue(Gate::forUser($thirdUser)->allows('viewProfile', $familyInvitation));
        $this->assertFalse(Gate::forUser($thirdUser)->allows('view', $conversation));
        $this->assertTrue(
            Gate::forUser($participant)->allows('send', [Message::class, $conversation]),
        );
        $this->assertFalse(Gate::forUser($thirdUser)->allows('send', [Message::class, $conversation]));
        $this->assertFalse(Gate::forUser($thirdUser)->allows('view', $message));
    }

    public function test_blocking_either_direction_disables_sending_but_preserves_history_access(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $conversation = $this->conversation($first, $second);
        $message = $this->message($conversation, $first);
        $this->block($second, $first);

        $this->assertTrue(Gate::forUser($first)->allows('view', $conversation));
        $this->assertTrue(Gate::forUser($second)->allows('view', $conversation));
        $this->assertFalse(
            Gate::forUser($first)->allows('send', [Message::class, $conversation]),
        );
        $this->assertFalse(
            Gate::forUser($second)->allows('send', [Message::class, $conversation]),
        );
        $this->assertTrue(Gate::forUser($second)->allows('view', $message));
    }

    public function test_blocked_pair_cannot_create_conversation_and_self_block_is_forbidden(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $interest = $this->interest($first, $second, InterestStatus::Accepted);
        $this->block($first, $second);

        $this->assertFalse(
            Gate::forUser($second)->allows(
                'startFromInterest',
                [Conversation::class, $interest],
            ),
        );

        try {
            app(StartConversationFromInterest::class)->execute($second, $interest);
            $this->fail('A blocked pair must not create a conversation.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('conversations', 0);
        }

        $this->assertFalse(Gate::forUser($first)->allows('create', [UserBlock::class, $first]));
    }

    public function test_suspended_participants_cannot_start_a_new_conversation(): void
    {
        foreach (['sender', 'recipient'] as $suspendedRole) {
            $sender = User::factory()->create();
            $recipient = User::factory()->create();
            $interest = $this->interest($sender, $recipient, InterestStatus::Accepted);
            $suspendedUser = $suspendedRole === 'sender' ? $sender : $recipient;
            $initiator = $suspendedRole === 'sender' ? $sender : $recipient;
            $suspendedUser->forceFill(['suspended_at' => now()])->save();

            try {
                app(StartConversationFromInterest::class)->execute($initiator, $interest);
                $this->fail('A suspended participant must not start a new conversation.');
            } catch (AuthorizationException) {
                $this->assertDatabaseCount('conversations', 0);
            }
        }
    }

    public function test_suspension_blocks_new_messages_but_preserves_history_and_expiry_restores_messaging(): void
    {
        foreach (['first', 'second'] as $suspendedSide) {
            $first = User::factory()->create();
            $second = User::factory()->create();
            $conversation = $this->conversation($first, $second);
            $existingMessage = $this->message($conversation, $first);
            $suspendedUser = $suspendedSide === 'first' ? $first : $second;
            $activeUser = $suspendedSide === 'first' ? $second : $first;
            $expiresAt = now()->addMinute();
            $suspendedUser->forceFill([
                'suspended_at' => now(),
                'suspension_expires_at' => $expiresAt,
            ])->save();
            $messageCount = Message::query()->count();

            $this->assertTrue(Gate::forUser($activeUser)->allows('view', $conversation));
            $this->actingAs($activeUser)
                ->getJson(route('messaging.messages.index', $conversation))
                ->assertOk()
                ->assertJsonPath('data.0.body', 'A plain-text message.');
            $this->assertSame('A plain-text message.', $existingMessage->fresh()->body);

            foreach ([$first, $second] as $sender) {
                $this->assertFalse(
                    Gate::forUser($sender)->allows('send', [Message::class, $conversation]),
                );

                try {
                    app(SendConversationMessage::class)
                        ->execute($sender, $conversation, 'Must not be sent.');
                    $this->fail('Neither participant may send while either account is suspended.');
                } catch (AuthorizationException) {
                    $this->assertDatabaseCount('messages', $messageCount);
                }
            }

            $this->travelTo($expiresAt->copy()->addSecond());
            $message = app(SendConversationMessage::class)
                ->execute($activeUser, $conversation, 'After suspension expiry.');
            $this->assertSame('After suspension expiry.', $message->body);
            $this->assertSame('A plain-text message.', $existingMessage->fresh()->body);
            $this->travelBack();
        }
    }

    public function test_reactivation_restores_messaging_in_an_existing_conversation(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $conversation = $this->conversation($sender, $recipient);
        $existingMessage = $this->message($conversation, $sender);
        $recipient->forceFill(['suspended_at' => now()])->save();
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        try {
            app(SendConversationMessage::class)
                ->execute($sender, $conversation, 'Blocked until reactivation.');
            $this->fail('Messaging must remain blocked while a participant is suspended.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('messages', 1);
        }

        $this->actingAs($admin)
            ->postJson(route('admin.users.reactivate', $recipient), [
                'reason' => 'Review completed.',
            ])
            ->assertOk()
            ->assertJsonPath('data.account_status', 'active');

        $message = app(SendConversationMessage::class)
            ->execute($sender, $conversation, 'After reactivation.');
        $this->assertSame('After reactivation.', $message->body);
        $this->assertSame('A plain-text message.', $existingMessage->fresh()->body);
    }

    public function test_report_creation_is_limited_to_a_participant_reporting_the_other_user_and_their_message(): void
    {
        $reporter = User::factory()->create();
        $reported = User::factory()->create();
        $thirdUser = User::factory()->create();
        $conversation = $this->conversation($reporter, $reported);
        $message = $this->message($conversation, $reported);

        $validReport = $this->report($conversation, $reporter, $reported, $message);
        $thirdPartyReport = $this->report($conversation, $thirdUser, $reported, $message);
        $wrongTargetReport = $this->report($conversation, $reporter, $reporter, $message);

        $this->assertTrue(Gate::forUser($reporter)->allows('create', $validReport));
        $this->assertFalse(Gate::forUser($thirdUser)->allows('create', $thirdPartyReport));
        $this->assertFalse(Gate::forUser($reporter)->allows('create', $wrongTargetReport));
        $this->assertFalse(Gate::forUser($reporter)->allows('viewAny', MessageReport::class));
        $this->assertFalse(Gate::forUser($reporter)->allows('view', $validReport));
    }

    public function test_messaging_schema_has_required_fields_constraints_indexes_and_restrictive_retention(): void
    {
        foreach ([
            'conversations',
            'conversation_participants',
            'messages',
            'user_blocks',
            'message_reports',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }

        $this->assertTrue(Schema::hasColumns('conversations', [
            'participant_low_user_id',
            'participant_high_user_id',
        ]));
        $this->assertTrue(Schema::hasColumns('conversation_participants', [
            'archived_at',
            'last_read_message_id',
        ]));
        $this->assertTrue(Schema::hasColumn('messages', 'body'));
        $this->assertTrue(Schema::hasColumns('user_blocks', [
            'blocker_user_id',
            'blocked_user_id',
        ]));
        $this->assertTrue(Schema::hasColumns('message_reports', [
            'reporter_user_id',
            'reported_user_id',
            'reason',
            'status',
        ]));

        $conversationIndexes = Schema::getIndexes('conversations');
        $this->assertContains(
            ['participant_low_user_id', 'participant_high_user_id'],
            array_column($conversationIndexes, 'columns'),
        );
        $this->assertTrue(collect($conversationIndexes)->contains(
            fn (array $index): bool => $index['columns']
                === ['participant_low_user_id', 'participant_high_user_id']
                && $index['unique'],
        ));

        $participantIndexes = Schema::getIndexes('conversation_participants');
        $this->assertTrue(collect($participantIndexes)->contains(
            fn (array $index): bool => $index['columns'] === ['conversation_id', 'user_id']
                && $index['unique'],
        ));

        $blockIndexes = Schema::getIndexes('user_blocks');
        $this->assertTrue(collect($blockIndexes)->contains(
            fn (array $index): bool => $index['columns'] === ['blocker_user_id', 'blocked_user_id']
                && $index['unique'],
        ));

        $messageIndexes = Schema::getIndexes('messages');
        $this->assertTrue(collect($messageIndexes)->contains(
            fn (array $index): bool => $index['columns'] === ['conversation_id', 'id']
                && $index['unique'],
        ));

        $reportIndexes = Schema::getIndexes('message_reports');
        $this->assertTrue(collect($reportIndexes)->contains(
            fn (array $index): bool => $index['columns'] === ['conversation_id', 'message_id'],
        ));

        foreach ([
            'conversations' => ['participant_low_user_id', 'participant_high_user_id'],
            'messages' => ['conversation_id', 'sender_user_id'],
            'conversation_participants' => ['conversation_id', 'user_id'],
            'user_blocks' => ['blocker_user_id', 'blocked_user_id'],
            'message_reports' => ['conversation_id', 'reporter_user_id', 'reported_user_id'],
        ] as $table => $columns) {
            $foreignKeys = Schema::getForeignKeys($table);

            foreach ($columns as $column) {
                $foreignKey = collect($foreignKeys)->first(
                    fn (array $foreignKey): bool => $foreignKey['columns'] === [$column],
                );
                $this->assertNotNull($foreignKey, "{$table}.{$column} must be a foreign key.");
                $this->assertSame('restrict', $foreignKey['on_delete']);
            }
        }

        $readCursorForeignKey = collect(Schema::getForeignKeys('conversation_participants'))
            ->first(fn (array $foreignKey): bool => $foreignKey['columns']
                === ['conversation_id', 'last_read_message_id']);
        $this->assertNotNull($readCursorForeignKey);
        $this->assertSame('messages', $readCursorForeignKey['foreign_table']);
        $this->assertSame(['conversation_id', 'id'], $readCursorForeignKey['foreign_columns']);
        $this->assertSame('restrict', $readCursorForeignKey['on_delete']);

        $reportMessageForeignKey = collect(Schema::getForeignKeys('message_reports'))
            ->first(fn (array $foreignKey): bool => $foreignKey['columns']
                === ['conversation_id', 'message_id']);
        $this->assertNotNull($reportMessageForeignKey);
        $this->assertSame('messages', $reportMessageForeignKey['foreign_table']);
        $this->assertSame(['conversation_id', 'id'], $reportMessageForeignKey['foreign_columns']);
        $this->assertSame('restrict', $reportMessageForeignKey['on_delete']);

        $reportStatus = collect(Schema::getColumns('message_reports'))
            ->firstWhere('name', 'status');
        $this->assertSame('pending', trim($reportStatus['default'], "'"));

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_database_rejects_noncanonical_conversation_participant_order(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $timestamp = Carbon::now();

        $this->expectException(QueryException::class);
        DB::table('conversations')->insert([
            'participant_low_user_id' => $second->getKey(),
            'participant_high_user_id' => $first->getKey(),
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    public function test_database_rejects_updates_to_noncanonical_conversation_participant_order(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $conversation = $this->conversation($first, $second);

        $this->expectException(QueryException::class);
        DB::table('conversations')
            ->where('id', $conversation->getKey())
            ->update(['participant_high_user_id' => min($first->getKey(), $second->getKey())]);
    }

    public function test_database_rejects_read_cursor_message_from_another_conversation(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $third = User::factory()->create();
        $fourth = User::factory()->create();
        $conversation = $this->conversation($first, $second);
        $otherConversation = $this->conversation($third, $fourth);
        $message = $this->message($otherConversation, $third);

        $this->expectException(QueryException::class);
        $conversation->participantRecords()
            ->where('user_id', $first->getKey())
            ->update(['last_read_message_id' => $message->getKey()]);
    }

    public function test_report_allows_null_message_and_rejects_message_from_another_conversation(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $third = User::factory()->create();
        $fourth = User::factory()->create();
        $conversation = $this->conversation($first, $second);
        $otherConversation = $this->conversation($third, $fourth);
        $message = $this->message($otherConversation, $third);
        $timestamp = Carbon::now();

        DB::table('message_reports')->insert([
            'conversation_id' => $conversation->getKey(),
            'message_id' => null,
            'reporter_user_id' => $first->getKey(),
            'reported_user_id' => $second->getKey(),
            'reason' => 'conversation report',
            'status' => 'pending',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $this->assertDatabaseHas('message_reports', [
            'conversation_id' => $conversation->getKey(),
            'message_id' => null,
        ]);

        $this->expectException(QueryException::class);
        DB::table('message_reports')->insert([
            'conversation_id' => $conversation->getKey(),
            'message_id' => $message->getKey(),
            'reporter_user_id' => $first->getKey(),
            'reported_user_id' => $second->getKey(),
            'reason' => 'mismatched message',
            'status' => 'pending',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    private function interest(
        User $sender,
        User $recipient,
        InterestStatus $status = InterestStatus::Pending,
    ): Interest {
        $interest = new Interest;
        $interest->sender_user_id = $sender->getKey();
        $interest->recipient_user_id = $recipient->getKey();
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

    private function message(Conversation $conversation, User $sender): Message
    {
        $message = new Message;
        $message->conversation_id = $conversation->getKey();
        $message->sender_user_id = $sender->getKey();
        $message->body = 'A plain-text message.';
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

    private function report(
        Conversation $conversation,
        User $reporter,
        User $reported,
        ?Message $message = null,
    ): MessageReport {
        $report = new MessageReport;
        $report->conversation_id = $conversation->getKey();
        $report->message_id = $message?->getKey();
        $report->reporter_user_id = $reporter->getKey();
        $report->reported_user_id = $reported->getKey();
        $report->reason = 'inappropriate';
        $report->status = MessageReportStatus::Pending;

        return $report;
    }
}
