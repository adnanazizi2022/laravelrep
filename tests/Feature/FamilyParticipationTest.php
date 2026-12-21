<?php

namespace Tests\Feature;

use App\Enums\FamilyInvitationStatus;
use App\Models\FamilyInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FamilyParticipationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_use_family_routes(): void
    {
        $owner = $this->eligibleUser('Owner');
        $invitee = $this->eligibleUser('Invitee');
        $invitation = $this->invitation($owner, $invitee->email);

        $this->get(route('family.index'))->assertRedirect(route('login'));
        $this->post(route('family.invitations.store'), $this->invitationData())
            ->assertRedirect(route('login'));
        $this->patch(route('family.invitations.accept', $invitation))
            ->assertRedirect(route('login'));
        $this->patch(route('family.invitations.reject', $invitation))
            ->assertRedirect(route('login'));
        $this->delete(route('family.invitations.revoke', $invitation))
            ->assertRedirect(route('login'));
        $this->delete(route('family.relationships.leave', $invitation))
            ->assertRedirect(route('login'));
        $this->get(route('family.relationships.profile', $invitation))
            ->assertRedirect(route('login'));
    }

    public function test_unverified_users_cannot_create_or_respond_to_invitations(): void
    {
        $invitee = User::factory()->unverified()->create();
        $invitee->profile()->create($this->profileAttributes('Unverified'));
        $owner = $this->eligibleUser('Owner');
        $invitation = $this->invitation($owner, $invitee->email);

        $this->actingAs($invitee)
            ->get(route('family.index'))
            ->assertRedirect(route('verification.notice'));
        $this->post(route('family.invitations.store'), $this->invitationData())
            ->assertRedirect(route('verification.notice'));
        $this->patch(route('family.invitations.accept', $invitation))
            ->assertRedirect(route('verification.notice'));
        $this->patch(route('family.invitations.reject', $invitation))
            ->assertRedirect(route('verification.notice'));
        $this->delete(route('family.invitations.revoke', $invitation))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_eligible_owner_can_create_invitation_without_email_delivery(): void
    {
        $owner = $this->eligibleUser('Owner');

        $this->actingAs($owner)
            ->post(route('family.invitations.store'), $this->invitationData())
            ->assertRedirect(route('family.index'));

        $this->assertDatabaseHas('family_invitations', [
            'owner_user_id' => $owner->id,
            'invited_user_id' => null,
            'invited_email' => 'family.member@example.test',
            'relationship_type' => 'parent',
            'status' => FamilyInvitationStatus::Pending->value,
        ]);
        $this->assertDatabaseCount('family_invitations', 1);
    }

    public function test_users_cannot_invite_themselves_or_create_invitations_without_an_eligible_profile(): void
    {
        $owner = $this->eligibleUser('Owner');
        $this->actingAs($owner)
            ->post(route('family.invitations.store'), $this->invitationData([
                'email' => $owner->email,
            ]))
            ->assertSessionHasErrors('email');

        $ineligible = User::factory()->create();
        $this->actingAs($ineligible)
            ->post(route('family.invitations.store'), $this->invitationData())
            ->assertSessionHasErrors('family');

        $underage = User::factory()->create();
        $underage->profile()->create($this->profileAttributes(
            'Underage owner',
            Carbon::today()->subYears((int) config('profile.minimum_marriage_age'))->addDay()->toDateString(),
        ));
        $this->actingAs($underage)
            ->post(route('family.invitations.store'), $this->invitationData())
            ->assertSessionHasErrors('family');

        $this->assertDatabaseCount('family_invitations', 0);
    }

    public function test_owner_cannot_accept_an_invitation_after_changing_email_to_the_invited_address(): void
    {
        $owner = $this->eligibleUser('Owner');
        $invitation = $this->invitation($owner, 'family.member@example.test');
        $owner->forceFill(['email' => 'family.member@example.test'])->save();

        $this->actingAs($owner->fresh())
            ->patch(route('family.invitations.accept', $invitation))
            ->assertForbidden();

        $this->assertSame(
            FamilyInvitationStatus::Pending,
            $invitation->fresh()->status,
        );
        $this->assertNull($invitation->fresh()->invited_user_id);
    }

    public function test_duplicate_pending_invitation_is_prevented(): void
    {
        $owner = $this->eligibleUser('Owner');
        $invitee = $this->eligibleUser('Invitee', 'family.member@example.test');
        $this->actingAs($owner)
            ->post(route('family.invitations.store'), $this->invitationData())
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->post(route('family.invitations.store'), $this->invitationData())
            ->assertSessionHasErrors('email');

        $invitation = FamilyInvitation::query()->firstOrFail();
        $this->actingAs($invitee)
            ->patch(route('family.invitations.reject', $invitation))
            ->assertRedirect();
        $this->actingAs($owner)
            ->post(route('family.invitations.store'), $this->invitationData())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('family_invitations', 2);
    }

    public function test_active_accepted_relationship_blocks_duplicate_invitation(): void
    {
        $owner = $this->eligibleUser('Owner');
        $invitee = $this->eligibleUser('Invitee', 'family.member@example.test');
        $this->actingAs($owner)
            ->post(route('family.invitations.store'), $this->invitationData())
            ->assertRedirect();

        $invitation = FamilyInvitation::query()->firstOrFail();
        $this->accept($invitation, $invitee);
        $this->actingAs($owner)
            ->post(route('family.invitations.store'), $this->invitationData())
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('family_invitations', 1);
    }

    public function test_pending_invitation_grants_no_profile_access_and_only_matching_verified_user_can_respond(): void
    {
        $owner = $this->eligibleUser('Private owner');
        $invitee = $this->eligibleUser('Invitee', 'family.member@example.test');
        $thirdParty = $this->eligibleUser('Third party');
        $invitation = $this->invitation($owner, $invitee->email);

        $this->actingAs($thirdParty)
            ->patch(route('family.invitations.accept', $invitation))
            ->assertForbidden();
        $this->get(route('family.relationships.profile', $invitation))
            ->assertForbidden();

        $this->actingAs($invitee)
            ->get(route('family.relationships.profile', $invitation))
            ->assertForbidden();

        $this->actingAs($invitee)
            ->get(route('family.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('received.data', 1)
                ->where('received.data.0.status', 'pending')
                ->missing('received.data.0.invited_email')
                ->missing('received.data.0.owner_user_id'));

        $this->actingAs($invitee)
            ->patch(route('family.invitations.accept', $invitation))
            ->assertRedirect(route('family.index'));

        $this->assertDatabaseHas('family_invitations', [
            'id' => $invitation->id,
            'invited_user_id' => $invitee->id,
            'invited_email' => null,
            'status' => FamilyInvitationStatus::Accepted->value,
        ]);
    }

    public function test_only_the_intended_invitee_can_accept_or_reject(): void
    {
        $owner = $this->eligibleUser('Owner');
        $invitee = $this->eligibleUser('Invitee', 'family.member@example.test');
        $thirdParty = $this->eligibleUser('Third party');
        $invitation = $this->invitation($owner, $invitee->email);

        $this->actingAs($owner)
            ->patch(route('family.invitations.accept', $invitation))
            ->assertForbidden();
        $this->actingAs($thirdParty)
            ->patch(route('family.invitations.reject', $invitation))
            ->assertForbidden();

        $this->actingAs($invitee)
            ->patch(route('family.invitations.reject', $invitation))
            ->assertRedirect(route('family.index'));

        $this->assertSame(
            FamilyInvitationStatus::Rejected,
            $invitation->fresh()->status,
        );
        $this->assertNotNull($invitation->fresh()->responded_at);

        $this->actingAs($invitee)
            ->get(route('family.relationships.profile', $invitation))
            ->assertForbidden();
    }

    public function test_invitee_must_be_verified_and_eligible_to_accept(): void
    {
        $owner = $this->eligibleUser('Owner');
        $underage = User::factory()->create([
            'email' => 'family.member@example.test',
        ]);
        $underage->profile()->create($this->profileAttributes(
            'Underage',
            Carbon::today()->subYears((int) config('profile.minimum_marriage_age'))->addDay()->toDateString(),
        ));
        $invitation = $this->invitation($owner, $underage->email);

        $this->actingAs($underage)
            ->patch(route('family.invitations.accept', $invitation))
            ->assertSessionHasErrors('family');

        $this->assertSame(
            FamilyInvitationStatus::Pending,
            $invitation->fresh()->status,
        );
    }

    public function test_only_owner_can_revoke_and_invitee_can_leave_relationship(): void
    {
        $owner = $this->eligibleUser('Owner');
        $invitee = $this->eligibleUser('Invitee', 'family.member@example.test');
        $thirdParty = $this->eligibleUser('Third party');
        $invitation = $this->invitation($owner, $invitee->email);
        $this->accept($invitation, $invitee);

        $this->actingAs($thirdParty)
            ->delete(route('family.invitations.revoke', $invitation))
            ->assertForbidden();
        $this->actingAs($invitee)
            ->delete(route('family.invitations.revoke', $invitation))
            ->assertForbidden();

        $secondInvitee = $this->eligibleUser(
            'Second invitee',
            'second@example.test',
        );
        $secondInvitation = $this->invitation($owner, $secondInvitee->email);
        $this->accept($secondInvitation, $secondInvitee);
        $this->actingAs($secondInvitee)
            ->delete(route('family.relationships.leave', $secondInvitation))
            ->assertRedirect(route('family.index'));
        $this->assertSame(
            FamilyInvitationStatus::Revoked,
            $secondInvitation->fresh()->status,
        );
        $this->get(route('family.relationships.profile', $secondInvitation))
            ->assertForbidden();

        $this->actingAs($owner)
            ->delete(route('family.invitations.revoke', $invitation))
            ->assertRedirect(route('family.index'));
        $this->assertSame(
            FamilyInvitationStatus::Revoked,
            $invitation->fresh()->status,
        );

        $this->actingAs($invitee)
            ->get(route('family.relationships.profile', $invitation))
            ->assertForbidden();
    }

    public function test_permission_is_checked_on_the_server_and_limited_profile_is_allowlisted(): void
    {
        $owner = $this->eligibleUser('Private owner');
        $invitee = $this->eligibleUser('Invitee', 'family.member@example.test');
        $invitation = $this->invitation(
            $owner,
            $invitee->email,
            permissions: [],
        );
        $this->accept($invitation, $invitee);

        $this->actingAs($invitee)
            ->get(route('family.relationships.profile', $invitation))
            ->assertForbidden();

        $invitation->permissions = ['view_limited_profile'];
        $invitation->save();
        $this->get(route('family.relationships.profile', $invitation))
            ->assertInertia(fn (Assert $page) => $page
                ->component('family/limited-profile')
                ->where('profile.full_name', 'Private owner')
                ->where('profile.gender', 'female')
                ->has('profile.age')
                ->where('profile.country', 'Afghanistan')
                ->where('profile.city', 'Kabul')
                ->missing('profile.bio')
                ->missing('profile.occupation')
                ->missing('profile.marital_status')
                ->missing('profile.date_of_birth')
                ->missing('profile.email')
                ->missing('profile.phone')
                ->missing('profile.password')
                ->missing('profile.family_contact'));
    }

    public function test_third_parties_cannot_view_or_change_another_pair_relationship(): void
    {
        $owner = $this->eligibleUser('Owner');
        $invitee = $this->eligibleUser('Invitee', 'family.member@example.test');
        $thirdParty = $this->eligibleUser('Third party');
        $invitation = $this->invitation($owner, $invitee->email);
        $this->accept($invitation, $invitee);

        $this->actingAs($thirdParty)
            ->get(route('family.relationships.profile', $invitation))
            ->assertForbidden();
        $this->patch(route('family.invitations.accept', $invitation))
            ->assertForbidden();
        $this->patch(route('family.invitations.reject', $invitation))
            ->assertForbidden();
        $this->delete(route('family.invitations.revoke', $invitation))
            ->assertForbidden();
        $this->delete(route('family.relationships.leave', $invitation))
            ->assertForbidden();
    }

    public function test_invalid_transitions_and_client_supplied_state_are_rejected(): void
    {
        $owner = $this->eligibleUser('Owner');
        $invitee = $this->eligibleUser('Invitee', 'family.member@example.test');
        $invitation = $this->invitation($owner, $invitee->email);

        $this->actingAs($owner)
            ->post(route('family.invitations.store'), $this->invitationData([
                'status' => 'accepted',
                'owner_user_id' => $invitee->id,
                'invited_user_id' => $invitee->id,
            ]))
            ->assertSessionHasErrors(['status', 'owner_user_id', 'invited_user_id']);
        $this->post(route('family.invitations.store'), $this->invitationData([
            'permissions' => ['view_private_profile'],
        ]))
            ->assertSessionHasErrors('permissions.0');

        $this->actingAs($invitee)
            ->patch(route('family.invitations.accept', $invitation))
            ->assertRedirect();
        $this->patch(route('family.invitations.reject', $invitation))
            ->assertSessionHasErrors('family');
        $this->assertSame(
            FamilyInvitationStatus::Accepted,
            $invitation->fresh()->status,
        );
    }

    public function test_family_list_does_not_expose_invitation_email_or_private_profile_fields(): void
    {
        $owner = $this->eligibleUser('Private owner', 'private.owner@example.test');
        $invitee = $this->eligibleUser('Invitee', 'family.member@example.test');
        $invitation = $this->invitation($owner, $invitee->email);

        $this->actingAs($owner)
            ->get(route('family.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('family/index')
                ->has('sent.data', 1)
                ->missing('sent.data.0.invited_email')
                ->missing('sent.data.0.owner_user_id')
                ->missing('sent.data.0.invited_user_id')
                ->missing('sent.data.0.email')
                ->missing('sent.data.0.password')
                ->missing('sent.data.0.bio')
                ->has('received.data', 0));
    }

    public function test_family_lists_are_paginated_and_table_constraints_are_present(): void
    {
        $owner = $this->eligibleUser('Owner');
        foreach (range(1, 13) as $number) {
            $this->invitation($owner, "family{$number}@example.test");
        }

        $this->actingAs($owner)
            ->get(route('family.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('sent.data', 12)
                ->where('sent.last_page', 2)
                ->where('sent.total', 13));

        $indexes = Schema::getIndexes('family_invitations');
        $columns = Schema::getColumns('family_invitations');
        $foreignKeys = Schema::getForeignKeys('family_invitations');
        $statusColumn = collect($columns)->firstWhere('name', 'status');
        $respondedAtColumn = collect($columns)->firstWhere('name', 'responded_at');

        $this->assertSame('pending', trim($statusColumn['default'], "'"));
        $this->assertTrue($respondedAtColumn['nullable']);
        $this->assertCount(2, $foreignKeys);
        $this->assertContains(['owner_user_id'], array_column($foreignKeys, 'columns'));
        $this->assertContains(['invited_user_id'], array_column($foreignKeys, 'columns'));
        $this->assertContains(
            ['owner_user_id', 'status', 'created_at'],
            array_column($indexes, 'columns'),
        );
        $this->assertContains(
            ['invited_user_id', 'status', 'created_at'],
            array_column($indexes, 'columns'),
        );
        $this->assertContains(
            ['owner_user_id', 'active_invited_user_id'],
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

    /**
     * @param  array<int, string>  $permissions
     */
    private function invitation(
        User $owner,
        string $email,
        array $permissions = ['view_limited_profile'],
    ): FamilyInvitation {
        $invitation = new FamilyInvitation;
        $invitation->owner_user_id = $owner->id;
        $invitation->invited_email = mb_strtolower($email);
        $invitation->relationship_type = 'parent';
        $invitation->status = FamilyInvitationStatus::Pending;
        $invitation->permissions = $permissions;
        $invitation->save();

        return $invitation;
    }

    private function accept(FamilyInvitation $invitation, User $invitee): void
    {
        $this->actingAs($invitee)
            ->patch(route('family.invitations.accept', $invitation))
            ->assertRedirect();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function invitationData(array $overrides = []): array
    {
        return array_replace([
            'email' => 'family.member@example.test',
            'relationship_type' => 'parent',
            'permissions' => ['view_limited_profile'],
        ], $overrides);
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
