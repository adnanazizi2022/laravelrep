<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\AdminActionAudit;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ProfilePhoto;
use App\Models\User;
use App\Services\Admin\SuspendUser;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserSuspensionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_suspend_an_ordinary_user_indefinitely_and_audit_the_action(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create();

        $response = $this->actingAs($admin)->postJson(
            route('admin.users.suspend', $target),
            ['reason' => 'Repeated policy violations.'],
        );

        $response->assertOk()
            ->assertJsonPath('data.id', $target->getKey())
            ->assertJsonPath('data.role', UserRole::User->value)
            ->assertJsonPath('data.account_status', 'suspended')
            ->assertJsonPath('data.suspension_expires_at', null)
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.two_factor_secret')
            ->assertJsonPath('audit.action', 'user.suspended');

        $target->refresh();
        $this->assertTrue($target->isSuspended());
        $this->assertSame($admin->getKey(), $target->suspended_by);
        $this->assertSame('Repeated policy violations.', $target->suspension_reason);

        $audit = AdminActionAudit::query()->sole();
        $this->assertSame($admin->getKey(), $audit->actor_admin_id);
        $this->assertSame($target->getKey(), $audit->target_user_id);
        $this->assertSame('user.suspended', $audit->action);
        $this->assertSame('Repeated policy violations.', $audit->reason);
        $this->assertNull($audit->old_values['suspended_at']);
        $this->assertNotNull($audit->new_values['suspended_at']);
        $this->assertSame($admin->getKey(), $audit->new_values['suspended_by']);
    }

    public function test_admin_can_suspend_another_admin_when_another_active_admin_remains(): void
    {
        $actor = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($actor)
            ->postJson(route('admin.users.suspend', $target), [
                'reason' => 'Administrative review.',
            ])
            ->assertOk()
            ->assertJsonPath('data.role', UserRole::Admin->value);

        $this->assertSame(UserRole::Admin, $target->fresh()->role);
        $this->assertTrue($target->fresh()->isSuspended());
        $this->assertFalse($actor->fresh()->isSuspended());
    }

    public function test_guest_user_and_moderator_cannot_suspend_or_reactivate(): void
    {
        $target = User::factory()->create([
            'suspended_at' => now(),
            'suspension_reason' => 'Existing suspension.',
        ]);
        $suspendedTarget = route('admin.users.suspend', $target);
        $reactivateTarget = route('admin.users.reactivate', $target);

        $this->postJson($suspendedTarget, ['reason' => 'Reason.'])->assertUnauthorized();
        $this->postJson($reactivateTarget, ['reason' => 'Reason.'])->assertUnauthorized();

        foreach ([
            User::factory()->create(),
            User::factory()->create(['role' => UserRole::Moderator]),
        ] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->postJson($suspendedTarget, ['reason' => 'Reason.'])
                ->assertForbidden();
            $this->postJson($reactivateTarget, ['reason' => 'Reason.'])
                ->assertForbidden();
        }

        $this->assertDatabaseCount('admin_action_audits', 0);
    }

    public function test_admin_cannot_suspend_or_reactivate_themselves(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->postJson(route('admin.users.suspend', $admin), ['reason' => 'Self suspend.'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user');

        $admin->forceFill([
            'suspended_at' => now(),
            'suspension_reason' => 'Test state.',
            'suspended_by' => User::factory()->create(['role' => UserRole::Admin])->getKey(),
        ])->save();

        $this->actingAs($admin)
            ->postJson(route('admin.users.reactivate', $admin), ['reason' => 'Self reactivate.'])
            ->assertForbidden();

        $this->assertDatabaseCount('admin_action_audits', 0);
    }

    public function test_last_active_admin_cannot_be_suspended(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $otherAdmin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->postJson(route('admin.users.suspend', $otherAdmin), ['reason' => 'First admin action.'])
            ->assertOk();
        $this->actingAs($admin)
            ->postJson(route('admin.users.reactivate', $otherAdmin), ['reason' => 'Restore admin.'])
            ->assertOk();

        $this->assertSame(UserRole::Admin, $otherAdmin->fresh()->role);
        $this->assertFalse($admin->fresh()->isSuspended());

        $otherAdmin->forceFill([
            'suspended_at' => now(),
            'suspension_reason' => 'Test an already inactive administrator.',
            'suspended_by' => $admin->getKey(),
        ])->save();
        $beforeAttemptAudits = AdminActionAudit::query()->count();

        $this->actingAs($otherAdmin)
            ->postJson(route('admin.users.suspend', $admin), ['reason' => 'Cannot remove last active admin.'])
            ->assertForbidden();

        $this->assertFalse($admin->fresh()->isSuspended());
        $this->assertSame($beforeAttemptAudits, AdminActionAudit::query()->count());
    }

    public function test_missing_or_blank_reasons_and_invalid_expiries_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create();
        $url = route('admin.users.suspend', $target);

        $this->actingAs($admin)->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($url, ['reason' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');
        $this->postJson($url, ['reason' => 'Past expiry.', 'expires_at' => now()->subMinute()->toISOString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('expires_at');
        $this->postJson($url, ['reason' => 'Malformed expiry.', 'expires_at' => 'not-a-date'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('expires_at');

        $this->assertFalse($target->fresh()->isSuspended());
        $this->assertDatabaseCount('admin_action_audits', 0);
    }

    public function test_temporary_suspension_stores_a_future_expiry(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create();
        $expiry = now()->addDay()->toISOString();

        $this->actingAs($admin)
            ->postJson(route('admin.users.suspend', $target), [
                'reason' => 'Temporary review suspension.',
                'expires_at' => $expiry,
            ])
            ->assertOk()
            ->assertJsonPath('data.account_status', 'suspended');

        $this->assertTrue($target->fresh()->isSuspended());
        $this->assertNotNull($target->fresh()->suspension_expires_at);
    }

    public function test_expired_suspension_is_active_in_user_management_status_filters(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $expired = User::factory()->create([
            'suspended_at' => now()->subDays(2),
            'suspension_expires_at' => now()->subDay(),
            'suspension_reason' => 'Expired suspension.',
            'suspended_by' => $admin->getKey(),
        ]);
        $suspended = User::factory()->create([
            'suspended_at' => now()->subDay(),
            'suspension_expires_at' => now()->addDay(),
            'suspension_reason' => 'Current suspension.',
            'suspended_by' => $admin->getKey(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['status' => 'active']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/index')
                ->has('users.data', 2)
                ->where('users.data.0.account_status', 'active')
                ->where('users.data.0.id', $expired->getKey()));

        $this->get(route('admin.users.index', ['status' => 'suspended']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/index')
                ->has('users.data', 1)
                ->where('users.data.0.id', $suspended->getKey())
                ->where('users.data.0.account_status', 'suspended'));
    }

    public function test_reactivation_clears_current_fields_and_preserves_audit_history(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create();
        $this->actingAs($admin)
            ->postJson(route('admin.users.suspend', $target), [
                'reason' => 'Initial suspension.',
            ])
            ->assertOk();

        $this->postJson(route('admin.users.reactivate', $target), [
            'reason' => 'Review completed.',
        ])->assertOk()
            ->assertJsonPath('data.account_status', 'active')
            ->assertJsonPath('data.suspended_at', null)
            ->assertJsonPath('data.suspension_reason', null)
            ->assertJsonPath('audit.action', 'user.reactivated');

        $target->refresh();
        $this->assertFalse($target->isSuspended());
        $this->assertNull($target->suspended_at);
        $this->assertNull($target->suspension_expires_at);
        $this->assertNull($target->suspension_reason);
        $this->assertNull($target->suspended_by);

        $this->assertDatabaseCount('admin_action_audits', 2);
        $reactivation = AdminActionAudit::query()->where('action', 'user.reactivated')->sole();
        $this->assertSame($admin->getKey(), $reactivation->actor_admin_id);
        $this->assertSame($target->getKey(), $reactivation->target_user_id);
        $this->assertSame('Review completed.', $reactivation->reason);
        $this->assertSame('Initial suspension.', $reactivation->old_values['suspension_reason']);
        $this->assertNull($reactivation->new_values['suspension_reason']);
    }

    public function test_reactivation_rejects_an_account_that_has_no_suspension(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.users.reactivate', $target), ['reason' => 'No suspension.'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user');

        $this->assertDatabaseCount('admin_action_audits', 0);
    }

    public function test_request_cannot_spoof_actor_role_or_suspension_fields(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $attacker = User::factory()->create(['role' => UserRole::User]);
        $target = User::factory()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.users.suspend', $target), [
                'reason' => 'Requested action.',
                'actor_admin_id' => $attacker->getKey(),
                'role' => UserRole::Admin->value,
                'suspended_by' => $attacker->getKey(),
                'suspension_reason' => 'Spoofed reason.',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'actor_admin_id',
                'role',
                'suspended_by',
                'suspension_reason',
            ]);

        $this->assertFalse($target->fresh()->isSuspended());
        $this->assertDatabaseCount('admin_action_audits', 0);
    }

    public function test_audit_failure_rolls_back_the_suspension(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create();

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER reject_admin_action_audit
            BEFORE INSERT ON admin_action_audits
            BEGIN
                SELECT RAISE(ABORT, 'audit insert rejected');
            END
            SQL);

        try {
            app(SuspendUser::class)->execute($admin, $target, 'Must roll back.', null);
            $this->fail('An audit insert failure should abort the service operation.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('audit insert rejected', $exception->getMessage());
        }

        $this->assertFalse($target->fresh()->isSuspended());
        $this->assertNull($target->fresh()->suspended_by);
        $this->assertDatabaseCount('admin_action_audits', 0);
    }

    public function test_suspend_and_reactivate_preserve_profile_photo_message_and_role_records(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create(['role' => UserRole::Moderator]);
        $target->profile()->create([
            'full_name' => 'Suspension test profile',
            'gender' => 'female',
            'date_of_birth' => '1990-01-01',
            'country' => 'Afghanistan',
            'city' => 'Kabul',
            'marital_status' => 'never_married',
        ]);

        $photo = new ProfilePhoto;
        $photo->user_id = $target->getKey();
        $photo->path = $target->getKey().'/test.webp';
        $photo->mime_type = 'image/webp';
        $photo->is_primary = true;
        $photo->save();

        $lowId = min($admin->getKey(), $target->getKey());
        $highId = max($admin->getKey(), $target->getKey());
        $conversation = new Conversation;
        $conversation->participant_low_user_id = $lowId;
        $conversation->participant_high_user_id = $highId;
        $conversation->save();

        $message = new Message;
        $message->conversation_id = $conversation->getKey();
        $message->sender_user_id = $target->getKey();
        $message->body = 'Existing historical message.';
        $message->save();

        $this->actingAs($admin)->postJson(route('admin.users.suspend', $target), [
            'reason' => 'Temporary suspension.',
        ])->assertOk();
        $this->postJson(route('admin.users.reactivate', $target), [
            'reason' => 'Suspension lifted.',
        ])->assertOk();

        $this->assertSame(UserRole::Moderator, $target->fresh()->role);
        $this->assertDatabaseHas('profiles', ['user_id' => $target->getKey()]);
        $this->assertDatabaseHas('profile_photos', ['id' => $photo->getKey()]);
        $this->assertDatabaseHas('messages', ['id' => $message->getKey()]);
        $this->assertDatabaseCount('admin_action_audits', 2);
    }

    public function test_service_rechecks_admin_authorization(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();

        try {
            app(SuspendUser::class)->execute(
                $user,
                $target,
                'Must be rejected.',
                null,
            );
            $this->fail('A non-admin must not call the service directly.');
        } catch (AuthorizationException) {
            $this->assertFalse($target->fresh()->isSuspended());
            $this->assertDatabaseCount('admin_action_audits', 0);
        }
    }
}
