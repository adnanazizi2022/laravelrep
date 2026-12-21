<?php

namespace Tests\Feature\Profile;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class ProfileManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_create_and_view_their_private_profile(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('member-profile.store'), $this->validProfile())
            ->assertRedirect(route('member-profile.show'));

        $profile = $user->profile()->firstOrFail();

        $this->assertSame($user->id, $profile->user_id);
        $this->assertInstanceOf(Profile::class, $user->fresh()->profile);

        $this->actingAs($user)
            ->get(route('member-profile.show'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('profile/show')
                ->where('profile.full_name', 'Amina Example')
                ->where('profile.completion', 100));
    }

    public function test_authenticated_user_can_update_their_own_profile(): void
    {
        $user = User::factory()->create();
        $user->profile()->create($this->validProfile());

        $this->actingAs($user)
            ->patch(route('member-profile.update'), [
                ...$this->validProfile(),
                'full_name' => 'Updated Name',
                'user_id' => 999,
            ])
            ->assertRedirect(route('member-profile.show'));

        $this->assertSame('Updated Name', $user->profile()->firstOrFail()->full_name);
        $this->assertSame($user->id, $user->profile()->firstOrFail()->user_id);
    }

    public function test_guest_cannot_create_or_edit_a_profile(): void
    {
        $this->get(route('member-profile.create'))
            ->assertRedirect(route('login'));

        $this->post(route('member-profile.store'), $this->validProfile())
            ->assertRedirect(route('login'));

        $this->patch(route('member-profile.update'), $this->validProfile())
            ->assertRedirect(route('login'));
    }

    public function test_a_user_cannot_access_another_users_profile_by_changing_the_id(): void
    {
        $owner = User::factory()->create();
        $profile = $owner->profile()->create($this->validProfile());
        $otherUser = User::factory()->create();

        $this->assertFalse(Gate::forUser($otherUser)->allows('view', $profile));
        $this->assertFalse(Gate::forUser($otherUser)->allows('update', $profile));

        $this->actingAs($otherUser)
            ->get('/my-profile/'.$profile->id.'/edit')
            ->assertNotFound();

        $this->actingAs($otherUser)
            ->patch('/my-profile/'.$profile->id, [
                ...$this->validProfile(),
                'full_name' => 'Unauthorized Change',
            ])
            ->assertNotFound();

        $this->assertSame('Amina Example', $profile->fresh()->full_name);
    }

    public function test_invalid_profile_fields_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('member-profile.store'), [
                ...$this->validProfile(),
                'gender' => 'unknown',
                'marital_status' => 'unknown',
                'country' => str_repeat('x', 101),
            ])
            ->assertSessionHasErrors(['gender', 'marital_status', 'country']);

        $this->assertDatabaseCount('profiles', 0);
    }

    public function test_minimum_age_is_read_from_product_configuration_and_enforced_at_the_boundary(): void
    {
        $this->travelTo(Carbon::parse('2026-10-28'));
        config(['profile.minimum_marriage_age' => 21]);
        $localizedErrors = [
            'en' => 'You must meet the configured minimum marriage age.',
            'fa' => 'سن شما باید به حداقل سن قانونی تنظیم‌شده برای ازدواج رسیده باشد.',
            'ps' => 'ستاسو عمر باید د واده لپاره ټاکل شوی لږ تر لږه قانوني عمر پوره کړي.',
        ];

        foreach ($localizedErrors as $locale => $message) {
            $user = User::factory()->create(['locale' => $locale]);

            $this->actingAs($user)
                ->from(route('member-profile.create'))
                ->post(route('member-profile.store'), [
                    ...$this->validProfile(),
                    'date_of_birth' => '2005-10-29',
                ])
                ->assertSessionHasErrors(['date_of_birth' => $message]);
        }

        $this->actingAs(User::factory()->create())
            ->post(route('member-profile.store'), [
                ...$this->validProfile(),
                'date_of_birth' => '2005-10-28',
            ])
            ->assertRedirect(route('member-profile.show'));

        $this->travelBack();
    }

    public function test_profile_completion_is_calculated_from_saved_fields(): void
    {
        $user = User::factory()->create();
        $profile = $user->profile()->create([
            ...$this->validProfile(),
            'education' => null,
            'occupation' => null,
            'bio' => null,
        ]);

        $this->assertSame(67, $profile->completionPercentage());
    }

    public function test_profile_tests_are_connected_to_sqlite_in_memory(): void
    {
        $connection = DB::connection();

        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());
    }

    public function test_dashboard_shows_only_calculated_completion_without_profile_details(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page
                ->where('profileExists', false)
                ->where('profileCompletion', 0));

        $user->profile()->create($this->validProfile());

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page
                ->where('profileExists', true)
                ->where('profileCompletion', 100)
                ->missing('profile'));
    }

    public function test_shared_inertia_auth_user_contains_only_required_account_fields(): void
    {
        $user = User::factory()->create([
            'name' => 'Private account',
            'email' => 'private.account@example.test',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.name', 'Private account')
                ->where('auth.user.email', 'private.account@example.test')
                ->where('auth.user.email_verified_at', $user->email_verified_at->toISOString())
                ->missing('auth.user.id')
                ->missing('auth.user.password')
                ->missing('auth.user.remember_token')
                ->missing('auth.user.two_factor_secret')
                ->missing('auth.user.two_factor_recovery_codes')
                ->missing('auth.user.created_at')
                ->missing('auth.user.updated_at'));
    }

    /**
     * @return array<string, string|null>
     */
    private function validProfile(): array
    {
        return [
            'full_name' => 'Amina Example',
            'gender' => 'female',
            'date_of_birth' => '1998-06-15',
            'country' => 'Afghanistan',
            'city' => 'Kabul',
            'education' => 'Bachelor degree',
            'occupation' => 'Teacher',
            'marital_status' => 'never_married',
            'bio' => 'A short introduction.',
        ];
    }
}
