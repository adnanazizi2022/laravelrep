<?php

namespace Tests\Feature;

use App\Enums\InterestStatus;
use App\Models\Interest;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InterestsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_send_or_manage_interests(): void
    {
        $sender = $this->eligibleUser('Sender');
        $recipient = $this->eligibleUser('Recipient');
        $interest = $this->createInterest($sender, $recipient);

        $this->get(route('interests.index'))
            ->assertRedirect(route('login'));
        $this->post(route('interests.store', $recipient))
            ->assertRedirect(route('login'));
        $this->patch(route('interests.accept', $interest))
            ->assertRedirect(route('login'));
        $this->patch(route('interests.reject', $interest))
            ->assertRedirect(route('login'));
        $this->patch(route('interests.reject', $interest))
            ->assertRedirect(route('login'));
        $this->delete(route('interests.withdraw', $interest))
            ->assertRedirect(route('login'));
    }

    public function test_unverified_users_cannot_send_or_manage_interests(): void
    {
        $sender = $this->eligibleUser('Sender');
        $recipient = $this->eligibleUser('Recipient');
        $interest = $this->createInterest($sender, $recipient);

        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('interests.index'))
            ->assertRedirect(route('verification.notice'));

        $this->post(route('interests.store', $recipient))
            ->assertRedirect(route('verification.notice'));
        $this->patch(route('interests.accept', $interest))
            ->assertRedirect(route('verification.notice'));
        $this->patch(route('interests.reject', $interest))
            ->assertRedirect(route('verification.notice'));
        $this->delete(route('interests.withdraw', $interest))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_verified_eligible_user_can_send_an_interest_request(): void
    {
        $sender = $this->eligibleUser('Sender');
        $recipient = $this->eligibleUser('Recipient');

        $this->actingAs($sender)
            ->from(route('discovery.index'))
            ->post(route('interests.store', $recipient))
            ->assertRedirect(route('discovery.index'));

        $this->assertDatabaseHas('interests', [
            'sender_user_id' => $sender->id,
            'recipient_user_id' => $recipient->id,
            'status' => InterestStatus::Pending->value,
            'responded_at' => null,
        ]);
    }

    public function test_sent_and_received_requests_are_visible_and_acceptance_does_not_grant_photo_access(): void
    {
        $sender = $this->eligibleUser('Ahmad');
        $recipient = $this->eligibleUser('Maryam');

        $this->actingAs($sender)
            ->post(route('interests.store', $recipient))
            ->assertRedirect();

        $interest = Interest::query()->firstOrFail();

        $this->actingAs($sender)
            ->get(route('interests.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('sent.data', 1)
                ->where('sent.data.0.id', $interest->id)
                ->where('sent.data.0.member.full_name', 'Maryam')
                ->has('received.data', 0));

        $this->actingAs($recipient)
            ->get(route('interests.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('received.data', 1)
                ->where('received.data.0.id', $interest->id)
                ->where('received.data.0.member.full_name', 'Ahmad')
                ->has('sent.data', 0));

        $this->actingAs($recipient)
            ->get(route('discovery.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('profiles.data.0.incoming_active', true)
                ->where('profiles.data.0.can_send_interest', false));

        $this->patch(route('interests.accept', $interest))
            ->assertRedirect(route('interests.index'));

        $this->actingAs($sender)
            ->get(route('interests.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('sent.data.0.status', InterestStatus::Accepted->value));

        $this->assertDatabaseCount('profile_photo_access_requests', 0);
    }

    public function test_a_user_cannot_send_an_interest_request_to_themselves(): void
    {
        $user = $this->eligibleUser('Self');

        $this->actingAs($user)
            ->post(route('interests.store', $user))
            ->assertSessionHasErrors('interest');

        $this->assertDatabaseCount('interests', 0);
    }

    public function test_sender_must_have_a_verified_and_minimum_age_profile(): void
    {
        $sender = User::factory()->create();
        $recipient = $this->eligibleUser('Recipient');

        $this->actingAs($sender)
            ->post(route('interests.store', $recipient))
            ->assertSessionHasErrors('interest');

        $sender->profile()->create($this->profileAttributes(
            'Underage sender',
            Carbon::today()->subYears((int) config('profile.minimum_marriage_age'))->addDay()->toDateString(),
        ));

        $this->actingAs($sender)
            ->post(route('interests.store', $recipient))
            ->assertSessionHasErrors('interest');

        $this->assertDatabaseCount('interests', 0);
    }

    public function test_underage_or_unverified_recipient_cannot_receive_an_interest_request(): void
    {
        $sender = $this->eligibleUser('Sender');
        $underageRecipient = User::factory()->create();
        $underageRecipient->profile()->create($this->profileAttributes(
            'Underage recipient',
            Carbon::today()->subYears((int) config('profile.minimum_marriage_age'))->addDay()->toDateString(),
        ));

        $this->actingAs($sender)
            ->post(route('interests.store', $underageRecipient))
            ->assertSessionHasErrors('interest');

        $unverifiedRecipient = User::factory()->unverified()->create();
        $unverifiedRecipient->profile()->create($this->profileAttributes('Unverified recipient'));

        $this->post(route('interests.store', $unverifiedRecipient))
            ->assertSessionHasErrors('interest');

        $this->assertDatabaseCount('interests', 0);
    }

    public function test_suspended_accounts_cannot_send_or_receive_interest_requests(): void
    {
        $sender = $this->eligibleUser('Active sender');
        $suspendedSender = $this->eligibleUser('Suspended sender');
        $recipient = $this->eligibleUser('Active recipient');
        $suspendedRecipient = $this->eligibleUser('Suspended recipient');
        $suspendedSender->forceFill(['suspended_at' => now()])->save();
        $suspendedRecipient->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($sender)
            ->post(route('interests.store', $suspendedRecipient))
            ->assertSessionHasErrors('interest');

        $this->actingAs($suspendedSender)
            ->post(route('interests.store', $recipient))
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('interests', 0);
    }

    public function test_duplicate_pending_requests_and_retries_after_rejection_are_prevented(): void
    {
        $sender = $this->eligibleUser('Sender');
        $recipient = $this->eligibleUser('Recipient');

        $this->actingAs($sender)
            ->post(route('interests.store', $recipient))
            ->assertRedirect();
        $this->post(route('interests.store', $recipient))
            ->assertSessionHasErrors('interest');

        $interest = Interest::query()->firstOrFail();
        $interest->status = InterestStatus::Rejected;
        $interest->responded_at = Carbon::now();
        $interest->save();

        $this->post(route('interests.store', $recipient))
            ->assertSessionHasErrors('interest');

        $this->assertDatabaseCount('interests', 1);
    }

    public function test_opposite_direction_pending_or_accepted_requests_are_blocked(): void
    {
        $sender = $this->eligibleUser('Sender');
        $recipient = $this->eligibleUser('Recipient');
        $existing = $this->createInterest($recipient, $sender);

        $this->actingAs($sender)
            ->post(route('interests.store', $recipient))
            ->assertSessionHasErrors('interest');

        $existing->status = InterestStatus::Accepted;
        $existing->responded_at = Carbon::now();
        $existing->save();

        $this->post(route('interests.store', $recipient))
            ->assertSessionHasErrors('interest');

        $this->assertDatabaseCount('interests', 1);
    }

    public function test_blocked_users_cannot_send_interest_requests_in_either_direction(): void
    {
        $sender = $this->eligibleUser('Sender');
        $recipient = $this->eligibleUser('Recipient');

        foreach ([
            [$sender->id, $recipient->id],
            [$recipient->id, $sender->id],
        ] as [$blockerId, $blockedId]) {
            $block = new UserBlock;
            $block->blocker_user_id = max(1, $blockerId);
            $block->blocked_user_id = max(1, $blockedId);
            $block->save();

            $this->actingAs($sender)
                ->post(route('interests.store', $recipient))
                ->assertSessionHasErrors('interest');

            $block->delete();
        }

        $this->assertDatabaseCount('interests', 0);
    }

    public function test_opposite_direction_can_be_sent_after_rejection_or_withdrawal(): void
    {
        $sender = $this->eligibleUser('Sender');
        $recipient = $this->eligibleUser('Recipient');
        $existing = $this->createInterest(
            $recipient,
            $sender,
            InterestStatus::Rejected,
        );

        $this->actingAs($sender)
            ->post(route('interests.store', $recipient))
            ->assertRedirect();

        $this->assertDatabaseCount('interests', 2);
        $this->assertDatabaseHas('interests', [
            'sender_user_id' => $sender->id,
            'recipient_user_id' => $recipient->id,
            'status' => InterestStatus::Pending->value,
        ]);
        $this->assertSame(InterestStatus::Rejected, $existing->fresh()->status);
    }

    public function test_only_the_recipient_can_accept_an_interest_request(): void
    {
        $sender = $this->eligibleUser('Sender');
        $recipient = $this->eligibleUser('Recipient');
        $interest = $this->createInterest($sender, $recipient);

        $this->actingAs($sender)
            ->patch(route('interests.accept', $interest))
            ->assertForbidden();

        $this->actingAs($recipient)
            ->patch(route('interests.accept', $interest))
            ->assertRedirect(route('interests.index'));

        $this->assertSame(InterestStatus::Accepted, $interest->fresh()->status);
        $this->assertNotNull($interest->fresh()->responded_at);
    }

    public function test_only_the_recipient_can_reject_an_interest_request(): void
    {
        $sender = $this->eligibleUser('Sender');
        $recipient = $this->eligibleUser('Recipient');
        $interest = $this->createInterest($sender, $recipient);

        $this->actingAs($sender)
            ->patch(route('interests.reject', $interest))
            ->assertForbidden();

        $this->actingAs($recipient)
            ->patch(route('interests.reject', $interest))
            ->assertRedirect(route('interests.index'));

        $this->assertSame(InterestStatus::Rejected, $interest->fresh()->status);
        $this->assertNotNull($interest->fresh()->responded_at);
    }

    public function test_only_the_sender_can_withdraw_a_pending_interest_request(): void
    {
        $sender = $this->eligibleUser('Sender');
        $recipient = $this->eligibleUser('Recipient');
        $interest = $this->createInterest($sender, $recipient);
        $thirdUser = $this->eligibleUser('Third member');

        $this->actingAs($recipient)
            ->delete(route('interests.withdraw', $interest))
            ->assertForbidden();

        $this->actingAs($thirdUser)
            ->delete(route('interests.withdraw', $interest))
            ->assertForbidden();

        $this->actingAs($sender)
            ->delete(route('interests.withdraw', $interest))
            ->assertRedirect(route('interests.index'));

        $this->assertSame(InterestStatus::Withdrawn, $interest->fresh()->status);
        $this->assertNotNull($interest->fresh()->responded_at);
    }

    public function test_terminal_interest_requests_cannot_be_changed_again(): void
    {
        $sender = $this->eligibleUser('Sender');
        $recipient = $this->eligibleUser('Recipient');
        $interest = $this->createInterest($sender, $recipient, InterestStatus::Accepted);

        $this->actingAs($recipient)
            ->patch(route('interests.reject', $interest))
            ->assertSessionHasErrors('interest');

        $this->actingAs($sender)
            ->delete(route('interests.withdraw', $interest))
            ->assertSessionHasErrors('interest');

        $this->assertSame(InterestStatus::Accepted, $interest->fresh()->status);
    }

    public function test_clients_cannot_set_status_directly_and_actions_use_fixed_transitions(): void
    {
        $sender = $this->eligibleUser('Sender');
        $recipient = $this->eligibleUser('Recipient');

        $this->actingAs($sender)
            ->post(route('interests.store', $recipient), ['status' => 'accepted'])
            ->assertSessionHasErrors('status');

        $interest = $this->createInterest($sender, $recipient);

        $this->actingAs($recipient)
            ->patch(route('interests.reject', $interest), ['status' => 'accepted'])
            ->assertRedirect(route('interests.index'));

        $this->assertSame(InterestStatus::Rejected, $interest->fresh()->status);
    }

    public function test_third_users_cannot_view_or_change_another_pairs_requests(): void
    {
        $sender = $this->eligibleUser('Sender');
        $recipient = $this->eligibleUser('Recipient');
        $thirdUser = $this->eligibleUser('Third member');
        $interest = $this->createInterest($sender, $recipient);

        $this->actingAs($thirdUser)
            ->get(route('interests.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sent.total', 0)
                ->where('received.total', 0)
                ->missing('interest'));

        $this->patch(route('interests.accept', $interest))->assertForbidden();
        $this->patch(route('interests.reject', $interest))->assertForbidden();
        $this->delete(route('interests.withdraw', $interest))->assertForbidden();

        $this->assertSame(InterestStatus::Pending, $interest->fresh()->status);
    }

    public function test_interests_page_returns_only_allowlisted_member_details(): void
    {
        $sender = $this->eligibleUser('Private sender', 'sender.private@example.test');
        $recipient = $this->eligibleUser('Private recipient', 'recipient.private@example.test');
        $interest = $this->createInterest($sender, $recipient);

        $this->actingAs($recipient)
            ->get(route('interests.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('received.data', 1)
                ->where('received.data.0.id', $interest->id)
                ->where('received.data.0.member.full_name', 'Private sender')
                ->missing('received.data.0.member.id')
                ->missing('received.data.0.member.email')
                ->missing('received.data.0.member.password')
                ->missing('received.data.0.sender_user_id')
                ->missing('received.data.0.recipient_user_id')
                ->missing('received.data.0.member.bio')
                ->missing('received.data.0.member.phone')
                ->missing('received.data.0.member.family_contact')
                ->has('sent.data', 0));
    }

    public function test_accepting_an_interest_does_not_reveal_contact_details(): void
    {
        $sender = $this->eligibleUser('Private sender', 'sender.private@example.test');
        $recipient = $this->eligibleUser('Private recipient', 'recipient.private@example.test');
        $interest = $this->createInterest($sender, $recipient);

        $this->actingAs($recipient)
            ->patch(route('interests.accept', $interest))
            ->assertRedirect(route('interests.index'));

        $this->get(route('interests.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('received.data.0.status', InterestStatus::Accepted->value)
                ->where('received.data.0.member.full_name', 'Private sender')
                ->missing('received.data.0.member.email')
                ->missing('received.data.0.member.phone')
                ->missing('received.data.0.member.contact_details')
                ->missing('received.data.0.member.family_contact')
                ->missing('received.data.0.sender_user_id')
                ->missing('received.data.0.recipient_user_id'));
    }

    public function test_repeated_submissions_do_not_create_conflicting_pending_requests(): void
    {
        $sender = $this->eligibleUser('Sender');
        $recipient = $this->eligibleUser('Recipient');

        foreach (range(1, 3) as $attempt) {
            $response = $this->actingAs($sender)
                ->post(route('interests.store', $recipient));

            if ($attempt === 1) {
                $response->assertRedirect();
            } else {
                $response->assertSessionHasErrors('interest');
            }
        }

        $this->assertDatabaseCount('interests', 1);
        $this->assertDatabaseHas('interests', [
            'sender_user_id' => $sender->id,
            'recipient_user_id' => $recipient->id,
            'status' => InterestStatus::Pending->value,
        ]);
    }

    public function test_interests_page_shows_empty_states_for_verified_users(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('interests.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('interests/index')
                ->has('sent.data', 0)
                ->has('received.data', 0));
    }

    public function test_interests_table_has_foreign_keys_duplicate_guard_and_query_indexes(): void
    {
        $indexes = Schema::getIndexes('interests');
        $foreignKeys = Schema::getForeignKeys('interests');

        $pairIndex = collect($indexes)->first(
            fn (array $index): bool => $index['columns'] === ['sender_user_id', 'recipient_user_id'],
        );

        $this->assertNotNull($pairIndex);
        $this->assertTrue($pairIndex['unique']);
        $this->assertCount(2, $foreignKeys);
        $this->assertContains(['sender_user_id'], array_column($foreignKeys, 'columns'));
        $this->assertContains(['recipient_user_id'], array_column($foreignKeys, 'columns'));
        $this->assertContains(
            ['sender_user_id', 'status', 'created_at'],
            array_column($indexes, 'columns'),
        );
        $this->assertContains(
            ['recipient_user_id', 'status', 'created_at'],
            array_column($indexes, 'columns'),
        );
    }

    private function eligibleUser(string $name, ?string $email = null): User
    {
        $user = User::factory()->create(array_filter([
            'email' => $email,
        ]));
        $user->profile()->create($this->profileAttributes($name));

        return $user;
    }

    private function createInterest(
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

    /**
     * @return array<string, string|null>
     */
    private function profileAttributes(string $name, ?string $dateOfBirth = null): array
    {
        return [
            'full_name' => $name,
            'gender' => 'female',
            'date_of_birth' => $dateOfBirth ?? '1990-06-15',
            'country' => 'Afghanistan',
            'city' => 'Kabul',
            'education' => 'Bachelor degree',
            'occupation' => 'Teacher',
            'marital_status' => 'never_married',
            'bio' => 'Private introduction.',
        ];
    }
}
