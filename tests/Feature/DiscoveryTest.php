<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_discovery(): void
    {
        $this->get(route('discovery.index'))
            ->assertRedirect(route('login'));
    }

    public function test_unverified_users_are_redirected_from_discovery(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('discovery.index'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_verified_users_can_access_discovery(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('discovery.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('discovery/index')
                ->where('minimumMarriageAge', config('profile.minimum_marriage_age'))
                ->where('profiles.total', 0));
    }

    public function test_own_profile_and_users_without_profiles_are_not_listed(): void
    {
        $user = User::factory()->create();
        $user->profile()->create($this->profileAttributes('My profile'));
        $otherUser = User::factory()->create();
        $otherUser->profile()->create($this->profileAttributes('Other member'));
        User::factory()->create();

        $this->actingAs($user)
            ->get(route('discovery.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('profiles.data', 1)
                ->where('profiles.data.0.full_name', 'Other member')
                ->where('profiles.data.0.user_id', $otherUser->id)
                ->where('profiles.data.0.can_send_interest', true));
    }

    public function test_discovery_excludes_suspended_profiles_but_lists_active_and_expired_profiles(): void
    {
        $viewer = User::factory()->create();
        $active = User::factory()->create();
        $active->profile()->create($this->profileAttributes('Active member'));

        $expired = User::factory()->create([
            'suspended_at' => now()->subDay(),
            'suspension_expires_at' => now()->subMinute(),
        ]);
        $expired->profile()->create($this->profileAttributes('Expired suspension'));

        $suspended = User::factory()->create([
            'suspended_at' => now(),
            'suspension_expires_at' => null,
        ]);
        $suspended->profile()->create($this->profileAttributes('Suspended member'));

        $this->actingAs($viewer)
            ->get(route('discovery.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('profiles.data', 2)
                ->where('profiles.data.0.user_id', $expired->getKey())
                ->where('profiles.data.1.user_id', $active->getKey()));
    }

    public function test_reactivated_user_regains_discovery_eligibility(): void
    {
        $viewer = User::factory()->create();
        $target = User::factory()->create([
            'suspended_at' => now(),
            'suspension_expires_at' => null,
        ]);
        $target->profile()->create($this->profileAttributes('Reactivated member'));
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($viewer)
            ->get(route('discovery.index'))
            ->assertInertia(fn (Assert $page) => $page->has('profiles.data', 0));

        $this->actingAs($admin)
            ->postJson(route('admin.users.reactivate', $target), [
                'reason' => 'Review completed.',
            ])
            ->assertOk()
            ->assertJsonPath('data.account_status', 'active');

        $this->actingAs($viewer)
            ->get(route('discovery.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('profiles.data', 1)
                ->where('profiles.data.0.user_id', $target->getKey()));
    }

    public function test_discovery_shows_other_verified_adult_profiles_without_exposing_private_photos(): void
    {
        $viewer = User::factory()->create();
        $viewer->profile()->create($this->profileAttributes('Viewer profile'));

        $match = User::factory()->create();
        $match->profile()->create([
            ...$this->profileAttributes('Eligible match'),
            'gender' => 'male',
        ]);
        $match->profilePhotos()->forceCreate([
            'path' => 'discovery-private-test.webp',
            'mime_type' => 'image/webp',
            'is_primary' => true,
        ]);

        $unverified = User::factory()->unverified()->create();
        $unverified->profile()->create($this->profileAttributes('Unverified profile'));

        $underage = User::factory()->create();
        $underage->profile()->create([
            ...$this->profileAttributes('Underage profile'),
            'date_of_birth' => now()
                ->subYears((int) config('profile.minimum_marriage_age'))
                ->addDay()
                ->toDateString(),
        ]);

        $this->actingAs($viewer)
            ->get(route('discovery.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('profiles.data', 1)
                ->where('profiles.data.0.user_id', $match->id)
                ->where('profiles.data.0.full_name', 'Eligible match')
                ->where('profiles.data.0.primary_photo_url', null)
                ->missing('profiles.data.0.email')
                ->missing('profiles.data.0.password'));
    }

    public function test_search_filters_match_profile_fields_and_exclude_underage_profiles(): void
    {
        $this->travelTo(Carbon::parse('2026-10-29'));

        $viewer = User::factory()->create();
        $match = User::factory()->create();
        $match->profile()->create([
            ...$this->profileAttributes('Matching member'),
            'date_of_birth' => '1996-10-29',
            'country' => 'Afghanistan',
            'city' => 'Kabul',
            'education' => 'Bachelor degree',
            'marital_status' => 'never_married',
        ]);
        $wrongCountry = User::factory()->create();
        $wrongCountry->profile()->create([
            ...$this->profileAttributes('Different country'),
            'date_of_birth' => '1996-10-29',
            'country' => 'Pakistan',
            'city' => 'Kabul',
            'education' => 'Bachelor degree',
            'marital_status' => 'never_married',
        ]);
        $underage = User::factory()->create();
        $underage->profile()->create([
            ...$this->profileAttributes('Underage member'),
            'date_of_birth' => '2010-10-29',
        ]);

        $this->actingAs($viewer)
            ->get(route('discovery.index', [
                'min_age' => 25,
                'max_age' => 35,
                'country' => 'Afghanistan',
                'city' => 'Kabul',
                'education' => 'Bachelor degree',
                'marital_status' => 'never_married',
            ]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('profiles.data', 1)
                ->where('profiles.data.0.full_name', 'Matching member')
                ->where('profiles.data.0.age', 30)
                ->where('filters.country', 'Afghanistan')
                ->where('filters.min_age', '25'));

        $this->travelBack();
    }

    public function test_age_validation_rejects_reversed_invalid_and_excessive_values(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('discovery.index', ['min_age' => 30, 'max_age' => 20]))
            ->assertSessionHasErrors('max_age');

        $minimumAge = (int) config('profile.minimum_marriage_age');

        $this->get(route('discovery.index', ['min_age' => $minimumAge - 1]))
            ->assertSessionHasErrors('min_age');

        $this->get(route('discovery.index', ['max_age' => 121]))
            ->assertSessionHasErrors('max_age');

        $this->get(route('discovery.index', ['min_age' => '18years']))
            ->assertSessionHasErrors('min_age');
    }

    public function test_invalid_text_and_marital_status_filters_are_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('discovery.index', [
                'country' => str_repeat('x', 101),
                'marital_status' => 'unknown',
            ]))
            ->assertSessionHasErrors(['country', 'marital_status']);
    }

    public function test_pagination_preserves_filters(): void
    {
        $this->travelTo(Carbon::parse('2026-10-29'));
        $viewer = User::factory()->create();

        foreach (range(1, 13) as $number) {
            User::factory()->create()->profile()->create([
                ...$this->profileAttributes("Member {$number}"),
                'date_of_birth' => '1996-10-29',
                'country' => 'Afghanistan',
            ]);
        }

        $this->actingAs($viewer)
            ->get(route('discovery.index', [
                'country' => 'Afghanistan',
                'page' => 2,
            ]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('profiles.current_page', 2)
                ->has('profiles.data', 1)
                ->where(
                    'profiles.links.0.url',
                    fn (string $url): bool => str_contains($url, 'country=Afghanistan'),
                ));

        $this->travelBack();
    }

    public function test_discovery_response_contains_only_allowlisted_card_fields(): void
    {
        $viewer = User::factory()->create();
        $member = User::factory()->create([
            'email' => 'private.member@example.test',
        ]);
        $member->profile()->create([
            ...$this->profileAttributes('Private details'),
            'bio' => 'Private biography',
            'occupation' => 'Private occupation',
        ]);

        $this->actingAs($viewer)
            ->get(route('discovery.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('profiles.data', 1)
                ->where('profiles.data.0.full_name', 'Private details')
                ->where('profiles.data.0.user_id', $member->id)
                ->missing('profiles.data.0.id')
                ->missing('profiles.data.0.email')
                ->missing('profiles.data.0.password')
                ->missing('profiles.data.0.remember_token')
                ->missing('profiles.data.0.date_of_birth')
                ->missing('profiles.data.0.bio')
                ->missing('profiles.data.0.occupation')
                ->missing('profiles.data.0.phone')
                ->missing('profiles.data.0.family_contact'));
    }

    /**
     * @return array<string, string|null>
     */
    private function profileAttributes(string $name): array
    {
        return [
            'full_name' => $name,
            'gender' => 'female',
            'date_of_birth' => '1998-06-15',
            'country' => 'Afghanistan',
            'city' => 'Kabul',
            'education' => 'Bachelor degree',
            'occupation' => 'Teacher',
            'marital_status' => 'never_married',
            'bio' => 'A private introduction.',
        ];
    }
}
