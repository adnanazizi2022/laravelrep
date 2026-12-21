<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AdminActionAudit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class AdminActionAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_user_suspension_fields_are_nullable_and_role_default_is_preserved(): void
    {
        $user = User::factory()->create();

        $this->assertSame(UserRole::User, $user->role);
        $this->assertNull($user->suspended_at);
        $this->assertNull($user->suspension_expires_at);
        $this->assertNull($user->suspension_reason);
        $this->assertNull($user->suspended_by);
        $this->assertFalse($user->isSuspended());
    }

    public function test_indefinite_suspension_is_effective(): void
    {
        $user = User::factory()->create([
            'suspended_at' => now(),
            'suspension_expires_at' => null,
        ]);

        $this->assertTrue($user->isSuspended());
    }

    public function test_future_expiration_is_effective(): void
    {
        $this->travelTo(Carbon::parse('2026-11-04 08:00:00'));

        $user = User::factory()->create([
            'suspended_at' => now()->subDay(),
            'suspension_expires_at' => now()->addSecond(),
        ]);

        $this->assertTrue($user->isSuspended());
    }

    public function test_expired_suspension_is_not_effective_and_history_is_retained(): void
    {
        $this->travelTo(Carbon::parse('2026-11-04 08:00:00'));

        $user = User::factory()->create([
            'suspended_at' => now()->subDay(),
            'suspension_expires_at' => now()->subSecond(),
            'suspension_reason' => 'Expired test suspension',
        ]);

        $this->assertFalse($user->isSuspended());
        $this->assertNotNull($user->suspended_at);
        $this->assertNotNull($user->suspension_expires_at);
        $this->assertSame('Expired test suspension', $user->suspension_reason);
    }

    public function test_equal_expiration_time_is_not_effective(): void
    {
        $this->travelTo(Carbon::parse('2026-11-04 08:00:00'));

        $user = User::factory()->create([
            'suspended_at' => now()->subDay(),
            'suspension_expires_at' => now(),
        ]);

        $this->assertFalse($user->isSuspended());
    }

    public function test_suspension_and_audit_user_relationships_resolve_their_references(): void
    {
        $actor = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create([
            'suspended_at' => now(),
            'suspended_by' => $actor->getKey(),
        ]);
        $audit = $this->createAudit($actor, $target);

        $this->assertTrue($target->suspendedBy->is($actor));
        $this->assertTrue($actor->suspensionsIssued->sole()->is($target));
        $this->assertTrue($audit->actorAdmin->is($actor));
        $this->assertTrue($audit->target->is($target));
        $this->assertTrue($actor->adminActionsPerformed->sole()->is($audit));
        $this->assertTrue($target->adminActionAuditsReceived->sole()->is($audit));
    }

    public function test_admin_action_audit_json_fields_are_cast_to_arrays(): void
    {
        $actor = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create();
        $audit = $this->createAudit($actor, $target, [
            'old_values' => ['suspended_at' => null],
            'new_values' => ['suspended_at' => '2026-11-04T08:00:00Z'],
        ])->fresh();

        $this->assertSame(['suspended_at' => null], $audit->old_values);
        $this->assertSame(
            ['suspended_at' => '2026-11-04T08:00:00Z'],
            $audit->new_values,
        );
        $this->assertInstanceOf(CarbonImmutable::class, $audit->created_at);
    }

    public function test_admin_action_audit_rejects_non_suspension_snapshot_fields(): void
    {
        $actor = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create();

        foreach ([
            ['password' => '[redacted]'],
            ['suspended_at' => ['message' => '[redacted]']],
        ] as $snapshot) {
            try {
                $this->createAudit($actor, $target, ['new_values' => $snapshot]);
                $this->fail('Sensitive or nested audit snapshots should be rejected.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame(
                    'Admin action audit snapshots may contain scalar suspension fields only.',
                    $exception->getMessage(),
                );
            }
        }

        $this->assertDatabaseCount('admin_action_audits', 0);
    }

    public function test_admin_action_audit_cannot_be_updated_through_eloquent(): void
    {
        $actor = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create();
        $audit = $this->createAudit($actor, $target);
        $audit->action = 'changed';

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Admin action audit entries are immutable.');
        $audit->save();
    }

    public function test_admin_action_audit_cannot_be_deleted_through_eloquent(): void
    {
        $actor = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create();
        $audit = $this->createAudit($actor, $target);

        try {
            $audit->delete();
            $this->fail('Deleting an admin action audit should throw.');
        } catch (LogicException $exception) {
            $this->assertSame(
                'Admin action audit entries are immutable.',
                $exception->getMessage(),
            );
        }

        $this->assertDatabaseHas('admin_action_audits', ['id' => $audit->getKey()]);
    }

    public function test_admin_audit_foreign_keys_prevent_deleting_actor_or_target(): void
    {
        $actor = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create();
        $this->createAudit($actor, $target);

        try {
            DB::table('users')->where('id', $actor->getKey())->delete();
            $this->fail('Deleting an audit actor should be restricted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('users', ['id' => $actor->getKey()]);
        }

        try {
            DB::table('users')->where('id', $target->getKey())->delete();
            $this->fail('Deleting an audit target should be restricted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('users', ['id' => $target->getKey()]);
        }
    }

    public function test_user_and_moderator_role_behavior_is_unchanged(): void
    {
        $user = User::factory()->create();
        $moderator = User::factory()->create(['role' => UserRole::Moderator]);

        $this->assertSame(UserRole::User, $user->fresh()->role);
        $this->assertSame(UserRole::Moderator, $moderator->fresh()->role);
        $this->assertFalse(Gate::forUser($user)->allows('moderator'));
        $this->assertTrue(Gate::forUser($moderator)->allows('moderator'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createAudit(User $actor, User $target, array $overrides = []): AdminActionAudit
    {
        $audit = new AdminActionAudit;
        $audit->actor_admin_id = $actor->getKey();
        $audit->target_user_id = $target->getKey();
        $audit->action = 'user.suspended';
        $audit->reason = 'Test suspension audit';
        $audit->old_values = null;
        $audit->new_values = ['suspended_at' => now()->toISOString()];

        foreach ($overrides as $attribute => $value) {
            $audit->{$attribute} = $value;
        }

        $audit->save();

        return $audit;
    }
}
