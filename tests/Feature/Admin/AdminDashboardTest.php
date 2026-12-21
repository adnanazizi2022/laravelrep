<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_access_dashboard_and_user_management_pages(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->get(route('admin.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/index')
                ->where('auth.user.role', UserRole::Admin->value)
                ->missing('auth.user.password')
                ->missing('auth.user.remember_token')
                ->missing('auth.user.two_factor_secret'),
            );

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/users/index'));
    }

    public function test_regular_user_role_is_shared_to_inertia_without_expanding_user_data(): void
    {
        $user = User::factory()->create(['role' => UserRole::User]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.role', UserRole::User->value)
                ->missing('auth.user.password')
                ->missing('auth.user.remember_token')
                ->missing('auth.user.two_factor_secret'),
            );
    }

    public function test_guest_user_moderator_and_unverified_admin_are_denied_admin_pages(): void
    {
        $this->get(route('admin.index'))->assertRedirect(route('login'));
        $this->get(route('admin.users.index'))->assertRedirect(route('login'));

        $user = User::factory()->create();
        $moderator = User::factory()->create(['role' => UserRole::Moderator]);
        $unverifiedAdmin = User::factory()->unverified()->create(['role' => UserRole::Admin]);

        foreach ([$user, $moderator] as $unauthorized) {
            $this->actingAs($unauthorized)->get(route('admin.index'))->assertForbidden();
            $this->get(route('admin.users.index'))->assertForbidden();
            $this->get(route('admin.users.show', $user))->assertForbidden();
        }

        $this->actingAs($unverifiedAdmin)
            ->get(route('admin.index'))
            ->assertRedirect(route('verification.notice'));
        $this->get(route('admin.users.index'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_dashboard_statistics_use_real_records_and_treat_expired_suspensions_as_active(): void
    {
        User::factory()->create(['role' => UserRole::Admin]);
        User::factory()->unverified()->create([
            'role' => UserRole::Moderator,
            'suspended_at' => now()->subDay(),
            'suspension_reason' => 'Indefinite suspension.',
        ]);
        User::factory()->create([
            'suspended_at' => now()->subDays(3),
            'suspension_expires_at' => now()->subSecond(),
            'suspension_reason' => 'Expired suspension.',
        ]);
        User::factory()->create([
            'suspended_at' => now()->subMinute(),
            'suspension_expires_at' => now()->addDay(),
            'suspension_reason' => 'Current suspension.',
        ]);

        $this->actingAs(User::query()->where('role', UserRole::Admin->value)->firstOrFail())
            ->get(route('admin.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.total_users', 4)
                ->where('stats.verified_users', 3)
                ->where('stats.unverified_users', 1)
                ->where('stats.active_users', 2)
                ->where('stats.suspended_users', 2)
                ->where('stats.admins', 1)
                ->where('stats.moderators', 1),
            );
    }

    public function test_user_search_and_role_verification_and_status_filters_are_applied_server_side(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $match = User::factory()->create([
            'name' => 'Searchable Account',
            'email' => 'searchable@example.test',
            'role' => UserRole::Moderator,
            'suspended_at' => now(),
            'suspension_reason' => 'Active suspension.',
        ]);
        User::factory()->create([
            'name' => 'Searchable Account Unverified',
            'email_verified_at' => null,
            'role' => UserRole::Moderator,
            'suspended_at' => now(),
            'suspension_reason' => 'Active suspension.',
        ]);
        User::factory()->create([
            'name' => 'Searchable Other Role',
            'role' => UserRole::User,
            'suspended_at' => now(),
            'suspension_reason' => 'Active suspension.',
        ]);
        User::factory()->create([
            'name' => 'Searchable Active Moderator',
            'role' => UserRole::Moderator,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index', [
                'search' => 'searchable',
                'role' => UserRole::Moderator->value,
                'verification' => 'verified',
                'status' => 'suspended',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.search', 'searchable')
                ->where('filters.role', UserRole::Moderator->value)
                ->where('filters.verification', 'verified')
                ->where('filters.status', 'suspended')
                ->has('users.data', 1)
                ->where('users.data.0.id', $match->getKey()),
            );

        $this->get(route('admin.users.index', ['search' => 'searchable@example.test']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.id', $match->getKey()),
            );

        $this->get(route('admin.users.index', [
            'search' => 'searchable',
            'role' => UserRole::Moderator->value,
            'verification' => 'unverified',
            'status' => 'suspended',
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.email_verified', false),
            );
    }

    public function test_pagination_preserves_validated_filters(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        User::factory()->count(16)->create([
            'role' => UserRole::Moderator,
            'name' => 'Paginated Account',
        ]);

        $filters = [
            'search' => 'Paginated Account',
            'role' => UserRole::Moderator->value,
            'verification' => 'verified',
            'status' => 'active',
        ];

        $firstPage = $this->actingAs($admin)
            ->get(route('admin.users.index', $filters));
        $firstPage
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('users.data', 15)
                ->where('users.total', 16),
            );

        $nextPageUrl = data_get($firstPage->viewData('page'), 'props.users.next_page_url');
        $this->assertIsString($nextPageUrl);
        $this->assertStringContainsString('search=Paginated%20Account', $nextPageUrl);
        $this->assertStringContainsString('role=moderator', $nextPageUrl);
        $this->assertStringContainsString('verification=verified', $nextPageUrl);
        $this->assertStringContainsString('status=active', $nextPageUrl);

        $pageTwo = $this->get($nextPageUrl);
        $pageTwo->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('users.data', 1)
                ->where('users.current_page', 2)
                ->where('users.total', 16)
                ->where('filters.search', 'Paginated Account'),
            );
    }

    public function test_user_detail_contains_only_the_approved_allowlist(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $user = User::factory()->create([
            'password' => 'confidential-password',
            'remember_token' => 'private-remember-token',
            'two_factor_secret' => encrypt('private-two-factor-secret'),
            'two_factor_recovery_codes' => encrypt('private-recovery-codes'),
            'suspended_at' => now()->subMinute(),
            'suspension_expires_at' => now()->subSecond(),
            'suspension_reason' => 'Private suspension reason.',
        ]);
        $user->profile()->create([
            'full_name' => 'Private Profile Name',
            'gender' => 'female',
            'date_of_birth' => now()->subYears(30)->toDateString(),
            'country' => 'Afghanistan',
            'city' => 'Kabul',
            'marital_status' => 'never_married',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.users.show', $user))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/users/show'));

        $detail = data_get($response->viewData('page'), 'props.user');
        $this->assertFalse(data_get($response->viewData('page'), 'props.isSelf'));
        $this->assertSame([
            'id',
            'name',
            'email',
            'role',
            'gender',
            'city',
            'country',
            'email_verified',
            'account_status',
            'registered_at',
            'suspended_at',
            'suspension_expires_at',
            'suspension_reason',
        ], array_keys($detail));
        $this->assertSame('active', $detail['account_status']);
        $this->assertSame('Private suspension reason.', $detail['suspension_reason']);
        $this->assertStringNotContainsString('confidential-password', $response->getContent());
        $this->assertStringNotContainsString('private-remember-token', $response->getContent());
        $this->assertStringNotContainsString('private-two-factor-secret', $response->getContent());
        $this->assertStringNotContainsString('private-recovery-codes', $response->getContent());
        $this->assertStringNotContainsString('Private Profile Name', $response->getContent());

        $selfResponse = $this->get(route('admin.users.show', $admin));
        $this->assertTrue(data_get($selfResponse->viewData('page'), 'props.isSelf'));
    }

    public function test_admin_user_actions_continue_to_use_existing_suspension_endpoints(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.users.suspend', $target), [
                'reason' => 'Admin UI suspension flow.',
                'expires_at' => now()->addDay()->toISOString(),
            ])
            ->assertOk()
            ->assertJsonPath('data.account_status', 'suspended');

        $this->postJson(route('admin.users.reactivate', $target), [
            'reason' => 'Admin UI reactivation flow.',
        ])
            ->assertOk()
            ->assertJsonPath('data.account_status', 'active');

        $this->assertDatabaseCount('admin_action_audits', 2);
    }

    public function test_user_list_rejects_invalid_filter_and_pagination_values(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->getJson(route('admin.users.index', ['role' => 'superadmin']))
            ->assertUnprocessable();
        $this->getJson(route('admin.users.index', ['status' => 'deleted']))
            ->assertUnprocessable();
        $this->getJson(route('admin.users.index', ['page' => '0']))
            ->assertUnprocessable();
    }
}
