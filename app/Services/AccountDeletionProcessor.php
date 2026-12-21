<?php

namespace App\Services;

use App\Models\AccountDeletionFileCleanup;
use App\Models\AccountDeletionRun;
use App\Models\User;
use App\Notifications\NewMessageNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class AccountDeletionProcessor
{
    private const RELATIONAL_BATCH = 100;

    private const FILE_BATCH = 200;

    private const RELATION_BATCH = 300;

    public function __construct(
        private readonly StorageCoordinationService $coordination,
        private readonly OrphanFileCleanupService $orphanCleanup,
        private readonly StorageInventoryService $inventory,
    ) {}

    public function processDueWork(): array
    {
        $this->recoverCompletedGate();
        $relational = 0;
        $files = 0;

        $runIds = AccountDeletionRun::query()
            ->whereIn('status', ['requested', 'relational_pending'])
            ->where(fn (Builder $query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('id')
            ->limit(self::RELATIONAL_BATCH)
            ->pluck('id');

        foreach ($runIds as $runId) {
            $this->processRelationalDeletion((int) $runId);
            $relational++;
        }

        $cleanupIds = AccountDeletionFileCleanup::query()
            ->whereHas('run', fn (Builder $query) => $query->where('status', 'cleanup_pending'))
            ->whereIn('status', ['pending', 'failed', 'processing'])
            ->where('next_attempt_at', '<=', now())
            ->orderBy('id')
            ->limit(self::FILE_BATCH)
            ->pluck('id');

        foreach ($cleanupIds as $cleanupId) {
            $this->processFileCleanup((int) $cleanupId);
            $files++;
        }

        return ['relational_runs' => $relational, 'file_tasks' => $files];
    }

    private function processRelationalDeletion(int $runId): void
    {
        try {
            $candidateUserId = AccountDeletionRun::query()->whereKey($runId)->value('user_id');
            $candidateUserId = $candidateUserId === null ? null : (int) $candidateUserId;
            $inventoryReady = $this->inventory->isReady();

            $readyToDelete = DB::transaction(function () use ($runId, $candidateUserId, $inventoryReady): bool {
                $user = $candidateUserId === null
                    ? null
                    : User::query()->whereKey($candidateUserId)->lockForUpdate()->first();
                $coordination = $this->coordination->lock();
                $observedRun = AccountDeletionRun::query()->whereKey($runId)->first();

                if ($observedRun === null || in_array($observedRun->status, ['completed', 'manual_review'], true) || $observedRun->relational_deleted_at !== null) {
                    return false;
                }
                if ($coordination->active_deletion_run_id !== null && (int) $coordination->active_deletion_run_id !== $runId) {
                    return false;
                }

                $currentUserId = $observedRun->user_id === null ? null : (int) $observedRun->user_id;
                if ($currentUserId !== $candidateUserId) {
                    return false;
                }

                if ($observedRun->user_id === null) {
                    $run = AccountDeletionRun::query()->whereKey($runId)->lockForUpdate()->first();
                    if ($run === null) return false;
                    $run->status = 'manual_review';
                    $run->last_error_code = 'missing_deletion_user';
                    $run->next_attempt_at = now()->addDay();
                    $run->save();

                    return false;
                }

                if ($user === null || ! $user->isDeletionPending()) {
                    $run = AccountDeletionRun::query()->whereKey($runId)->lockForUpdate()->first();
                    if ($run === null) return false;
                    $run->status = 'manual_review';
                    $run->last_error_code = 'invalid_deletion_state';
                    $run->next_attempt_at = now()->addDay();
                    $run->save();

                    return false;
                }

                if ($observedRun->status === 'requested') {
                    $files = $this->userFilePaths($user);
                    $this->lockPathRows($files);
                    $this->enqueueUserFiles($observedRun, $user);
                    $run = AccountDeletionRun::query()->whereKey($runId)->lockForUpdate()->first();
                    if ($run === null || $run->status !== 'requested') return false;
                    $run->refresh();
                    $run->cleanup_tasks_remaining = $run->fileCleanups()->count();
                    $run->status = $run->cleanup_tasks_remaining > 0 ? 'cleanup_pending' : 'relational_pending';
                    $run->attempt_count = 0;
                    $run->last_error_code = null;
                    $run->next_attempt_at = null;
                    $run->save();

                    return false;
                }

                if ($observedRun->status !== 'relational_pending') {
                    $run = AccountDeletionRun::query()->whereKey($runId)->lockForUpdate()->first();
                    return false;
                }

                // Lock task rows before Run. Coordination serializes task producers;
                // sorted IDs preserve the same row order for every relational worker.
                $ownerTasks = DB::table('orphan_file_cleanups')
                    ->where(function ($query) use ($user): void {
                        $query->where('owner_user_id', $user->getKey())
                            ->orWhere(function ($ownerless): void {
                                $ownerless->whereNull('owner_user_id')->where('status', '!=', 'completed');
                            });
                    })->orderBy('id')->lockForUpdate()->get();
                DB::table('account_deletion_file_cleanups')->where('deletion_run_id', $runId)->orderBy('id')->lockForUpdate()->get();
                $run = AccountDeletionRun::query()->whereKey($runId)->lockForUpdate()->first();
                if ($run === null || $run->status !== 'relational_pending' || $coordination->active_deletion_run_id !== null && (int) $coordination->active_deletion_run_id !== $runId) return false;

                $coordination->active_deletion_run_id = $runId;
                $coordination->save();

                $unresolvedOwnerTask = $ownerTasks->contains(fn (object $task): bool => (int) $task->owner_user_id === (int) $user->getKey() && $task->status !== 'completed');
                $unresolvedOwnerless = $ownerTasks->contains(fn (object $task): bool => $task->owner_user_id === null && $task->status !== 'completed');
                $activeReservation = $ownerTasks->contains(fn (object $task): bool => $task->status === 'manual_review'
                    && $task->last_error_code === null && $task->lease_token !== null);
                $manualOwnerTask = $ownerTasks->contains(fn (object $task): bool => $task->status === 'manual_review'
                    && ! ($task->last_error_code === null && $task->lease_token !== null));
                $unknownLedger = DB::table('storage_inventory_path_ledger')->where('state', 'unknown')->exists();
                $unresolvedOwnerlessLedger = DB::table('storage_inventory_path_ledger')->whereNull('owner_user_id')->whereNotIn('state', ['deleted_verified', 'absence_verified', 'referenced'])->exists();
                $databaseInventoryReady = $this->inventory->isDatabaseReady($coordination);
                if (! $inventoryReady || ! $databaseInventoryReady || $manualOwnerTask || $unknownLedger || $unresolvedOwnerlessLedger) {
                    $run->status = 'manual_review';
                    $run->last_error_code = (! $inventoryReady || ! $databaseInventoryReady) ? 'storage_inventory_not_ready' : ($manualOwnerTask ? 'owned_cleanup_manual_review' : 'global_storage_cleanup_unresolved');
                    $run->next_attempt_at = now()->addDay();
                    $run->save();
                    return false;
                }
                if ($activeReservation || $unresolvedOwnerTask || $unresolvedOwnerless) return false;

                if ($run->status !== 'relational_pending' || (int) $run->cleanup_tasks_remaining !== 0) {
                    return false;
                }

                if ($this->hasProfilePhotoNormalizationRun($user)) {
                    // The normalization schema records staged and legacy paths,
                    // but this application has no normalization worker contract
                    // proving their disk, cleanup state, or terminal semantics.
                    // Keep the user and photo rows intact for an explicit review.
                    $run->status = 'manual_review';
                    $run->last_error_code = 'photo_normalization_review';
                    $run->next_attempt_at = now()->addDay();
                    $run->save();

                    return false;
                }
                return true;
            }, attempts: 3);

            if ($readyToDelete) {
                $this->performRelationalDeletion($runId, $candidateUserId);
                $this->releaseCompletedGate($runId);
            }
        } catch (Throwable) {
            $this->recordRelationalFailure($runId, $candidateUserId);
        }
    }

    private function performRelationalDeletion(int $runId, ?int $candidateUserId): void
    {
        DB::transaction(function () use ($runId, $candidateUserId): void {
            $user = $candidateUserId === null ? null : User::query()->whereKey($candidateUserId)->lockForUpdate()->first();
            $activeRunId = DB::table('storage_coordination')->where('id', 1)->value('active_deletion_run_id');
            $run = AccountDeletionRun::query()->whereKey($runId)->lockForUpdate()->first();

            if ($activeRunId === null || (int) $activeRunId !== $runId || $run === null
                || $run->status !== 'relational_pending' || $run->relational_deleted_at !== null
                || $candidateUserId === null || $user === null || ! $user->isDeletionPending()
                || (int) $run->user_id !== $candidateUserId
                || (int) $run->cleanup_tasks_remaining !== 0
                || $run->fileCleanups()->exists()) {
                return;
            }

            if ($this->hasProfilePhotoNormalizationRun($user)) {
                $run->status = 'manual_review';
                $run->last_error_code = 'photo_normalization_review';
                $run->next_attempt_at = now()->addDay();
                $run->save();
                return;
            }

            $this->deleteUserRelations($user);
            $user->deferProfilePhotoCleanup = true;
            if (! $user->delete()) throw new \RuntimeException('Account row could not be deleted.');

            $run->user_id = null;
            $run->relational_deleted_at = now();
            $run->cleanup_tasks_remaining = 0;
            $run->attempt_count = 0;
            $run->last_error_code = null;
            $run->next_attempt_at = null;
            $run->status = 'completed';
            $run->completed_at = now();
            $run->expires_at = now()->addMonths(12);
            $run->save();
            $this->writeCompletionAudit($run->completed_at);
        }, attempts: 3);
    }

    private function recordRelationalFailure(int $runId, ?int $candidateUserId): void
    {
        DB::transaction(function () use ($runId, $candidateUserId): void {
            $lockedUser = $candidateUserId === null ? null : User::query()->whereKey($candidateUserId)->lockForUpdate()->first();
            $this->coordination->lock();
            $run = AccountDeletionRun::query()->whereKey($runId)->lockForUpdate()->first();
            if ($run === null || in_array($run->status, ['completed', 'manual_review'], true)
                || $run->relational_deleted_at !== null
                || ($run->user_id === null ? null : (int) $run->user_id) !== $candidateUserId
                || ($candidateUserId !== null && $lockedUser === null)) return;
            $attempt = (int) $run->attempt_count + 1;
            $run->status = $run->status === 'requested' ? 'requested' : 'relational_pending';
            $run->attempt_count = $attempt;
            $run->last_error_code = 'relational_delete_failed';
            $run->next_attempt_at = now()->addSeconds($this->backoffSeconds($attempt));
            $run->save();
        }, attempts: 3);
    }

    private function recoverCompletedGate(): void
    {
        $runId = DB::table('storage_coordination')->where('id', 1)->value('active_deletion_run_id');
        if ($runId === null) return;
        $run = AccountDeletionRun::query()->whereKey($runId)->first();
        if ($run !== null && $run->status === 'completed' && $run->relational_deleted_at !== null) {
            $this->releaseCompletedGate((int) $runId);
        }
    }

    private function releaseCompletedGate(int $runId): void
    {
        $inventoryReady = $this->inventory->isReady();
        DB::transaction(function () use ($runId, $inventoryReady): void {
            $coordination = $this->coordination->lock();
            if ((int) $coordination->active_deletion_run_id !== $runId) return;
            $run = AccountDeletionRun::query()->whereKey($runId)->lockForUpdate()->first();
            if (! $inventoryReady || ! $this->inventory->isDatabaseReady($coordination)
                || $run === null || $run->status !== 'completed' || $run->relational_deleted_at === null
                || $run->fileCleanups()->exists()
                || DB::table('orphan_file_cleanups')->whereNull('owner_user_id')->where('status', '!=', 'completed')->exists()
                || DB::table('storage_inventory_path_ledger')->where('state', 'unknown')->exists()
                || DB::table('storage_inventory_path_ledger')->whereNull('owner_user_id')->whereNotIn('state', ['deleted_verified', 'absence_verified', 'referenced'])->exists()) {
                return;
            }
            $coordination->active_deletion_run_id = null;
            $coordination->save();
        }, attempts: 3);
    }

    /** @return list<array{disk:string,relative_path:string}> */
    private function userFilePaths(User $user): array
    {
        $files = [];
        foreach ($user->profilePhotos()->orderBy('id')->pluck('path') as $path) {
            $files[] = ['disk' => 'profile_photos', 'relative_path' => (string) $path];
        }
        $requestIds = DB::table('identity_verification_requests')->where('user_id', $user->getKey())->select('id');
        foreach (DB::table('identity_verification_documents')->whereIn('verification_request_id', $requestIds)->orderBy('id')->pluck('storage_path') as $path) {
            $files[] = ['disk' => 'identity_documents', 'relative_path' => (string) $path];
        }
        usort($files, fn (array $a, array $b): int => [$a['disk'], $a['relative_path']] <=> [$b['disk'], $b['relative_path']]);
        return $files;
    }

    /** @param list<array{disk:string,relative_path:string}> $files */
    private function lockPathRows(array $files): void
    {
        foreach ($files as $file) {
            DB::table('orphan_file_cleanups')->where('disk', $file['disk'])->where('relative_path', $file['relative_path'])->lockForUpdate()->first();
        }
        foreach ($files as $file) {
            DB::table('account_deletion_file_cleanups')->where('disk', $file['disk'])->where('relative_path', $file['relative_path'])->orderBy('id')->lockForUpdate()->get(['id']);
        }
    }

    private function enqueueUserFiles(AccountDeletionRun $run, User $user): void
    {
        foreach ($this->userFilePaths($user) as $file) {
            DB::table('account_deletion_file_cleanups')->insertOrIgnore([
                'disk' => $file['disk'],
                'relative_path' => $file['relative_path'],
                'status' => 'pending',
                'attempt_count' => 0,
                'next_attempt_at' => now(),
                'last_error_code' => null,
                'completed_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
                'lease_token' => null,
                'lease_expires_at' => null,
                'deletion_run_id' => $run->getKey(),
            ]);
            $this->orphanCleanup->recordLedger(
                $file['disk'],
                $file['relative_path'],
                (int) $user->getKey(),
                'account_pending',
            );
        }
    }

    private function hasProfilePhotoNormalizationRun(User $user): bool
    {
        // Preserve the global lock order: User -> AccountDeletionRun (already
        // locked by the caller) -> ProfilePhoto -> NormalizationRun.
        $photoIds = DB::table('profile_photos')
            ->where('user_id', $user->getKey())
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if ($photoIds->isEmpty()) {
            return false;
        }

        $normalizationRuns = DB::table('profile_photo_normalization_runs')
            ->whereIn('profile_photo_id', $photoIds)
            ->orderBy('profile_photo_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['status', 'staged_path', 'legacy_filename']);

        foreach ($normalizationRuns as $normalizationRun) {
            $knownStatuses = [
                'copying',
                'staged_copy',
                'legacy_cleanup_pending',
                'stale_cleanup_pending',
                'failed_manual_review',
                'completed',
                'cancelled',
            ];
            $statusIsKnown = in_array($normalizationRun->status, $knownStatuses, true);
            $hasStagedPath = $normalizationRun->staged_path !== null;
            $hasLegacyFilename = $normalizationRun->legacy_filename !== null;

            // Unknown states and recorded paths are explicitly unresolved. A
            // known terminal state with empty path columns is still not proof
            // that Storage cleanup completed: no normalization application
            // code exists to establish those guarantees.
            if (! $statusIsKnown || $hasStagedPath || $hasLegacyFilename) {
                return true;
            }
        }

        return $normalizationRuns->isNotEmpty();
    }

    private function deleteUserRelations(User $user): void
    {
        $userId = (int) $user->getKey();
        $conversationIds = DB::table('conversations')
            ->where('participant_low_user_id', $userId)
            ->orWhere('participant_high_user_id', $userId)
            ->orWhereIn('id', DB::table('conversation_participants')->where('user_id', $userId)->select('conversation_id'))
            ->orWhereIn('id', DB::table('messages')->where('sender_user_id', $userId)->select('conversation_id'))
            ->orderBy('id')
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $userReportIds = DB::table('message_reports')
            ->where('reporter_user_id', $userId)
            ->orWhere('reported_user_id', $userId)
            ->select('id');
        DB::table('message_report_audits')
            ->whereIn('message_report_id', $userReportIds)
            ->orWhere('moderator_user_id', $userId)
            ->delete();
        DB::table('message_reports')
            ->where('reporter_user_id', $userId)
            ->orWhere('reported_user_id', $userId)
            ->delete();
        DB::table('message_reactions')->where('user_id', $userId)->delete();

        foreach (array_chunk($conversationIds, self::RELATION_BATCH) as $conversationBatch) {
            $messageIds = DB::table('messages')
                ->whereIn('conversation_id', $conversationBatch)
                ->select('id');
            $reportIds = DB::table('message_reports')
                ->whereIn('conversation_id', $conversationBatch)
                ->select('id');

            DB::table('message_report_audits')->whereIn('message_report_id', $reportIds)->delete();
            DB::table('message_reports')->whereIn('conversation_id', $conversationBatch)->delete();
            DB::table('message_reactions')->whereIn('message_id', $messageIds)->delete();
            DB::table('notifications')
                ->where('notifiable_type', User::class)
                ->where('type', NewMessageNotification::class)
                ->whereIn('data->conversation_id', $conversationBatch)
                ->delete();
            DB::table('conversation_participants')->whereIn('conversation_id', $conversationBatch)->delete();
            DB::table('messages')->whereIn('conversation_id', $conversationBatch)->delete();
            DB::table('conversations')->whereIn('id', $conversationBatch)->delete();
        }

        DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $userId)
            ->delete();
        DB::table('conversation_participants')->where('user_id', $userId)->delete();

        $requestIds = DB::table('identity_verification_requests')
            ->where('user_id', $userId)
            ->select('id');
        DB::table('identity_verification_decisions')
            ->whereIn('verification_request_id', clone $requestIds)
            ->orWhere('admin_user_id', $userId)
            ->delete();
        DB::table('identity_verification_documents')->whereIn('verification_request_id', clone $requestIds)->delete();
        DB::table('identity_verification_requests')->where('user_id', $userId)->delete();

        DB::table('admin_action_audits')
            ->where('actor_admin_id', $userId)
            ->orWhere('target_user_id', $userId)
            ->delete();
        DB::table('user_blocks')
            ->where('blocker_user_id', $userId)
            ->orWhere('blocked_user_id', $userId)
            ->delete();
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        DB::table('sessions')->where('user_id', $userId)->delete();
    }

    private function processFileCleanup(int $cleanupId): void
    {
        $leaseToken = (string) Str::uuid();
        $candidate = AccountDeletionFileCleanup::query()->whereKey($cleanupId)->first();
        if ($candidate === null) return;
        $candidateUserId = DB::table('account_deletion_runs')->where('id', $candidate->deletion_run_id)->value('user_id');
        $candidateUserId = $candidateUserId === null ? null : (int) $candidateUserId;
        $task = DB::transaction(function () use ($cleanupId, $leaseToken, $candidate, $candidateUserId): ?array {
            $candidate = AccountDeletionFileCleanup::query()->whereKey($cleanupId)->first();
            if ($candidate === null) {
                return null;
            }

            if ($candidateUserId !== null) User::query()->whereKey($candidateUserId)->lockForUpdate()->first();
            $coordination = $this->coordination->lock();
            if ($coordination->active_deletion_run_id !== null
                && (int) $coordination->active_deletion_run_id !== (int) $candidate->deletion_run_id) {
                return null;
            }

            // Serialize both outboxes on the path-keyed orphan row. The orphan
            // worker uses the same lock before claiming its task.
            $orphan = DB::table('orphan_file_cleanups')
                ->where('disk', $candidate->disk)
                ->where('relative_path', $candidate->relative_path)
                ->lockForUpdate()
                ->first();
            if ($orphan !== null && ($orphan->status === 'processing'
                || ($orphan->status === 'manual_review'
                    && $orphan->last_error_code === null
                    && $orphan->lease_token !== null))) {
                return null;
            }

            $locked = AccountDeletionFileCleanup::query()
                ->whereKey($cleanupId)
                ->lockForUpdate()
                ->first();

            if ($locked === null
                || ! in_array($locked->status, ['pending', 'failed', 'processing'], true)
                || $locked->next_attempt_at?->isFuture()) {
                return null;
            }

            $run = AccountDeletionRun::query()
                ->whereKey($locked->deletion_run_id)
                ->lockForUpdate()
                ->first();
            if ($run === null || $run->status !== 'cleanup_pending') {
                return null;
            }

            $locked->status = 'processing';
            $locked->attempt_count = (int) $locked->attempt_count + 1;
            $locked->lease_token = $leaseToken;
            $locked->lease_expires_at = now()->addMinutes(5);
            $locked->next_attempt_at = $locked->lease_expires_at;
            $locked->last_error_code = null;
            $locked->save();

            return [
                'id' => (int) $locked->getKey(),
                'disk' => (string) $locked->disk,
                'path' => (string) $locked->relative_path,
                'attempt' => (int) $locked->attempt_count,
                'run_id' => (int) $locked->deletion_run_id,
            ];
        }, attempts: 3);

        if ($task === null) {
            return;
        }

        $errorCode = null;
        try {
            if (! in_array($task['disk'], ['profile_photos', 'identity_documents'], true)) {
                $errorCode = 'invalid_disk';
            } elseif (! $this->isSafePath($task['disk'], $task['path'])) {
                $errorCode = 'invalid_path';
            } else {
                $errorCode = $this->deleteAndVerify($task['disk'], $task['path'], $task['run_id']);
            }
        } catch (Throwable) {
            $errorCode = 'storage_unavailable';
        }

        $candidateUserId = DB::table('account_deletion_runs')->where('id', $task['run_id'])->value('user_id');
        $candidateUserId = $candidateUserId === null ? null : (int) $candidateUserId;
        DB::transaction(function () use ($task, $leaseToken, $errorCode, $candidateUserId): void {
            if ($candidateUserId !== null) User::query()->whereKey($candidateUserId)->lockForUpdate()->first();
            $coordination = $this->coordination->lock();
            if ($coordination->active_deletion_run_id !== null
                && (int) $coordination->active_deletion_run_id !== $task['run_id']) {
                return;
            }
            DB::table('orphan_file_cleanups')->where('disk', $task['disk'])->where('relative_path', $task['path'])->lockForUpdate()->first();
            $locked = AccountDeletionFileCleanup::query()
                ->whereKey($task['id'])
                ->lockForUpdate()
                ->first();

            if ($locked === null || ! hash_equals((string) $locked->lease_token, $leaseToken)) {
                return;
            }

            if (! in_array($errorCode, ['deleted_verified', 'absence_verified'], true)) {
                $locked->status = 'failed';
                // SQLite keeps the legacy error-code CHECK constraint.
                $locked->last_error_code = $errorCode === 'storage_state_unknown' ? 'storage_unavailable' : $errorCode;
                $locked->lease_token = null;
                $locked->lease_expires_at = null;
                $locked->next_attempt_at = now()->addSeconds($this->backoffSeconds((int) $locked->attempt_count));
                $locked->save();

                $run = AccountDeletionRun::query()->whereKey($task['run_id'])->lockForUpdate()->first();
                if ($run !== null) {
                    if ($run->status === 'manual_review') {
                        return;
                    }
                    $mustReview = PHP_OS_FAMILY === 'Windows'
                        || ($errorCode === 'storage_state_unknown'
                            && ! $this->isReferencedOnlyByDeletionRun($task['disk'], $task['path'], $task['run_id']));
                    $run->status = $mustReview || (int) $locked->attempt_count >= 10
                        ? 'manual_review'
                        : 'cleanup_pending';
                    $run->attempt_count = (int) $run->attempt_count + 1;
                    $run->last_error_code = 'file_cleanup_failed';
                    $run->next_attempt_at = $locked->next_attempt_at;
                    $run->save();
                }

                return;
            }

            $run = AccountDeletionRun::query()->whereKey($task['run_id'])->lockForUpdate()->first();
            $this->orphanCleanup->recordLedger($task['disk'], $task['path'], $candidateUserId, $errorCode);
            DB::table('orphan_file_cleanups')->where('disk', $task['disk'])->where('relative_path', $task['path'])
                ->whereIn('status', ['pending', 'failed', 'manual_review'])
                ->update([
                    'status' => 'completed', 'next_attempt_at' => now(), 'lease_token' => null,
                    'lease_expires_at' => null, 'last_error_code' => null,
                    'completed_at' => now(), 'updated_at' => now(),
                ]);
            $locked->delete();

            if ($run === null) {
                return;
            }

            $run->cleanup_tasks_remaining = max(0, (int) $run->cleanup_tasks_remaining - 1);
            if ($run->status === 'manual_review') {
                $run->save();

                return;
            }

            $run->last_error_code = null;
            $run->attempt_count = 0;
            if ($run->cleanup_tasks_remaining === 0 && $run->relational_deleted_at !== null) {
                $ownerlessTasksRemain = DB::table('orphan_file_cleanups')->whereNull('owner_user_id')->where('status', '!=', 'completed')->exists();
                $unknownLedgerRemains = DB::table('storage_inventory_path_ledger')->where('state', 'unknown')->exists();
                $unresolvedOwnerlessLedger = DB::table('storage_inventory_path_ledger')->whereNull('owner_user_id')->whereNotIn('state', ['deleted_verified', 'absence_verified', 'referenced'])->exists();
                if ($ownerlessTasksRemain || $unknownLedgerRemains || $unresolvedOwnerlessLedger) {
                    $run->status = 'manual_review';
                    $run->last_error_code = 'global_storage_cleanup_unresolved';
                    $run->next_attempt_at = now()->addDay();
                    $run->save();
                    return;
                }
                $run->status = 'completed';
                $run->completed_at = now();
                $run->expires_at = now()->addMonths(12);
                $run->next_attempt_at = null;
                $run->save();
                $this->writeCompletionAudit($run->completed_at);
                if ((int) $coordination->active_deletion_run_id === $task['run_id']) {
                    $coordination->active_deletion_run_id = null;
                    $coordination->save();
                }

                return;
            }

            if ($run->cleanup_tasks_remaining === 0) {
                $run->status = 'relational_pending';
                $run->next_attempt_at = now();
                $run->save();

                return;
            }

            $hasManualReviewTask = AccountDeletionFileCleanup::query()
                ->where('deletion_run_id', $run->getKey())
                ->where('status', 'failed')
                ->where('attempt_count', '>=', 10)
                ->exists();
            $run->status = $hasManualReviewTask ? 'manual_review' : 'cleanup_pending';
            $run->save();
        }, attempts: 3);
    }

    /** Returns a verified terminal state or an error code. */
    private function deleteAndVerify(string $diskName, string $relativePath, int $runId): ?string
    {
        if (! $this->isSafePath($diskName, $relativePath)) {
            return 'invalid_path';
        }

        // This deployment has no native handle-based Windows deleter. Path
        // inspection cannot establish reparse-point safety, so do no storage
        // I/O on Windows and let the caller move the run to manual review.
        if (! $this->supportsDeletionForPlatform(PHP_OS_FAMILY)) {
            return 'storage_state_unknown';
        }

        $diskConfig = config("filesystems.disks.{$diskName}");
        if (! is_array($diskConfig)
            || ($diskConfig['driver'] ?? null) !== 'local'
            || ! is_string($diskConfig['root'] ?? null)) {
            return 'invalid_disk';
        }

        try {
            $referenced = $diskName === 'profile_photos'
                ? DB::table('profile_photos')->where('path', $relativePath)->exists()
                : DB::table('identity_verification_documents')->where('storage_path', $relativePath)->exists();
            if ($referenced && ! $this->isReferencedOnlyByDeletionRun($diskName, $relativePath, $runId)) {
                return 'storage_state_unknown';
            }
            // The path ledger has no deletion_run_id. Its owner/state fields
            // cannot bind an unreferenced path to this exact run, so they are
            // insufficient authorization for deletion on their own.
            if (! $referenced) {
                return 'storage_state_unknown';
            }

            $root = realpath($diskConfig['root']);
            if ($root === false
                || ! is_dir($root)
                || ! is_readable($root)
                || ! $this->canAccessDirectory($root)
                || ! $this->hasTrustedStorageMarker($diskConfig, $root)) {
                return 'storage_state_unknown';
            }

            $pathState = $this->inspectLocalCleanupPath($root, $relativePath);
            if ($pathState['error'] !== null) {
                return $pathState['error'];
            }

            if ($pathState['path'] === null) {
                return $this->hasTrustedStorageMarker($diskConfig, $root)
                    ? 'absence_verified'
                    : 'storage_state_unknown';
            }

            if (! is_writable(dirname($pathState['path']))) {
                return 'storage_state_unknown';
            }

            if (! Storage::disk($diskName)->delete($relativePath)) {
                return 'delete_failed';
            }

            $verified = $this->inspectLocalCleanupPath($root, $relativePath);
            if ($verified['error'] !== null) {
                return $verified['error'];
            }
            if (! $this->hasTrustedStorageMarker($diskConfig, $root)) {
                return 'storage_state_unknown';
            }

            return $verified['path'] === null ? 'deleted_verified' : 'delete_failed';
        } catch (Throwable) {
            return 'storage_state_unknown';
        }
    }

    /** @return array{path: string|null, error: string|null} */
    private function inspectLocalCleanupPath(string $root, string $relativePath): array
    {
        $segments = explode('/', $relativePath);
        $fileName = array_pop($segments);
        $parent = $root;

        foreach ($segments as $segment) {
            $candidate = $parent.DIRECTORY_SEPARATOR.$segment;
            clearstatcache(true, $candidate);

            if (is_link($candidate)) {
                return ['path' => null, 'error' => 'invalid_path'];
            }
            if (! file_exists($candidate)) {
                return ['path' => null, 'error' => null];
            }
            if (! is_dir($candidate) || ! is_readable($candidate) || ! $this->canAccessDirectory($candidate)) {
                return ['path' => null, 'error' => 'storage_unavailable'];
            }

            $resolved = realpath($candidate);
            if ($resolved === false || ! $this->isWithinStorageRoot($root, $resolved)) {
                return ['path' => null, 'error' => 'invalid_path'];
            }

            $parent = $resolved;
        }

        $candidate = $parent.DIRECTORY_SEPARATOR.$fileName;
        clearstatcache(true, $candidate);

        if (is_link($candidate)) {
            return ['path' => null, 'error' => 'invalid_path'];
        }
        if (! file_exists($candidate)) {
            return ['path' => null, 'error' => null];
        }
        if (! is_file($candidate)) {
            return ['path' => null, 'error' => 'invalid_path'];
        }

        $resolved = realpath($candidate);
        if ($resolved === false || ! $this->isWithinStorageRoot($root, $resolved)) {
            return ['path' => null, 'error' => 'invalid_path'];
        }

        return ['path' => $resolved, 'error' => null];
    }

    private function isReferencedOnlyByDeletionRun(string $disk, string $path, int $runId): bool
    {
        $run = DB::table('account_deletion_runs')->where('id', $runId)->first(['user_id', 'status']);
        $userId = $run?->user_id === null ? null : (int) $run->user_id;

        if ($userId === null
            || $run->status !== 'cleanup_pending'
            || ! DB::table('users')->where('id', $userId)->whereNotNull('deletion_started_at')->exists()
            || ! DB::table('account_deletion_file_cleanups')
                ->where('deletion_run_id', $runId)
                ->where('disk', $disk)
                ->where('relative_path', $path)
                ->exists()) {
            return false;
        }

        $referenceOwners = $disk === 'profile_photos'
            ? DB::table('profile_photos')->where('path', $path)->pluck('user_id')
            : DB::table('identity_verification_documents as documents')
                ->join('identity_verification_requests as requests', 'requests.id', '=', 'documents.verification_request_id')
                ->where('documents.storage_path', $path)
                ->pluck('requests.user_id');

        return $referenceOwners->count() === 1 && (int) $referenceOwners->sole() === $userId;
    }

    private function canAccessDirectory(string $directory): bool
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return is_executable($directory);
        }

        $handle = @opendir($directory);
        if ($handle === false) {
            return false;
        }

        try {
            return is_string(@readdir($handle));
        } finally {
            closedir($handle);
        }
    }

    /**
     * A native Windows handle-based deleter is not installed in this
     * deployment. Keep this decision explicit and independently testable.
     */
    public function supportsDeletionForPlatform(string $platformFamily): bool
    {
        return $platformFamily !== 'Windows';
    }

    /** @param array<string, mixed> $diskConfig */
    private function hasTrustedStorageMarker(array $diskConfig, string $root): bool
    {
        $markerName = $diskConfig['health_marker'] ?? null;
        $expected = $diskConfig['health_marker_value'] ?? null;
        if (! is_string($markerName)
            || $markerName === ''
            || basename($markerName) !== $markerName
            || ! is_string($expected)
            || $expected === '') {
            return false;
        }

        $markerPath = $root.DIRECTORY_SEPARATOR.$markerName;
        clearstatcache(true, $markerPath);
        if (is_link($markerPath) || ! is_file($markerPath) || ! is_readable($markerPath)) {
            return false;
        }

        $contents = file_get_contents($markerPath);
        $rootStat = @stat($root);
        $markerStat = @stat($markerPath);

        return is_string($contents)
            && hash_equals($expected, $contents)
            && is_array($rootStat)
            && is_array($markerStat)
            && ($rootStat['dev'] ?? null) === ($markerStat['dev'] ?? null);
    }

    private function isWithinStorageRoot(string $root, string $path): bool
    {
        $root = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $prefix = DIRECTORY_SEPARATOR === '\\' ? strtolower($root) : $root;
        $candidate = DIRECTORY_SEPARATOR === '\\' ? strtolower($path) : $path;

        return str_starts_with($candidate, $prefix);
    }

    private function isSafePath(string $disk, string $path): bool
    {
        if ($disk === 'profile_photos') {
            return preg_match('/\A[1-9][0-9]*\/[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.webp\z/i', $path) === 1;
        }

        if ($disk === 'identity_documents') {
            return preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.(?:jpg|png|pdf)\z/i', $path) === 1;
        }

        return false;
    }

    private function writeCompletionAudit(mixed $completedAt): void
    {
        $occurredAt = $completedAt ?? now();
        DB::table('account_deletion_audits')->insert([
            'event_category' => 'account_deletion',
            'action_code' => 'account.deleted',
            'outcome_code' => 'completed',
            'previous_state' => null,
            'occurred_at' => $occurredAt,
            'expires_at' => $occurredAt->copy()->addMonths(12),
        ]);
    }

    private function backoffSeconds(int $attempt): int
    {
        return min(86400, 60 * (2 ** min(max($attempt - 1, 0), 10)));
    }
}
