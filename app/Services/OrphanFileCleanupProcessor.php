<?php

namespace App\Services;

use App\Models\IdentityVerificationDocument;
use App\Models\ProfilePhoto;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Closure;
use Throwable;

final class OrphanFileCleanupProcessor
{
    private const BATCH_SIZE = 200;

    private const MAX_ATTEMPTS = 10;

    private const LEASE_SECONDS = 900;

    /** @var Closure(): string */
    private Closure $platformFamily;

    /** @var Closure(string, string): bool */
    private Closure $storageDelete;

    public function __construct(
        private readonly OrphanFileCleanupService $cleanup,
        private readonly StorageCoordinationService $coordination,
        ?Closure $platformFamily = null,
        ?Closure $storageDelete = null,
    ) {
        $this->platformFamily = $platformFamily ?? static fn (): string => PHP_OS_FAMILY;
        $this->storageDelete = $storageDelete ?? static fn (string $disk, string $path): bool => Storage::disk($disk)->delete($path);
    }

    /** A native Windows handle-based deleter is not installed in this deployment. */
    public function supportsDeletionForPlatform(string $platformFamily): bool
    {
        return $platformFamily !== 'Windows';
    }

    /** @return array{processed: int, completed: int, failed: int, manual_review: int} */
    public function processDueTasks(): array
    {
        $ids = DB::table('orphan_file_cleanups')
            ->whereIn('status', ['pending', 'failed', 'processing'])
            ->where('next_attempt_at', '<=', now())
            ->orderBy('id')
            ->limit(self::BATCH_SIZE)
            ->pluck('id');

        $result = ['processed' => 0, 'completed' => 0, 'failed' => 0, 'manual_review' => 0];

        foreach ($ids as $id) {
            $outcome = $this->process((int) $id);
            if ($outcome === null) {
                continue;
            }

            $result['processed']++;
            $result[$outcome]++;
        }

        return $result;
    }

    private function process(int $taskId): ?string
    {
        $leaseToken = (string) Str::uuid();
        $candidate = DB::table('orphan_file_cleanups')->where('id', $taskId)->first(['owner_user_id']);
        $ownerId = $candidate?->owner_user_id === null ? null : (int) $candidate->owner_user_id;

        $task = DB::transaction(function () use ($taskId, $leaseToken, $ownerId): ?array {
            if ($ownerId !== null) User::query()->whereKey($ownerId)->lockForUpdate()->first();
            $coordination = $this->coordination->lock();
            $locked = DB::table('orphan_file_cleanups')
                ->where('id', $taskId)
                ->lockForUpdate()
                ->first();

            if ($locked === null
                || ! in_array($locked->status, ['pending', 'failed', 'processing'], true)
                || Carbon::parse($locked->next_attempt_at)->isFuture()) {
                return null;
            }

            // Account deletion has a separate mandatory outbox. Lock the
            // path-keyed row first, then refuse work while that outbox owns it.
            $accountTasks = DB::table('account_deletion_file_cleanups')
                ->where('disk', $locked->disk)
                ->where('relative_path', $locked->relative_path)
                ->where('status', '!=', 'completed')
                ->orderBy('id')->lockForUpdate()->get(['id']);
            if ($accountTasks->isNotEmpty()) {
                if ($locked->status === 'processing') {
                    $referenced = $locked->disk === 'profile_photos'
                        ? ProfilePhoto::query()->where('path', $locked->relative_path)->exists()
                        : IdentityVerificationDocument::query()->where('storage_path', $locked->relative_path)->exists();
                    if ($referenced) {
                        DB::table('orphan_file_cleanups')->where('id', $taskId)->update([
                            'status' => 'manual_review', 'next_attempt_at' => now(),
                            'lease_token' => null, 'lease_expires_at' => null,
                            'last_error_code' => 'file_still_referenced', 'updated_at' => now(),
                        ]);
                    }
                }
                return null;
            }

            $attempt = (int) $locked->attempt_count + 1;
            DB::table('orphan_file_cleanups')->where('id', $taskId)->update([
                'status' => 'processing',
                'attempt_count' => $attempt,
                'next_attempt_at' => now()->addSeconds(self::LEASE_SECONDS),
                'lease_token' => $leaseToken,
                'lease_expires_at' => now()->addSeconds(self::LEASE_SECONDS),
                'last_error_code' => null,
                'updated_at' => now(),
            ]);

            return [
                'id' => $taskId,
                'disk' => (string) $locked->disk,
                'path' => (string) $locked->relative_path,
                'attempt' => $attempt,
                'owner_id' => $ownerId,
            ];
        }, attempts: 3);

        if ($task === null) {
            return null;
        }

        $preflight = $this->verifyUnreferencedAndRenewLease($task, $leaseToken);
        if ($preflight !== 'ready') {
            return $preflight === 'referenced' ? 'manual_review' : null;
        }

        // No storage I/O occurs while a database transaction is open.
        $errorCode = $this->deleteAndVerify($task['disk'], $task['path']);

        $ownerId = $task['owner_id'];
        return DB::transaction(function () use ($task, $leaseToken, $errorCode, $ownerId): ?string {
            if ($ownerId !== null) User::query()->whereKey($ownerId)->lockForUpdate()->first();
            $coordination = $this->coordination->lock();
            $locked = DB::table('orphan_file_cleanups')
                ->where('id', $task['id'])
                ->lockForUpdate()
                ->first();

            if ($locked === null
                || $locked->status !== 'processing'
                || ! is_string($locked->lease_token)
                || ! hash_equals($locked->lease_token, $leaseToken)) {
                return null;
            }
            DB::table('account_deletion_file_cleanups')->where('disk', $task['disk'])->where('relative_path', $task['path'])->orderBy('id')->lockForUpdate()->get(['id']);

            $now = now();
            if (in_array($errorCode, ['deleted_verified', 'absence_verified'], true)) {
                DB::table('orphan_file_cleanups')->where('id', $task['id'])->update([
                    'status' => 'completed',
                    'next_attempt_at' => $now,
                    'lease_token' => null,
                    'lease_expires_at' => null,
                    'last_error_code' => null,
                    'completed_at' => $now,
                    'updated_at' => $now,
                ]);
                $this->cleanup->recordLedger($task['disk'], $task['path'], $ownerId, $errorCode);

                return 'completed';
            }

            $manualReview = (int) $locked->attempt_count >= self::MAX_ATTEMPTS;
            DB::table('orphan_file_cleanups')->where('id', $task['id'])->update([
                'status' => $manualReview ? 'manual_review' : 'failed',
                'next_attempt_at' => $manualReview
                    ? $now
                    : $now->addSeconds($this->backoffSeconds((int) $locked->attempt_count)),
                'lease_token' => null,
                'lease_expires_at' => null,
                'last_error_code' => $errorCode,
                'completed_at' => null,
                'updated_at' => $now,
            ]);

            return $manualReview ? 'manual_review' : 'failed';
        }, attempts: 3);
    }

    /**
     * Check references and refresh the lease before touching storage. A DB error
     * leaves the task processing until lease expiry and prevents file deletion.
     *
     * @param  array{id: int, disk: string, path: string, attempt: int}  $task
     */
    private function verifyUnreferencedAndRenewLease(array $task, string $leaseToken): string
    {
        try {
            $ownerId = $task['owner_id'];
            return DB::transaction(function () use ($task, $leaseToken, $ownerId): string {
                if ($ownerId !== null) User::query()->whereKey($ownerId)->lockForUpdate()->first();
                $coordination = $this->coordination->lock();
                $locked = DB::table('orphan_file_cleanups')
                    ->where('id', $task['id'])
                    ->lockForUpdate()
                    ->first();

                if ($locked === null
                    || $locked->status !== 'processing'
                    || ! is_string($locked->lease_token)
                    || ! hash_equals($locked->lease_token, $leaseToken)) {
                    return 'stale';
                }
                DB::table('account_deletion_file_cleanups')->where('disk', $task['disk'])->where('relative_path', $task['path'])->orderBy('id')->lockForUpdate()->get(['id']);

                $accountTasks = DB::table('account_deletion_file_cleanups')
                    ->where('disk', $task['disk'])
                    ->where('relative_path', $task['path'])
                    ->where('status', '!=', 'completed')
                    ->orderBy('id')->lockForUpdate()->get(['id']);
                if ($accountTasks->isNotEmpty()) {
                    $isReferenced = match ($task['disk']) {
                        'profile_photos' => ProfilePhoto::query()->where('path', $task['path'])->exists(),
                        'identity_documents' => IdentityVerificationDocument::query()->where('storage_path', $task['path'])->exists(),
                        default => true,
                    };
                    if ($isReferenced) {
                        DB::table('orphan_file_cleanups')->where('id', $task['id'])->update([
                            'status' => 'manual_review', 'next_attempt_at' => now(),
                            'lease_token' => null, 'lease_expires_at' => null,
                            'last_error_code' => 'file_still_referenced', 'updated_at' => now(),
                        ]);
                        return 'referenced';
                    }
                    return 'stale';
                }

                $isReferenced = match ($task['disk']) {
                    'profile_photos' => ProfilePhoto::query()->where('path', $task['path'])->exists(),
                    'identity_documents' => IdentityVerificationDocument::query()
                        ->where('storage_path', $task['path'])
                        ->exists(),
                    default => false,
                };

                if ($isReferenced) {
                    DB::table('orphan_file_cleanups')->where('id', $task['id'])->update([
                        'status' => 'manual_review',
                        'next_attempt_at' => now(),
                        'lease_token' => null,
                        'lease_expires_at' => null,
                        'last_error_code' => 'file_still_referenced',
                        'updated_at' => now(),
                    ]);

                    return 'referenced';
                }

                $leaseUntil = now()->addSeconds(self::LEASE_SECONDS);
                DB::table('orphan_file_cleanups')->where('id', $task['id'])->update([
                    'next_attempt_at' => $leaseUntil,
                    'lease_expires_at' => $leaseUntil,
                    'updated_at' => now(),
                ]);

                return 'ready';
            }, attempts: 3);
        } catch (Throwable) {
            return 'database_unavailable';
        }
    }

    /** Returns a verified terminal state or an error code. */
    private function deleteAndVerify(string $diskName, string $relativePath): ?string
    {
        // No filesystem inspection or Storage operation is safe on Windows
        // without a native handle-based deleter.
        if (! $this->supportsDeletionForPlatform(($this->platformFamily)())) {
            return 'storage_state_unknown';
        }

        if (! $this->cleanup->isSafePath($diskName, $relativePath)) {
            return 'invalid_path';
        }

        $diskConfig = config("filesystems.disks.{$diskName}");
        if (! is_array($diskConfig) || ($diskConfig['driver'] ?? null) !== 'local'
            || ! is_string($diskConfig['root'] ?? null)) {
            return 'invalid_disk';
        }

        try {
            $root = realpath($diskConfig['root']);
            if ($root === false
                || ! is_dir($root)
                || ! is_readable($root)
                || ! $this->canAccessDirectory($root)) {
                return 'storage_state_unknown';
            }
            if (! $this->hasTrustedStorageMarker($diskConfig, $root)) {
                return 'storage_state_unknown';
            }

            $referenced = match ($diskName) {
                'profile_photos' => ProfilePhoto::query()->where('path', $relativePath)->exists(),
                'identity_documents' => IdentityVerificationDocument::query()->where('storage_path', $relativePath)->exists(),
                default => true,
            };
            if ($referenced) return 'storage_state_unknown';

            $pathState = $this->inspectLocalPath($root, $relativePath);
            if ($pathState['error'] !== null) {
                return $pathState['error'];
            }
            if ($pathState['path'] === null) {
                return $this->hasTrustedStorageMarker($diskConfig, $root)
                    ? 'absence_verified'
                    : 'storage_state_unknown';
            }

            if (! is_writable(dirname($pathState['path']))) {
                return 'storage_unavailable';
            }

            if (! ($this->storageDelete)($diskName, $relativePath)) {
                return 'delete_failed';
            }

            $verified = $this->inspectLocalPath($root, $relativePath);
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

    /** @return array{path: string|null, error: string|null} */
    private function inspectLocalPath(string $root, string $relativePath): array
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
            if ($resolved === false || ! $this->isWithinRoot($root, $resolved)) {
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
        if ($resolved === false || ! $this->isWithinRoot($root, $resolved)) {
            return ['path' => null, 'error' => 'invalid_path'];
        }

        return ['path' => $resolved, 'error' => null];
    }

    private function isWithinRoot(string $root, string $path): bool
    {
        $root = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $prefix = DIRECTORY_SEPARATOR === '\\' ? strtolower($root) : $root;
        $candidate = DIRECTORY_SEPARATOR === '\\' ? strtolower($path) : $path;

        return str_starts_with($candidate, $prefix);
    }

    private function canAccessDirectory(string $directory): bool
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return is_executable($directory);
        }

        $handle = @opendir($directory);
        if ($handle === false) return false;
        try {
            return is_string(@readdir($handle));
        } finally {
            closedir($handle);
        }
    }

    private function backoffSeconds(int $attempt): int
    {
        return min(86400, 60 * (2 ** min(max($attempt - 1, 0), 10)));
    }
}
