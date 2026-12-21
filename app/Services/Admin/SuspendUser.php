<?php

namespace App\Services\Admin;

use App\Enums\UserRole;
use App\Models\AdminActionAudit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SuspendUser
{
    /**
     * @return array{user: User, audit: AdminActionAudit}
     */
    public function execute(
        User $actor,
        User $target,
        string $reason,
        ?CarbonImmutable $expiresAt,
    ): array {
        return DB::transaction(function () use ($actor, $target, $reason, $expiresAt): array {
            $admins = User::query()
                ->where('role', UserRole::Admin->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $lockedActor = $admins->firstWhere('id', $actor->getKey());

            if (! $lockedActor instanceof User) {
                $lockedActor = User::query()
                    ->whereKey($actor->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            Gate::forUser($lockedActor)->authorize('admin');

            if ($lockedActor->isSuspended()) {
                abort(403);
            }

            $lockedTarget = $admins->firstWhere('id', $target->getKey());
            if (! $lockedTarget instanceof User) {
                $lockedTarget = User::query()
                    ->whereKey($target->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            if ($lockedActor->is($lockedTarget)) {
                throw ValidationException::withMessages([
                    'user' => ['Administrators cannot suspend their own account.'],
                ]);
            }

            if (trim($reason) === '') {
                throw ValidationException::withMessages([
                    'reason' => ['A suspension reason is required.'],
                ]);
            }

            if ($expiresAt !== null && ! $expiresAt->isFuture()) {
                throw ValidationException::withMessages([
                    'expires_at' => ['The suspension expiry must be in the future.'],
                ]);
            }

            if ($lockedTarget->isSuspended()) {
                throw ValidationException::withMessages([
                    'user' => ['This account is already suspended.'],
                ]);
            }

            if ($lockedTarget->role === UserRole::Admin) {
                $anotherActiveAdminExists = $admins->contains(
                    fn (User $admin): bool => ! $admin->is($lockedTarget) && ! $admin->isSuspended(),
                );

                if (! $anotherActiveAdminExists) {
                    throw ValidationException::withMessages([
                        'user' => ['The last active administrator cannot be suspended.'],
                    ]);
                }
            }

            $oldValues = $this->snapshot($lockedTarget);
            $lockedTarget->suspended_at = CarbonImmutable::now();
            $lockedTarget->suspension_expires_at = $expiresAt;
            $lockedTarget->suspension_reason = trim($reason);
            $lockedTarget->suspended_by = $lockedActor->getKey();
            $lockedTarget->save();
            $newValues = $this->snapshot($lockedTarget);

            $audit = new AdminActionAudit;
            $audit->actor_admin_id = $lockedActor->getKey();
            $audit->target_user_id = $lockedTarget->getKey();
            $audit->action = 'user.suspended';
            $audit->reason = trim($reason);
            $audit->old_values = $oldValues;
            $audit->new_values = $newValues;
            $audit->save();

            return ['user' => $lockedTarget, 'audit' => $audit];
        }, attempts: 3);
    }

    /**
     * @return array{suspended_at: string|null, suspension_expires_at: string|null, suspension_reason: string|null, suspended_by: int|null}
     */
    private function snapshot(User $user): array
    {
        return [
            'suspended_at' => $user->suspended_at?->toISOString(),
            'suspension_expires_at' => $user->suspension_expires_at?->toISOString(),
            'suspension_reason' => $user->suspension_reason,
            'suspended_by' => $user->suspended_by,
        ];
    }
}
