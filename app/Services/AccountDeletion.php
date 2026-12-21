<?php

namespace App\Services;

use App\Models\AccountDeletionRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class AccountDeletion
{
    public function __construct(
        private readonly StorageCoordinationService $coordination,
        private readonly StorageInventoryService $inventory,
    ) {}

    public function request(User $user): AccountDeletionRun
    {
        if (! $this->inventory->isReady()) {
            throw new RuntimeException('A complete, trusted storage inventory is required before account deletion.');
        }

        return DB::transaction(function () use ($user): AccountDeletionRun {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $gate = $this->coordination->lock();
            $ownerlessTasks = DB::table('orphan_file_cleanups')->whereNull('owner_user_id')->where('status', '!=', 'completed')->orderBy('id')->lockForUpdate()->get(['id']);
            $activeReservations = DB::table('orphan_file_cleanups')
                ->where('status', 'manual_review')
                ->whereNull('last_error_code')
                ->whereNotNull('lease_token')
                ->orderBy('id')->lockForUpdate()->get(['id']);
            $accountTasks = DB::table('account_deletion_file_cleanups')->whereIn('status', ['pending', 'processing', 'failed'])->orderBy('id')->lockForUpdate()->get(['id', 'deletion_run_id']);
            $ownerlessLedger = DB::table('storage_inventory_path_ledger')->whereNull('owner_user_id')->whereNotIn('state', ['deleted_verified', 'absence_verified', 'referenced'])->exists();
            $run = AccountDeletionRun::query()->where('user_id', $lockedUser->getKey())->lockForUpdate()->first();

            if ($run !== null) {
                if ($run->status === 'completed' || ! $lockedUser->isDeletionPending()) {
                    throw new RuntimeException('Account deletion state is inconsistent and requires review.');
                }

                if ($gate->active_deletion_run_id !== null && (int) $gate->active_deletion_run_id !== (int) $run->getKey()) {
                    throw new RuntimeException('Another account deletion is holding the global storage barrier.');
                }
                if ($run->status === 'manual_review' && $gate->active_deletion_run_id === null) {
                    if (! $this->inventory->isDatabaseReady($gate) || $ownerlessTasks->isNotEmpty() || $activeReservations->isNotEmpty() || $ownerlessLedger) {
                        throw new RuntimeException('Storage inventory or unresolved cleanup still blocks the deletion barrier.');
                    }
                    $gate->active_deletion_run_id = $run->getKey();
                    $gate->save();
                    return $run;
                }
                if ($gate->active_deletion_run_id === null && $run->status !== 'manual_review') {
                    if (! $this->inventory->isDatabaseReady($gate) || $ownerlessTasks->isNotEmpty() || $activeReservations->isNotEmpty() || $ownerlessLedger) {
                        throw new RuntimeException('Storage inventory or ownerless cleanup requires review before account deletion.');
                    }
                    $gate->active_deletion_run_id = $run->getKey();
                    $gate->save();
                }

                return $run;
            }

            if ($gate->active_deletion_run_id !== null) {
                throw new RuntimeException('Another account deletion is holding the global storage barrier.');
            }
            if ($accountTasks->isNotEmpty()) {
                throw new RuntimeException('An existing account deletion file cleanup must finish before another deletion starts.');
            }
            if (! $this->inventory->isDatabaseReady($gate) || $ownerlessTasks->isNotEmpty() || $activeReservations->isNotEmpty() || $ownerlessLedger) {
                throw new RuntimeException('Storage inventory or ownerless cleanup requires review before account deletion.');
            }

            if ($lockedUser->isDeletionPending()) {
                throw new RuntimeException('Account deletion is already pending without a deletion run.');
            }

            $lockedUser->deletion_started_at = now();
            $lockedUser->save();

            $run = new AccountDeletionRun;
            $run->user_id = $lockedUser->getKey();
            $run->status = 'requested';
            $run->cleanup_tasks_remaining = 0;
            $run->attempt_count = 0;
            $run->save();
            $gate->active_deletion_run_id = $run->getKey();
            $gate->save();

            return $run;
        }, attempts: 3);
    }
}
