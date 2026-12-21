<?php

namespace App\Services\Admin;

use App\Models\AdminActionAudit;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UpdateUser
{
    /**
     * @param  array{name: string, email: string, reason: string, gender?: string|null, city?: string|null, country?: string|null}  $data
     * @return array{user: User, audit: AdminActionAudit, email_changed: bool}
     */
    public function execute(User $actor, User $target, array $data): array
    {
        return DB::transaction(function () use ($actor, $target, $data): array {
            $lockedActor = User::query()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
            Gate::forUser($lockedActor)->authorize('admin');

            if ($lockedActor->isSuspended()) {
                abort(403);
            }
            if (trim($data['reason']) === '') {
                throw ValidationException::withMessages([
                    'reason' => ['An administrative reason is required.'],
                ]);
            }

            $lockedTarget = User::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();
            $profile = Profile::query()->where('user_id', $lockedTarget->getKey())->lockForUpdate()->first();
            $profileFields = ['gender', 'city', 'country'];
            $profileInputProvided = array_intersect(array_keys($data), $profileFields) !== [];

            if ($profile === null && $profileInputProvided) {
                throw ValidationException::withMessages([
                    'profile' => ['Profile details cannot be changed because this account has no profile.'],
                ]);
            }

            $oldValues = $this->snapshot($lockedTarget, $profile);
            $emailChanged = $lockedTarget->email !== $data['email'];
            $lockedTarget->name = trim($data['name']);
            $lockedTarget->email = $data['email'];

            if ($emailChanged) {
                $lockedTarget->email_verified_at = null;
            }

            $lockedTarget->save();

            if ($profile !== null) {
                foreach ($profileFields as $field) {
                    if (array_key_exists($field, $data)) {
                        $profile->{$field} = $data[$field];
                    }
                }
                $profile->save();
            }

            $newValues = $this->snapshot($lockedTarget, $profile);
            $audit = new AdminActionAudit;
            $audit->actor_admin_id = $lockedActor->getKey();
            $audit->target_user_id = $lockedTarget->getKey();
            $audit->action = 'user.updated';
            $audit->reason = trim($data['reason']);
            $audit->old_values = $oldValues;
            $audit->new_values = $newValues;
            $audit->save();

            return [
                'user' => $lockedTarget,
                'audit' => $audit,
                'email_changed' => $emailChanged,
            ];
        }, attempts: 3);
    }

    /**
     * @return array{name: string, email: string, email_verified_at: string|null, gender: string|null, city: string|null, country: string|null}
     */
    private function snapshot(User $user, ?Profile $profile): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'email_verified_at' => $user->email_verified_at?->toISOString(),
            'gender' => $profile?->gender,
            'city' => $profile?->city,
            'country' => $profile?->country,
        ];
    }
}
