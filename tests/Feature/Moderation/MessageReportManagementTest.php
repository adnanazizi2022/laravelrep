<?php

namespace Tests\Feature\Moderation;

use App\Enums\InterestStatus;
use App\Enums\MessageReportStatus;
use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\Interest;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\User;
use App\Services\StartConversationFromInterest;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class MessageReportManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_report_management_endpoints(): void
    {
        $report = $this->createReport();

        $this->getJson(route('moderation.reports.index'))->assertUnauthorized();
        $this->getJson(route('moderation.reports.show', $report))->assertUnauthorized();
        $this->patchJson(route('moderation.reports.status.update', $report), [
            'status' => MessageReportStatus::Resolved->value,
        ])->assertUnauthorized();
    }

    public function test_ordinary_users_cannot_access_reports_or_audit_logs(): void
    {
        $report = $this->createReport();

        $this->actingAs(User::factory()->create())
            ->getJson(route('moderation.reports.index'))
            ->assertForbidden();
        $this->getJson(route('moderation.reports.show', $report))
            ->assertForbidden();
        $this->patchJson(route('moderation.reports.status.update', $report), [
            'status' => MessageReportStatus::Resolved->value,
        ])->assertForbidden();

        $this->assertDatabaseCount('message_report_audits', 0);
    }

    public function test_moderators_can_list_and_filter_reports_with_minimal_identity_fields(): void
    {
        $pending = $this->createReport();
        $underReview = $this->createReport();
        $underReview->status = MessageReportStatus::UnderReview;
        $underReview->save();
        $moderator = $this->moderator();

        $this->actingAs($moderator)
            ->getJson(route('moderation.reports.index', ['per_page' => 1]))
            ->assertOk()
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.reporter.id', $underReview->reporter_user_id)
            ->assertJsonMissingPath('data.0.reporter.email')
            ->assertJsonMissingPath('data.0.details')
            ->assertJsonMissingPath('data.0.reported_message');

        $this->getJson(route('moderation.reports.index', [
            'status' => MessageReportStatus::Pending->value,
        ]))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $pending->getKey());
    }

    public function test_moderator_can_view_only_the_exact_reported_message_and_reporter_identity(): void
    {
        $report = $this->createReport(messageBody: 'Only this message is under review.');
        $otherMessage = $this->createMessage(
            $report->conversation,
            $report->reportedUser,
            'A different conversation message must not be included.',
        );

        $this->actingAs($this->moderator())
            ->getJson(route('moderation.reports.show', $report))
            ->assertOk()
            ->assertJsonPath('data.id', $report->getKey())
            ->assertJsonPath('data.reporter.id', $report->reporter_user_id)
            ->assertJsonPath('data.reporter.name', $report->reporter->name)
            ->assertJsonPath('data.reported_user.id', $report->reported_user_id)
            ->assertJsonPath('data.reported_message.id', $report->message_id)
            ->assertJsonPath('data.reported_message.body', 'Only this message is under review.')
            ->assertJsonMissingPath('data.reporter.email')
            ->assertJsonMissingPath('data.reported_user.email')
            ->assertJsonMissingPath('data.conversation')
            ->assertJsonMissingPath('data.messages')
            ->assertJsonMissingPath('data.reported_message.sender_user_id')
            ->assertJsonMissing(['body' => $otherMessage->body]);
    }

    public function test_database_rejects_a_reported_message_from_another_conversation(): void
    {
        $report = $this->createReport();
        $originalMessageId = $report->message_id;
        $otherConversation = $this->createConversation(
            User::factory()->create(),
            User::factory()->create(),
        );
        $otherMessage = $this->createMessage(
            $otherConversation,
            $report->reportedUser,
            'Message from another conversation.',
        );

        try {
            DB::table('message_reports')
                ->where('id', $report->getKey())
                ->update(['message_id' => $otherMessage->getKey()]);
            $this->fail('The composite foreign key should reject a message from another conversation.');
        } catch (QueryException) {
            $this->assertDatabaseHas('message_reports', [
                'id' => $report->getKey(),
                'message_id' => $originalMessageId,
            ]);
        }

        $this->actingAs($this->moderator())
            ->getJson(route('moderation.reports.show', $report))
            ->assertOk()
            ->assertJsonPath('data.reported_message.id', $originalMessageId)
            ->assertJsonPath('data.reported_message.body', 'Reported content.')
            ->assertJsonMissing(['body' => $otherMessage->body]);
    }

    public function test_allowed_status_transitions_are_audited_once_with_optional_notes(): void
    {
        $report = $this->createReport();
        $moderator = $this->moderator();

        $this->actingAs($moderator)
            ->patchJson(route('moderation.reports.status.update', $report), [
                'status' => MessageReportStatus::UnderReview->value,
                'moderator_note' => 'Reviewing the reported content.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', MessageReportStatus::UnderReview->value)
            ->assertJsonPath('data.moderator_note', 'Reviewing the reported content.');

        $this->assertDatabaseHas('message_report_audits', [
            'message_report_id' => $report->getKey(),
            'moderator_user_id' => $moderator->getKey(),
            'previous_status' => MessageReportStatus::Pending->value,
            'new_status' => MessageReportStatus::UnderReview->value,
            'moderator_note' => 'Reviewing the reported content.',
        ]);
        $this->assertSame(1, $report->moderationAudits()->count());

        $this->patchJson(route('moderation.reports.status.update', $report), [
            'status' => MessageReportStatus::Resolved->value,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', MessageReportStatus::Resolved->value)
            ->assertJsonPath('data.moderator_note', null);

        $this->assertSame(2, $report->moderationAudits()->count());
        $this->assertDatabaseHas('message_report_audits', [
            'message_report_id' => $report->getKey(),
            'moderator_user_id' => $moderator->getKey(),
            'previous_status' => MessageReportStatus::UnderReview->value,
            'new_status' => MessageReportStatus::Resolved->value,
            'moderator_note' => null,
        ]);
    }

    public function test_pending_reports_can_be_resolved_or_rejected_directly(): void
    {
        $resolved = $this->createReport();
        $rejected = $this->createReport();
        $this->actingAs($this->moderator());

        $this->patchJson(route('moderation.reports.status.update', $resolved), [
            'status' => MessageReportStatus::Resolved->value,
        ])->assertOk();
        $this->patchJson(route('moderation.reports.status.update', $rejected), [
            'status' => MessageReportStatus::Rejected->value,
        ])->assertOk();

        $this->assertSame(1, $resolved->moderationAudits()->count());
        $this->assertSame(1, $rejected->moderationAudits()->count());
    }

    public function test_under_review_reports_can_be_rejected(): void
    {
        $report = $this->createReport();
        $report->status = MessageReportStatus::UnderReview;
        $report->save();

        $this->actingAs($this->moderator())
            ->patchJson(route('moderation.reports.status.update', $report), [
                'status' => MessageReportStatus::Rejected->value,
            ])->assertOk()
            ->assertJsonPath('data.status', MessageReportStatus::Rejected->value);

        $this->assertDatabaseHas('message_report_audits', [
            'message_report_id' => $report->getKey(),
            'previous_status' => MessageReportStatus::UnderReview->value,
            'new_status' => MessageReportStatus::Rejected->value,
        ]);
    }

    public function test_invalid_or_terminal_status_transitions_do_not_create_audit_entries(): void
    {
        $report = $this->createReport();
        $this->actingAs($this->moderator());

        $this->patchJson(route('moderation.reports.status.update', $report), [
            'status' => 'not_a_status',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $report->status = MessageReportStatus::Resolved;
        $report->save();

        $this->patchJson(route('moderation.reports.status.update', $report), [
            'status' => MessageReportStatus::Pending->value,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertSame(0, $report->moderationAudits()->count());
    }

    public function test_status_update_rejects_spoofed_report_moderator_and_ownership_fields(): void
    {
        $report = $this->createReport();
        $anotherUser = User::factory()->create();

        $this->actingAs($this->moderator())
            ->patchJson(route('moderation.reports.status.update', $report), [
                'status' => MessageReportStatus::UnderReview->value,
                'report_id' => $anotherUser->getKey(),
                'moderator_user_id' => $anotherUser->getKey(),
                'reporter_user_id' => $anotherUser->getKey(),
                'reported_user_id' => $anotherUser->getKey(),
                'message_id' => $anotherUser->getKey(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'report_id',
                'moderator_user_id',
                'reporter_user_id',
                'reported_user_id',
                'message_id',
            ]);

        $this->assertSame(MessageReportStatus::Pending, $report->fresh()->status);
        $this->assertSame(0, $report->moderationAudits()->count());
    }

    public function test_overlong_moderator_note_is_rejected_without_writing_audit(): void
    {
        $report = $this->createReport();

        $this->actingAs($this->moderator())
            ->patchJson(route('moderation.reports.status.update', $report), [
                'status' => MessageReportStatus::UnderReview->value,
                'moderator_note' => str_repeat('x', 2001),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('moderator_note');

        $this->assertSame(0, $report->moderationAudits()->count());
    }

    public function test_moderation_audit_entries_cannot_be_updated_or_deleted_through_the_model(): void
    {
        $report = $this->createReport();
        $this->actingAs($this->moderator())
            ->patchJson(route('moderation.reports.status.update', $report), [
                'status' => MessageReportStatus::UnderReview->value,
            ])->assertOk();

        $audit = $report->moderationAudits()->firstOrFail();

        try {
            $audit->moderator_note = 'tampered';
            $audit->save();
            $this->fail('Updating an audit entry should throw.');
        } catch (LogicException $exception) {
            $this->assertSame('Moderation audit entries are immutable.', $exception->getMessage());
        }

        try {
            $audit->delete();
            $this->fail('Deleting an audit entry should throw.');
        } catch (LogicException $exception) {
            $this->assertSame('Moderation audit entries are immutable.', $exception->getMessage());
        }

        $this->assertSame(1, $report->moderationAudits()->count());
    }

    public function test_existing_report_submission_still_creates_a_pending_private_report(): void
    {
        $reporter = User::factory()->create();
        $reportedUser = User::factory()->create();
        $conversation = $this->createConversation($reporter, $reportedUser);
        $message = $this->createMessage($conversation, $reportedUser, 'Reported message body.');

        $this->actingAs($reporter)
            ->postJson(route('messaging.reports.store', $conversation), [
                'reason' => 'inappropriate behavior',
                'details' => 'Please review this report.',
                'message_id' => $message->getKey(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.submitted', true);

        $this->assertDatabaseHas('message_reports', [
            'conversation_id' => $conversation->getKey(),
            'message_id' => $message->getKey(),
            'reporter_user_id' => $reporter->getKey(),
            'reported_user_id' => $reportedUser->getKey(),
            'status' => MessageReportStatus::Pending->value,
        ]);
        $this->assertDatabaseCount('message_report_audits', 0);
    }

    public function test_audit_entries_are_not_available_through_an_ordinary_user_endpoint(): void
    {
        $report = $this->createReport();
        $this->actingAs($this->moderator())
            ->patchJson(route('moderation.reports.status.update', $report), [
                'status' => MessageReportStatus::UnderReview->value,
            ])->assertOk();

        $this->actingAs(User::factory()->create())
            ->getJson('/moderation/reports/audits')
            ->assertNotFound();
    }

    private function moderator(): User
    {
        return User::factory()->create(['role' => UserRole::Moderator]);
    }

    private function createReport(
        string $messageBody = 'Reported content.',
    ): MessageReport {
        $reporter = User::factory()->create();
        $reportedUser = User::factory()->create();
        $conversation = $this->createConversation($reporter, $reportedUser);
        $message = $this->createMessage($conversation, $reportedUser, $messageBody);

        $report = new MessageReport;
        $report->conversation_id = $conversation->getKey();
        $report->message_id = $message->getKey();
        $report->reporter_user_id = $reporter->getKey();
        $report->reported_user_id = $reportedUser->getKey();
        $report->reason = 'inappropriate behavior';
        $report->details = 'Submitted report details.';
        $report->status = MessageReportStatus::Pending;
        $report->save();

        return $report;
    }

    private function createConversation(User $first, User $second): Conversation
    {
        $interest = new Interest;
        $interest->sender_user_id = $first->getKey();
        $interest->recipient_user_id = $second->getKey();
        $interest->status = InterestStatus::Accepted;
        $interest->responded_at = Carbon::now();
        $interest->save();

        return app(StartConversationFromInterest::class)->execute($first, $interest);
    }

    private function createMessage(
        Conversation $conversation,
        User $sender,
        string $body,
    ): Message {
        $message = new Message;
        $message->conversation_id = $conversation->getKey();
        $message->sender_user_id = $sender->getKey();
        $message->body = $body;
        $message->save();

        return $message;
    }
}
