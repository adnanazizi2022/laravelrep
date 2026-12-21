<?php

namespace App\Services\Admin;

use App\Enums\UserRole;
use App\Models\AdminActionAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ChangeUserRole
{
    /**
     * @return array{user: User, audit: AdminActionAudit}
     */
    public function execute(User $actor, User $target, UserRole $role, string $reason): array
    {
        return DB::transaction(function () use ($actor, $target, $role, $reason): array {
            $admins = User::query()
                ->where('role', UserRole::Admin->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $lockedActor = $admins->firstWhere('id', $actor->getKey());

            if (! $lockedActor instanceof User) {
                $lockedActor = User::query()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
            }

            Gate::forUser($lockedActor)->authorize('admin');

            if ($lockedActor->isSuspended()) {
                abort(403);
            }
            if (trim($reason) === '') {
                throw ValidationException::withMessages([
                    'reason' => ['An administrative reason is required.'],
                ]);
            }

            $lockedTarget = $admins->firstWhere('id', $target->getKey());
            if (! $lockedTarget instanceof User) {
                $lockedTarget = User::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();
            }

            if ($lockedActor->is($lockedTarget) && $role !== UserRole::Admin) {
                throw ValidationException::withMessages([
                    'role' => ['Administrators cannot reduce their own role.'],
                ]);
            }

            if ($lockedTarget->role === $role) {
                throw ValidationException::withMessages([
                    'role' => ['This account already has the selected role.'],
                ]);
            }

            if ($lockedTarget->role === UserRole::Admin
                && $role !== UserRole::Admin
                && ! $lockedTarget->isSuspended()) {
                $anotherActiveAdminExists = $admins->contains(
                    fn (User $admin): bool => ! $admin->is($lockedTarget) && ! $admin->isSuspended(),
                );

                if (! $anotherActiveAdminExists) {
                    throw ValidationException::withMessages([
                        'role' => ['The last active administrator cannot be demoted.'],
                    ]);
                }
            }

            $oldRole = $lockedTarget->role->value;
            $lockedTarget->role = $role;
            $lockedTarget->save();

            $audit = new AdminActionAudit;
            $audit->actor_admin_id = $lockedActor->getKey();
            $audit->target_user_id = $lockedTarget->getKey();
            $audit->action = 'user.role_changed';
            $audit->reason = trim($reason);
            $audit->old_values = ['role' => $oldRole];
            $audit->new_values = ['role' => $role->value];
            $audit->save();

            return ['user' => $lockedTarget, 'audit' => $audit];
        }, attempts: 3);
    }
}
