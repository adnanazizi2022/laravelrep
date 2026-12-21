<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\AdminActionAudit;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_edit_basic_and_existing_profile_details_with_audit_and_email_reverification(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create([
            'email' => 'before@example.test',
            'email_verified_at' => now(),
        ]);
        $profile = $target->profile()->create([
            'full_name' => 'Target Person',
            'gender' => 'female',
            'date_of_birth' => '1990-01-01',
            'country' => 'Old country',
            'city' => 'Old city',
            'marital_status' => 'never_married',
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $target), [
                'name' => 'Updated Person',
                'email' => 'after@example.test',
                'gender' => 'other',
                'country' => 'New country',
                'city' => 'New city',
                'reason' => 'Correcting account details.',
            ])
            ->assertRedirect(route('admin.users.edit', $target));

        $target->refresh();
        $profile->refresh();

        $this->assertSame('Updated Person', $target->name);
        $this->assertSame('after@example.test', $target->email);
        $this->assertNull($target->email_verified_at);
        $this->assertSame('other', $profile->gender);
        $this->assertSame('New country', $profile->country);
        $this->assertSame('New city', $profile->city);
        Notification::assertSentTo($target, VerifyEmail::class);

        $audit = AdminActionAudit::query()->sole();
        $this->assertSame('user.updated', $audit->action);
        $this->assertSame($admin->getKey(), $audit->actor_admin_id);
        $this->assertSame($target->getKey(), $audit->target_user_id);
        $this->assertSame('before@example.test', $audit->old_values['email']);
        $this->assertSame('after@example.test', $audit->new_values['email']);
        $this->assertSame('female', $audit->old_values['gender']);
        $this->assertSame('other', $audit->new_values['gender']);
        $this->assertArrayNotHasKey('password', $audit->old_values);
        $this->assertArrayNotHasKey('password', $audit->new_values);
    }

    public function test_email_must_be_unique_and_edit_does_not_change_role_or_password(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create();
        $other = User::factory()->create(['email' => 'taken@example.test']);
        $originalPassword = $target->getAuthPassword();

        $this->actingAs($admin)
            ->from(route('admin.users.edit', $target))
            ->patch(route('admin.users.update', $target), [
                'name' => 'Changed name',
                'email' => $other->email,
                'reason' => 'Attempt duplicate email.',
            ])
            ->assertSessionHasErrors('email');

        $this->assertSame($target->email, $target->fresh()->email);
        $this->assertSame($originalPassword, $target->fresh()->getAuthPassword());
        $this->assertSame(UserRole::User, $target->fresh()->role);
        $this->assertDatabaseCount('admin_action_audits', 0);

        $this->patchJson(route('admin.users.update', $target), [
            'name' => 'Changed name',
            'email' => $target->email,
            'reason' => 'Attempt spoof.',
            'role' => UserRole::Admin->value,
            'password' => 'not-accepted',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['role', 'password']);

        $this->assertSame(UserRole::User, $target->fresh()->role);
        $this->assertSame($originalPassword, $target->fresh()->getAuthPassword());
    }

    public function test_admin_edit_page_uses_an_explicit_allowlist_without_authentication_secrets(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('admin.users.edit', $target))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/edit')
                ->where('user.id', $target->getKey())
                ->missing('user.password')
                ->missing('user.remember_token')
                ->missing('user.two_factor_secret')
                ->missing('user.two_factor_recovery_codes'),
            );
    }

    public function test_role_change_is_audited_and_self_demotion_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create(['role' => UserRole::User]);

        $this->actingAs($admin)
            ->patchJson(route('admin.users.role.update', $target), [
                'role' => UserRole::Moderator->value,
                'reason' => 'Assigned moderation duties.',
            ])
            ->assertOk()
            ->assertJsonPath('data.role', UserRole::Moderator->value)
            ->assertJsonMissingPath('data.password');

        $audit = AdminActionAudit::query()->sole();
        $this->assertSame('user.role_changed', $audit->action);
        $this->assertSame($admin->getKey(), $audit->actor_admin_id);
        $this->assertSame($target->getKey(), $audit->target_user_id);
        $this->assertSame(UserRole::User->value, $audit->old_values['role']);
        $this->assertSame(UserRole::Moderator->value, $audit->new_values['role']);

        $this->patchJson(route('admin.users.role.update', $admin), [
            'role' => UserRole::User->value,
            'reason' => 'Attempt self demotion.',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->assertSame(UserRole::Admin, $admin->fresh()->role);
        $this->assertDatabaseCount('admin_action_audits', 1);
    }

    public function test_last_active_admin_cannot_be_demoted_but_another_admin_can(): void
    {
        $onlyAdmin = User::factory()->create(['role' => UserRole::Admin]);
        $member = User::factory()->create();

        $this->actingAs($onlyAdmin)
            ->patchJson(route('admin.users.role.update', $onlyAdmin), [
                'role' => UserRole::Moderator->value,
                'reason' => 'Attempt self demotion.',
            ])
            ->assertUnprocessable();

        $secondAdmin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($secondAdmin)
            ->patchJson(route('admin.users.role.update', $onlyAdmin), [
                'role' => UserRole::Moderator->value,
                'reason' => 'Reducing duplicate administration.',
            ])
            ->assertOk();

        $this->assertSame(UserRole::Moderator, $onlyAdmin->fresh()->role);
        $this->assertSame(UserRole::Admin, $secondAdmin->fresh()->role);
        $this->assertSame(1, AdminActionAudit::query()->where('action', 'user.role_changed')->count());
        $this->assertSame(UserRole::User, $member->fresh()->role);
    }

    public function test_non_admins_cannot_edit_or_change_roles(): void
    {
        $target = User::factory()->create();
        $data = ['name' => 'Changed', 'email' => $target->email, 'reason' => 'Attempt.'];

        foreach ([
            User::factory()->create(),
            User::factory()->create(['role' => UserRole::Moderator]),
        ] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->patch(route('admin.users.update', $target), $data)
                ->assertForbidden();
            $this->patchJson(route('admin.users.role.update', $target), [
                'role' => UserRole::Moderator->value,
                'reason' => 'Attempt.',
            ])->assertForbidden();
        }

        $this->assertSame(UserRole::User, $target->fresh()->role);
        $this->assertDatabaseCount('admin_action_audits', 0);
    }
}
