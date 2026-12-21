<?php

namespace App\Services;

use DateTimeInterface;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class OrphanFileCleanupService
{
    private const UPLOAD_RESERVATION_SECONDS = 3600;

    public function __construct(private readonly StorageCoordinationService $coordination) {}

    /**
     * Register a private file for independent, idempotent cleanup.
     *
     * Returns false when the path is not allowed or the queue cannot be written.
     */
    public function enqueue(string $disk, string $relativePath, ?DateTimeInterface $fileCreatedAt = null, ?int $ownerUserId = null): bool
    {
        if (! $this->isSafePath($disk, $relativePath)) {
            return false;
        }

        try {
            return DB::transaction(function () use ($disk, $relativePath, $fileCreatedAt, $ownerUserId): bool {
                if ($ownerUserId !== null) {
                    User::query()->whereKey($ownerUserId)->lockForUpdate()->firstOrFail();
                }
                $gate = $this->coordination->lock();
                if ($gate->active_deletion_run_id !== null) {
                    return false;
                }
                $now = now();
                $createdAt = $fileCreatedAt ?? $now;

                $inserted = DB::table('orphan_file_cleanups')->insertOrIgnore([
                    'disk' => $disk,
                    'relative_path' => $relativePath,
                    'owner_user_id' => $ownerUserId,
                    'status' => 'pending',
                    'attempt_count' => 0,
                    'next_attempt_at' => $now,
                    'lease_token' => null,
                    'lease_expires_at' => null,
                    'last_error_code' => null,
                    'file_created_at' => $createdAt,
                    'completed_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $task = DB::table('orphan_file_cleanups')
                    ->where('disk', $disk)
                    ->where('relative_path', $relativePath)
                    ->lockForUpdate()
                    ->first();

                DB::table('account_deletion_file_cleanups')->where('disk', $disk)->where('relative_path', $relativePath)->orderBy('id')->lockForUpdate()->get(['id']);

                if (DB::table('account_deletion_file_cleanups')->where('disk', $disk)->where('relative_path', $relativePath)->exists()) {
                    if ($inserted > 0 && $task !== null) DB::table('orphan_file_cleanups')->where('id', $task->id)->delete();
                    return false;
                }
                if ($task !== null && $task->status === 'manual_review' && $task->last_error_code === null && $task->lease_token !== null) {
                    return false;
                }
                if ($task !== null && $task->owner_user_id !== null && $ownerUserId !== null && (int) $task->owner_user_id !== $ownerUserId) {
                    return false;
                }
                if ($task?->status === 'completed') {
                    DB::table('orphan_file_cleanups')->where('id', $task->id)->update([
                        'owner_user_id' => $ownerUserId ?? $task->owner_user_id,
                        'status' => 'pending', 'attempt_count' => 0, 'next_attempt_at' => $now,
                        'lease_token' => null, 'lease_expires_at' => null, 'last_error_code' => null,
                        'file_created_at' => $createdAt, 'completed_at' => null, 'updated_at' => $now,
                    ]);
                }

                if ($task === null) {
                    return false;
                }

                $this->recordLedger($disk, $relativePath, $ownerUserId, 'orphan_pending');

                return true;
            }, attempts: 3);
        } catch (Throwable) {
            // Queue failures must not alter User or Account Deletion state.
            return false;
        }
    }

    /** Register an orphan inside the caller's transaction after its DB checks. */
    public function enqueueWithinTransaction(
        string $disk,
        string $relativePath,
        ?DateTimeInterface $fileCreatedAt = null,
        ?int $ownerUserId = null,
    ): bool {
        if (! $this->isSafePath($disk, $relativePath)) {
            return false;
        }

        $gate = $this->coordination->lock();
        if ($gate->active_deletion_run_id !== null) {
            return false;
        }
        $now = now();
        $inserted = DB::table('orphan_file_cleanups')->insertOrIgnore([
            'disk' => $disk,
            'relative_path' => $relativePath,
            'owner_user_id' => $ownerUserId,
            'status' => 'pending',
            'attempt_count' => 0,
            'next_attempt_at' => $now,
            'lease_token' => null,
            'lease_expires_at' => null,
            'last_error_code' => null,
            'file_created_at' => $fileCreatedAt ?? $now,
            'completed_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $task = DB::table('orphan_file_cleanups')
            ->where('disk', $disk)
            ->where('relative_path', $relativePath)
            ->lockForUpdate()
            ->first();
        DB::table('account_deletion_file_cleanups')->where('disk', $disk)->where('relative_path', $relativePath)->orderBy('id')->lockForUpdate()->get(['id']);
        $accountTaskExists = DB::table('account_deletion_file_cleanups')->where('disk', $disk)->where('relative_path', $relativePath)->exists();
        if ($accountTaskExists) {
            if ($inserted > 0 && $task !== null) DB::table('orphan_file_cleanups')->where('id', $task->id)->delete();
            return false;
        }

        if ($task !== null) {
            if ($task->owner_user_id !== null && $ownerUserId !== null && (int) $task->owner_user_id !== $ownerUserId) return false;
            if ($task->status === 'manual_review' && $task->last_error_code === null && $task->lease_token !== null) return false;
            if ($task->status === 'completed') {
                DB::table('orphan_file_cleanups')->where('id', $task->id)->update([
                    'owner_user_id' => $ownerUserId ?? $task->owner_user_id,
                    'status' => 'pending', 'attempt_count' => 0, 'next_attempt_at' => $now,
                    'lease_token' => null, 'lease_expires_at' => null, 'last_error_code' => null,
                    'file_created_at' => $fileCreatedAt ?? $now, 'completed_at' => null, 'updated_at' => $now,
                ]);
            } elseif ($ownerUserId !== null && $task->owner_user_id === null) {
                DB::table('orphan_file_cleanups')->where('id', $task->id)->update(['owner_user_id' => $ownerUserId, 'updated_at' => $now]);
            }
        }

        $exists = $task !== null || DB::table('orphan_file_cleanups')->where('disk', $disk)->where('relative_path', $relativePath)->exists();

        if ($exists) {
            $this->recordLedger($disk, $relativePath, $ownerUserId, 'orphan_pending');
        }

        return $exists;
    }

    /**
     * Reserve an immutable upload path before writing any bytes to private storage.
     * The manual_review + lease_token combination is an upload reservation marker;
     * the orphan worker deliberately does not process it. A later reconciler can
     * identify expired reservations by status, token, expiry and file_created_at.
     */
    public function reserveUpload(string $disk, string $relativePath, int $ownerUserId): ?string
    {
        if (! $this->isSafePath($disk, $relativePath)) {
            return null;
        }

        $token = (string) Str::uuid();
        $now = now();
        $expiresAt = $now->copy()->addSeconds(self::UPLOAD_RESERVATION_SECONDS);

        try {
            return DB::transaction(function () use ($disk, $relativePath, $token, $now, $expiresAt, $ownerUserId): ?string {
                $user = User::query()->whereKey($ownerUserId)->lockForUpdate()->firstOrFail();
                if ($user->isDeletionPending()) {
                    return null;
                }
                $gate = $this->coordination->lock();
                if ($gate->active_deletion_run_id !== null) {
                    return null;
                }
                $inserted = DB::table('orphan_file_cleanups')->insertOrIgnore([
                    'disk' => $disk,
                    'relative_path' => $relativePath,
                    'owner_user_id' => $ownerUserId,
                    'status' => 'manual_review',
                    'attempt_count' => 0,
                    'next_attempt_at' => $expiresAt,
                    'lease_token' => $token,
                    'lease_expires_at' => $expiresAt,
                    'last_error_code' => null,
                    'file_created_at' => $now,
                    'completed_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $reservation = DB::table('orphan_file_cleanups')
                    ->where('disk', $disk)
                    ->where('relative_path', $relativePath)
                    ->lockForUpdate()
                    ->first();
                $accountTask = DB::table('account_deletion_file_cleanups')->where('disk', $disk)->where('relative_path', $relativePath)->orderBy('id')->lockForUpdate()->first();
                if ($accountTask !== null) {
                    if ($inserted > 0 && $reservation !== null) DB::table('orphan_file_cleanups')->where('id', $reservation->id)->delete();
                    return null;
                }

                $valid = $reservation !== null
                    && $reservation->status === 'manual_review'
                    && $reservation->last_error_code === null
                    && (int) $reservation->owner_user_id === $ownerUserId
                    && is_string($reservation->lease_token)
                    && hash_equals($reservation->lease_token, $token)
                    ? $token
                    : null;
                if ($valid !== null) {
                    $this->recordLedger($disk, $relativePath, $ownerUserId, 'reserved');
                }

                return $valid;
            }, attempts: 3);
        } catch (Throwable) {
            return null;
        }
    }

    /** Make an upload reservation eligible for cleanup after its upload failed. */
    public function activateReservation(string $disk, string $relativePath, string $token, int $ownerUserId): bool
    {
        try {
            return DB::transaction(function () use ($disk, $relativePath, $token, $ownerUserId): bool {
                $user = User::query()->whereKey($ownerUserId)->lockForUpdate()->firstOrFail();
                $coordination = $this->coordination->lock();
                if ($user->isDeletionPending() || $coordination->active_deletion_run_id !== null) {
                    return false;
                }
                $reservation = DB::table('orphan_file_cleanups')
                    ->where('disk', $disk)
                    ->where('relative_path', $relativePath)
                    ->lockForUpdate()
                    ->first();
                DB::table('account_deletion_file_cleanups')->where('disk', $disk)->where('relative_path', $relativePath)->orderBy('id')->lockForUpdate()->get(['id']);

                if ($reservation === null
                    || $reservation->status !== 'manual_review'
                    || $reservation->last_error_code !== null
                    || ! is_string($reservation->lease_token)
                    || (int) $reservation->owner_user_id !== $ownerUserId
                    || ! hash_equals($reservation->lease_token, $token)) {
                    return false;
                }

                DB::table('orphan_file_cleanups')->where('id', $reservation->id)->update([
                    'status' => 'pending',
                    'next_attempt_at' => now(),
                    'lease_token' => null,
                    'lease_expires_at' => null,
                    'updated_at' => now(),
                ]);

                $this->recordLedger($disk, $relativePath, $ownerUserId, 'orphan_pending');

                return true;
            }, attempts: 3);
        } catch (Throwable) {
            return false;
        }
    }

    /** Remove the reservation atomically with creation of its durable file record. */
    public function completeReservation(string $disk, string $relativePath, string $token, int $ownerUserId): bool
    {
        try {
            return DB::transaction(function () use ($disk, $relativePath, $token, $ownerUserId): bool {
                User::query()->whereKey($ownerUserId)->lockForUpdate()->firstOrFail();
                $this->coordination->lock();
                $reservation = DB::table('orphan_file_cleanups')
                    ->where('disk', $disk)
                    ->where('relative_path', $relativePath)
                    ->lockForUpdate()
                    ->first();
                DB::table('account_deletion_file_cleanups')->where('disk', $disk)->where('relative_path', $relativePath)->orderBy('id')->lockForUpdate()->get(['id']);

                if ($reservation === null
                    || $reservation->status !== 'manual_review'
                    || $reservation->last_error_code !== null
                    || (int) $reservation->owner_user_id !== $ownerUserId
                    || ! is_string($reservation->lease_token)
                    || ! hash_equals($reservation->lease_token, $token)) {
                    return false;
                }

                DB::table('orphan_file_cleanups')->where('id', $reservation->id)->delete();
                $this->recordLedger($disk, $relativePath, $ownerUserId, 'referenced');

                return true;
            }, attempts: 3);
        } catch (Throwable) {
            return false;
        }
    }

    /** Caller holds Coordination and the path-keyed Orphan row lock. */
    public function recordLedger(string $disk, string $path, ?int $ownerUserId, string $state, ?string $referenceType = null, ?int $referenceId = null): void
    {
        $hash = hash('sha256', $path);
        $row = DB::table('storage_inventory_path_ledger')
            ->where('disk', $disk)->where('relative_path', $path)->lockForUpdate()->first();

        if ($row !== null && ! hash_equals((string) $row->path_hash, $hash)) {
            throw new RuntimeException('Storage path hash collision detected; refusing to mutate inventory ledger.');
        }
        if (DB::table('storage_inventory_path_ledger')->where('disk', $disk)->where('path_hash', $hash)->where('relative_path', '!=', $path)->exists()) {
            throw new RuntimeException('Storage path hash collision detected; refusing to mutate inventory ledger.');
        }

        $values = [
            'path_hash' => $hash,
            'owner_user_id' => $ownerUserId ?? ($row->owner_user_id ?? null),
            'state' => $state,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'changed_at' => now(),
            'updated_at' => now(),
        ];

        if ($row === null) {
            DB::table('storage_inventory_path_ledger')->insert($values + [
                'disk' => $disk, 'relative_path' => $path, 'created_at' => now(),
            ]);
        } else {
            DB::table('storage_inventory_path_ledger')->where('id', $row->id)->update($values);
        }

        $generationId = DB::table('storage_coordination')->where('id', 1)->value('active_generation_id');
        if ($generationId !== null && DB::table('storage_inventory_generations')->where('id', $generationId)->where('status', 'scanning')->exists()) {
            $classification = match ($state) {
                'reserved' => 'reserved',
                'referenced' => 'referenced',
                'deleted_verified' => 'stale_file',
                'absence_verified' => 'stale_file',
                'unknown' => 'unknown',
                default => 'orphan_task',
            };
            $entry = DB::table('storage_inventory_entries')
                ->where('generation_id', $generationId)->where('disk', $disk)->where('relative_path', $path)
                ->lockForUpdate()->first();
            $pathCollision = DB::table('storage_inventory_entries')->where('generation_id', $generationId)->where('disk', $disk)->where('path_hash', $hash)->where('relative_path', '!=', $path)->exists();
            $directoryHash = hash('sha256', dirname($path));
            $directoryCollision = DB::table('storage_inventory_entries')->where('generation_id', $generationId)->where('disk', $disk)->where('directory_hash', $directoryHash)->get(['relative_path'])->contains(
                fn (object $candidate): bool => dirname((string) $candidate->relative_path) !== dirname($path),
            );
            if ($pathCollision || $directoryCollision) {
                throw new RuntimeException('Storage inventory hash collision detected; refusing path mutation.');
            }
            $snapshot = [
                'path_hash' => $hash,
                'directory_hash' => $directoryHash,
                'classification' => $classification,
                'owner_user_id' => $ownerUserId ?? ($entry->owner_user_id ?? null),
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'last_seen_at' => now(),
                'updated_at' => now(),
            ];
            if ($entry === null) {
                DB::table('storage_inventory_entries')->insert($snapshot + [
                    'generation_id' => $generationId, 'disk' => $disk,
                    'relative_path' => $path, 'created_at' => now(),
                ]);
            } else {
                if (! hash_equals((string) $entry->path_hash, $hash)) {
                    throw new RuntimeException('Storage path hash collision detected in the active inventory generation.');
                }
                DB::table('storage_inventory_entries')->where('id', $entry->id)->update($snapshot);
            }
        }
    }

    public function isSafePath(string $disk, string $relativePath): bool
    {
        if ($relativePath === ''
            || strlen($relativePath) > 255
            || str_contains($relativePath, "\0")
            || str_contains($relativePath, '\\')
            || str_starts_with($relativePath, '/')
            || preg_match('/\A[A-Za-z]:/', $relativePath) === 1
            || preg_match('~(?:\A|/)\.\.(?:/|\z)~', $relativePath) === 1) {
            return false;
        }

        if ($disk === 'profile_photos') {
            return preg_match(
                '~\A[1-9][0-9]*/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.webp\z~i',
                $relativePath,
            ) === 1;
        }

        if ($disk === 'identity_documents') {
            return preg_match(
                '~\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.(?:jpg|png|pdf)\z~i',
                $relativePath,
            ) === 1;
        }

        return false;
    }
}
