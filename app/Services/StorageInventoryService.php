<?php

namespace App\Services;

use App\Models\StorageCoordination;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/** Durable, resumable inventory for the two private storage disks. */
final class StorageInventoryService
{
    private const BATCH_SIZE = 250;

    public function __construct(
        private readonly StorageCoordinationService $coordination,
        private readonly OrphanFileCleanupService $cleanup,
    ) {}

    /** @return array<string, array{status:string, scanned:int, queued:int, referenced:int, existing:int, recent:int}> */
    public function reconcile(): array
    {
        try {
            $fingerprints = [
                'profile_photos' => $this->rootFingerprint('profile_photos'),
                'identity_documents' => $this->rootFingerprint('identity_documents'),
            ];
        } catch (Throwable) {
            $this->invalidateBaseline('storage_state_unknown');
            return $this->result('storage_state_unknown');
        }
        try {
            $generationId = $this->startOrResumeGeneration($fingerprints);
        } catch (Throwable) {
            $this->invalidateBaseline('database_unavailable');
            return $this->result('database_unavailable');
        }
        if ($generationId === null) {
            return $this->result('coordination_busy');
        }

        $result = [];
        foreach (['profile_photos', 'identity_documents'] as $disk) {
            $result[$disk] = ['status' => 'ok', 'scanned' => 0, 'queued' => 0, 'referenced' => 0, 'existing' => 0, 'recent' => 0];
            foreach (['storage', 'references'] as $kind) {
                try {
                    $batch = $kind === 'storage'
                        ? $this->storageBatch($disk, $generationId)
                        : $this->referenceBatch($disk, $generationId);
                    $result[$disk]['scanned'] += $batch['scanned'];
                    $result[$disk]['queued'] += $batch['queued'];
                    $result[$disk]['referenced'] += $batch['referenced'];
                    $result[$disk]['existing'] += $batch['existing'];
                    if ($batch['status'] !== 'ok') {
                        $result[$disk]['status'] = $batch['status'];
                    }
                } catch (Throwable) {
                    $result[$disk]['status'] = 'inventory_state_unknown';
                    $this->invalidateBaseline('inventory_state_unknown');
                    break;
                }
            }
        }

        $this->finishIfComplete($generationId);

        return $result;
    }

    public function isReady(): bool
    {
        $coordination = StorageCoordination::query()->find(1);
        if (! $this->isDatabaseReady($coordination)) return false;
        try {
            foreach (['profile_photos', 'identity_documents'] as $disk) {
                $stored = DB::table('storage_inventory_directory_cursors')->where('generation_id', $coordination->last_complete_generation_id)->where('disk', $disk)->where('scan_kind', 'storage')->value('root_fingerprint');
                if (! is_string($stored) || ! hash_equals($stored, $this->rootFingerprint($disk))) return false;
            }
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    public function isDatabaseReady(?StorageCoordination $coordination = null): bool
    {
        $coordination ??= StorageCoordination::query()->find(1);
        if ($coordination === null || ! $coordination->baseline_ready || $coordination->last_complete_generation_id === null) return false;

        return DB::table('storage_inventory_generations')
            ->where('id', $coordination->last_complete_generation_id)
            ->where('status', 'completed')
            ->exists()
            && DB::table('storage_inventory_directory_cursors')
                ->where('generation_id', $coordination->last_complete_generation_id)
                ->where('status', 'completed')
                ->count() === 4;
    }

    /** Caller holds Coordination and the path-keyed Orphan row lock. */
    public function recordLedger(string $disk, string $path, ?int $ownerId, string $state, ?string $referenceType = null, ?int $referenceId = null): void
    {
        $this->cleanup->recordLedger($disk, $path, $ownerId, $state, $referenceType, $referenceId);
    }

    public function assertStorageHealthy(string $disk, ?string $path = null): void
    {
        $this->trustedRoot($disk);
        if ($path !== null && (! $this->cleanup->isSafePath($disk, $path) || ! $this->inspectReferencePath($disk, $path))) {
            throw new RuntimeException('Uploaded private file could not be verified on the configured disk.');
        }
    }

    private function startOrResumeGeneration(array $fingerprints): ?int
    {
        return DB::transaction(function () use ($fingerprints): ?int {
            $coordination = $this->coordination->lock();
            if ($coordination->active_deletion_run_id !== null) {
                return null;
            }

            if ($coordination->active_generation_id !== null) {
                $generation = DB::table('storage_inventory_generations')
                    ->where('id', $coordination->active_generation_id)
                    ->where('status', 'scanning')
                    ->first();
                if ($generation !== null) {
                    foreach (['profile_photos', 'identity_documents'] as $disk) {
                        $stored = DB::table('storage_inventory_directory_cursors')->where('generation_id', $generation->id)->where('disk', $disk)->value('root_fingerprint');
                        if (! is_string($stored) || ! hash_equals($stored, $fingerprints[$disk])) {
                            DB::table('storage_inventory_generations')->where('id', $generation->id)->update(['status' => 'manual_review', 'last_error_code' => 'storage_root_changed', 'updated_at' => now()]);
                            $coordination->active_generation_id = null;
                            $coordination->baseline_ready = false;
                            $coordination->save();
                            return null;
                        }
                    }
                    return (int) $generation->id;
                }
            }

            $now = now();
            $id = DB::table('storage_inventory_generations')->insertGetId([
                'status' => 'scanning', 'started_at' => $now, 'completed_at' => null,
                'last_error_code' => null, 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach (['profile_photos', 'identity_documents'] as $disk) {
                foreach (['storage', 'references'] as $kind) {
                    DB::table('storage_inventory_directory_cursors')->insert([
                        'generation_id' => $id, 'disk' => $disk, 'scan_kind' => $kind,
                        'cursor_path' => null, 'cursor_hash' => null, 'status' => 'pending',
                        'root_fingerprint' => $fingerprints[$disk],
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
            $coordination->active_generation_id = $id;
            $coordination->baseline_ready = false;
            $coordination->save();

            return (int) $id;
        }, attempts: 3);
    }

    /** @return array{status:string,scanned:int,queued:int,referenced:int,existing:int} */
    private function storageBatch(string $disk, int $generationId): array
    {
        $cursor = $this->cursor($generationId, $disk, 'storage');
        if ($cursor === null || $cursor->status === 'completed') {
            return $this->emptyBatch();
        }
        $this->assertCursor($cursor, $disk);
        $paths = $this->listPaths($disk);
        $page = [];
        foreach ($paths as $path) {
            if ($cursor->cursor_path !== null && strcmp($path, (string) $cursor->cursor_path) <= 0) {
                continue;
            }
            $page[] = $path;
            if (count($page) >= self::BATCH_SIZE) {
                break;
            }
        }

        $counts = $this->emptyBatch();
        foreach ($page as $path) {
            $classification = $this->classifyPath($disk, $path);
            if ($classification['kind'] === 'unreferenced_ownerless') {
                $queued = $this->registerOwnerlessOrphan($disk, $path, $classification['modified_at']);
                if (! $queued) {
                    return array_replace($counts, ['status' => 'coordination_busy']);
                }
                $classification['kind'] = 'orphan_task';
                $counts['queued']++;
            } elseif ($classification['kind'] === 'referenced') {
                $counts['referenced']++;
            } else {
                $counts['existing']++;
            }
            if (! $this->recordEntryAndLedger($generationId, $disk, $path, $classification)) {
                return array_replace($counts, ['status' => 'coordination_busy']);
            }
            $counts['scanned']++;
        }

        $finished = count($page) < self::BATCH_SIZE;
        $this->advanceCursor($generationId, $disk, 'storage', $page === [] ? null : end($page), $finished);
        return array_replace($counts, ['status' => 'ok']);
    }

    /** @return array{status:string,scanned:int,queued:int,referenced:int,existing:int} */
    private function referenceBatch(string $disk, int $generationId): array
    {
        $cursor = $this->cursor($generationId, $disk, 'references');
        if ($cursor === null || $cursor->status === 'completed') {
            return $this->emptyBatch();
        }
        $this->assertCursor($cursor, $disk);
        $query = $disk === 'profile_photos'
            ? DB::table('profile_photos as ref')->leftJoin('users as u', 'u.id', '=', 'ref.user_id')
                ->selectRaw("ref.id as ref_id, ref.path as path, ref.user_id as owner_id, 'profile_photo' as ref_type")
            : DB::table('identity_verification_documents as ref')
                ->leftJoin('identity_verification_requests as req', 'req.id', '=', 'ref.verification_request_id')
                ->leftJoin('users as u', 'u.id', '=', 'req.user_id')
                ->selectRaw("ref.id as ref_id, ref.storage_path as path, req.user_id as owner_id, 'identity_document' as ref_type");
        if ($cursor->cursor_id !== null) {
            $query->where('ref.id', '>', $cursor->cursor_id);
        }
        $rows = $query->orderBy('ref.id')->limit(self::BATCH_SIZE)->get();
        $counts = $this->emptyBatch();
        foreach ($rows as $row) {
            if (! $this->cleanup->isSafePath($disk, (string) $row->path)) throw new RuntimeException('Invalid database storage reference path.');
            $exists = $this->inspectReferencePath($disk, (string) $row->path);
            $classification = [
                'kind' => ! $exists ? 'reference_missing' : ($row->owner_id === null ? 'unknown' : 'referenced'),
                'owner_id' => $row->owner_id === null ? null : (int) $row->owner_id,
                'reference_type' => (string) $row->ref_type,
                'reference_id' => (int) $row->ref_id,
                'modified_at' => null,
                'state' => $exists && $row->owner_id !== null ? 'referenced' : 'unknown',
            ];
            if (! $this->recordEntryAndLedger($generationId, $disk, (string) $row->path, $classification)) {
                return array_replace($counts, ['status' => 'storage_state_unknown']);
            }
            if ($exists) {
                $counts['referenced']++;
            } else {
                $counts['existing']++;
            }
            $counts['scanned']++;
        }
        $lastPath = $rows->isEmpty() ? null : (string) $rows->last()->path;
        $lastId = $rows->isEmpty() ? null : (int) $rows->last()->ref_id;
        $this->advanceCursor($generationId, $disk, 'references', $lastPath, $rows->count() < self::BATCH_SIZE, $lastId);

        return array_replace($counts, ['status' => 'ok']);
    }

    /** @return array{kind:string,owner_id:int|null,reference_type:string|null,reference_id:int|null,modified_at:int|null,state:string} */
    private function classifyPath(string $disk, string $path): array
    {
        if (! $this->inspectReferencePath($disk, $path)) {
            throw new RuntimeException('A scanned storage path disappeared or could not be verified.');
        }
        $reference = $disk === 'profile_photos'
            ? DB::table('profile_photos as ref')->leftJoin('users as u', 'u.id', '=', 'ref.user_id')->where('ref.path', $path)->first(['ref.id as id', 'ref.user_id as owner_id'])
            : DB::table('identity_verification_documents as ref')->leftJoin('identity_verification_requests as req', 'req.id', '=', 'ref.verification_request_id')->where('ref.storage_path', $path)->first(['ref.id as id', 'req.user_id as owner_id']);
        if ($reference !== null) {
            return ['kind' => $reference->owner_id === null ? 'unknown' : 'referenced', 'owner_id' => $reference->owner_id === null ? null : (int) $reference->owner_id, 'reference_type' => $disk === 'profile_photos' ? 'profile_photo' : 'identity_document', 'reference_id' => (int) $reference->id, 'modified_at' => null, 'state' => $reference->owner_id === null ? 'unknown' : 'referenced'];
        }
        $orphan = DB::table('orphan_file_cleanups')->where('disk', $disk)->where('relative_path', $path)->first();
        if ($orphan !== null) {
            if ($orphan->status === 'completed') {
                return ['kind' => 'unknown', 'owner_id' => $orphan->owner_user_id === null ? null : (int) $orphan->owner_user_id, 'reference_type' => null, 'reference_id' => null, 'modified_at' => null, 'state' => 'unknown'];
            }
            $reservation = $orphan->status === 'manual_review' && $orphan->last_error_code === null && $orphan->lease_token !== null;
            return ['kind' => $reservation ? 'reserved' : 'orphan_task', 'owner_id' => $orphan->owner_user_id === null ? null : (int) $orphan->owner_user_id, 'reference_type' => null, 'reference_id' => null, 'modified_at' => null, 'state' => $reservation ? 'reserved' : 'orphan_pending'];
        }
        $accountTask = DB::table('account_deletion_file_cleanups')->where('disk', $disk)->where('relative_path', $path)->first(['status']);
        if ($accountTask !== null) {
            $complete = $accountTask->status === 'completed';
            return ['kind' => $complete ? 'unknown' : 'orphan_task', 'owner_id' => null, 'reference_type' => null, 'reference_id' => null, 'modified_at' => null, 'state' => $complete ? 'unknown' : 'account_pending'];
        }
        $modified = @filemtime($this->absolutePath($disk, $path));
        if ($modified === false) {
            throw new RuntimeException('Storage modification time is unknown.');
        }
        return ['kind' => 'unreferenced_ownerless', 'owner_id' => null, 'reference_type' => null, 'reference_id' => null, 'modified_at' => $modified, 'state' => 'orphan_pending'];
    }

    private function registerOwnerlessOrphan(string $disk, string $path, ?int $modifiedAt): bool
    {
        return DB::transaction(function () use ($disk, $path, $modifiedAt): bool {
            $coordination = $this->coordination->lock();
            if ($coordination->active_deletion_run_id !== null) {
                return false;
            }
            $orphan = DB::table('orphan_file_cleanups')->where('disk', $disk)->where('relative_path', $path)->lockForUpdate()->first();
            if ($orphan !== null) {
                return true;
            }
            $accountTask = DB::table('account_deletion_file_cleanups')->where('disk', $disk)->where('relative_path', $path)->orderBy('id')->lockForUpdate()->first();
            if ($accountTask !== null) {
                return false;
            }
            return $this->cleanup->enqueueWithinTransaction($disk, $path, $modifiedAt === null ? null : \Illuminate\Support\Carbon::createFromTimestamp($modifiedAt));
        }, attempts: 3);
    }

    private function recordEntryAndLedger(int $generationId, string $disk, string $path, array $classification): bool
    {
        return DB::transaction(function () use ($generationId, $disk, $path, $classification): bool {
            if ($classification['owner_id'] !== null) {
                User::query()->whereKey($classification['owner_id'])->lockForUpdate()->firstOrFail();
            }
            $coordination = $this->coordination->lock();
            if ($coordination->active_deletion_run_id !== null
                || (int) $coordination->active_generation_id !== $generationId
                || ! DB::table('storage_inventory_generations')->where('id', $generationId)->where('status', 'scanning')->exists()) {
                return false;
            }
            $orphan = DB::table('orphan_file_cleanups')->where('disk', $disk)->where('relative_path', $path)->lockForUpdate()->first();
            DB::table('account_deletion_file_cleanups')->where('disk', $disk)->where('relative_path', $path)->orderBy('id')->lockForUpdate()->get();
            $hash = hash('sha256', $path);
            $directoryHash = hash('sha256', dirname($path));
            $pathCollision = DB::table('storage_inventory_entries')->where('generation_id', $generationId)->where('disk', $disk)->where('path_hash', $hash)->where('relative_path', '!=', $path)->exists();
            $directoryCollision = DB::table('storage_inventory_entries')->where('generation_id', $generationId)->where('disk', $disk)->where('directory_hash', $directoryHash)->get(['relative_path'])->contains(fn (object $candidate): bool => dirname((string) $candidate->relative_path) !== dirname($path));
            if ($pathCollision || $directoryCollision) {
                DB::table('storage_inventory_generations')->where('id', $generationId)->update(['status' => 'manual_review', 'last_error_code' => 'inventory_hash_collision', 'updated_at' => now()]);
                $coordination->baseline_ready = false;
                $coordination->active_generation_id = null;
                $coordination->save();
                return false;
            }
            $oldEntry = DB::table('storage_inventory_entries')->where('generation_id', $generationId)->where('disk', $disk)->where('relative_path', $path)->lockForUpdate()->first();
            if ($oldEntry !== null && (! hash_equals((string) $oldEntry->path_hash, $hash)
                || ($oldEntry->directory_hash !== null && ! hash_equals((string) $oldEntry->directory_hash, hash('sha256', dirname($path)))))) {
                DB::table('storage_inventory_generations')->where('id', $generationId)->update(['status' => 'manual_review', 'last_error_code' => 'inventory_hash_collision', 'updated_at' => now()]);
                $coordination->baseline_ready = false;
                $coordination->active_generation_id = null;
                $coordination->save();
                return false;
            }
            $kind = $classification['kind'];
            if ($orphan !== null) {
                if ($orphan->status === 'completed') {
                    $kind = 'unknown';
                    $classification['state'] = 'unknown';
                } else {
                $reservation = $orphan->status === 'manual_review' && $orphan->last_error_code === null && $orphan->lease_token !== null;
                $kind = $reservation ? 'reserved' : 'orphan_task';
                $classification['owner_id'] = $orphan->owner_user_id === null ? $classification['owner_id'] : (int) $orphan->owner_user_id;
                $classification['state'] = $reservation ? 'reserved' : 'orphan_pending';
                }
            }
            $entry = [
                'path_hash' => $hash, 'directory_hash' => $directoryHash,
                'classification' => $kind, 'owner_user_id' => $classification['owner_id'],
                'reference_type' => $classification['reference_type'], 'reference_id' => $classification['reference_id'],
                'last_seen_at' => now(), 'updated_at' => now(),
            ];
            if ($oldEntry === null) {
                DB::table('storage_inventory_entries')->insert($entry + ['generation_id' => $generationId, 'disk' => $disk, 'relative_path' => $path, 'created_at' => now()]);
            } else {
                DB::table('storage_inventory_entries')->where('id', $oldEntry->id)->update($entry);
            }
            $this->recordLedger($disk, $path, $classification['owner_id'], $classification['state'], $classification['reference_type'], $classification['reference_id']);
            return true;
        }, attempts: 3);
    }

    private function advanceCursor(int $generationId, string $disk, string $kind, ?string $path, bool $finished, ?int $cursorId = null): void
    {
        DB::transaction(function () use ($generationId, $disk, $kind, $path, $finished, $cursorId): void {
            $coordination = $this->coordination->lock();
            if ((int) $coordination->active_generation_id !== $generationId || $coordination->active_deletion_run_id !== null) {
                throw new RuntimeException('Inventory generation lost coordination ownership.');
            }
            $cursor = DB::table('storage_inventory_directory_cursors')->where('generation_id', $generationId)->where('disk', $disk)->where('scan_kind', $kind)->lockForUpdate()->first();
            if ($cursor === null) {
                throw new RuntimeException('Durable inventory cursor is missing.');
            }
            if ($path !== null) {
                $hash = hash('sha256', $path);
                if ($cursor->cursor_path !== null && $cursor->cursor_path === $path && ! hash_equals((string) $cursor->cursor_hash, $hash)) {
                    throw new RuntimeException('Durable inventory cursor hash mismatch.');
                }
                $cursor->cursor_path = $path;
                $cursor->cursor_hash = $hash;
            }
            if ($cursorId !== null) $cursor->cursor_id = $cursorId;
            $cursor->status = $finished ? 'completed' : 'scanning';
            $cursor->updated_at = now();
            DB::table('storage_inventory_directory_cursors')->where('id', $cursor->id)->update([
                'cursor_path' => $cursor->cursor_path,
                'cursor_hash' => $cursor->cursor_hash,
                'cursor_id' => $cursor->cursor_id,
                'status' => $cursor->status,
                'updated_at' => $cursor->updated_at,
            ]);
        }, attempts: 3);
    }

    private function finishIfComplete(int $generationId): void
    {
        DB::transaction(function () use ($generationId): void {
            $coordination = $this->coordination->lock();
            if ((int) $coordination->active_generation_id !== $generationId || $coordination->active_deletion_run_id !== null) {
                return;
            }
            $unfinished = DB::table('storage_inventory_directory_cursors')->where('generation_id', $generationId)->where('status', '!=', 'completed')->exists();
            if ($unfinished) {
                return;
            }
            $unresolved = DB::table('storage_inventory_entries')->where('generation_id', $generationId)->whereIn('classification', ['unknown', 'reference_missing'])->exists();
            $status = $unresolved ? 'manual_review' : 'completed';
            DB::table('storage_inventory_generations')->where('id', $generationId)->update(['status' => $status, 'completed_at' => now(), 'last_error_code' => $unresolved ? 'inventory_unresolved_paths' : null, 'updated_at' => now()]);
            if (! $unresolved) {
                $coordination->last_complete_generation_id = $generationId;
                $coordination->baseline_ready = true;
            } else {
                $coordination->baseline_ready = false;
            }
            $coordination->active_generation_id = null;
            $coordination->save();
        }, attempts: 3);
    }

    private function cursor(int $generationId, string $disk, string $kind): ?object
    {
        return DB::table('storage_inventory_directory_cursors')->where('generation_id', $generationId)->where('disk', $disk)->where('scan_kind', $kind)->first();
    }

    /** @return list<string> */
    private function listPaths(string $disk): array
    {
        [$root, $config] = $this->trustedRoot($disk);
        $paths = [];
        $this->walkDirectory($disk, $root, $root, $paths);
        sort($paths, SORT_STRING);
        if (! $this->hasMarker($config, $root)) throw new RuntimeException('Storage marker changed during scan.');
        return $paths;
    }

    private function walkDirectory(string $disk, string $root, string $directory, array &$paths): void
    {
        $children = [];
        foreach (new \DirectoryIterator($directory) as $entry) {
            if (! $entry->isDot()) $children[] = $entry->getPathname();
        }
        sort($children, SORT_STRING);
        foreach ($children as $absolute) {
            clearstatcache(true, $absolute);
            if (is_link($absolute)) throw new RuntimeException('Symlink encountered in private storage inventory.');
            if (is_dir($absolute)) {
                $resolved = realpath($absolute);
                if ($resolved === false || ! $this->withinRoot($root, $resolved)) throw new RuntimeException('Storage directory changed during scan.');
                $this->walkDirectory($disk, $root, $resolved, $paths);
                continue;
            }
            if (! is_file($absolute)) continue;
            if (dirname($absolute) === $root && basename($absolute) === (string) config("filesystems.disks.{$disk}.health_marker")) continue;
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', ltrim(substr($absolute, strlen($root)), DIRECTORY_SEPARATOR));
            if (strlen($relative) > 255 || ! $this->cleanup->isSafePath($disk, $relative)) throw new RuntimeException('Unclassified regular file encountered; inventory remains incomplete.');
            $paths[] = $relative;
        }
    }

    private function inspectReferencePath(string $disk, string $path): bool
    {
        if (! $this->cleanup->isSafePath($disk, $path)) return false;
        [$root, $config] = $this->trustedRoot($disk);
        $absolute = $this->absolutePath($disk, $path);
        clearstatcache(true, $absolute);
        if (is_link($absolute)) throw new RuntimeException('Referenced storage path is a symlink.');
        if (! is_file($absolute) || ! is_readable($absolute)) return false;
        $resolved = realpath($absolute);
        if ($resolved === false || ! $this->withinRoot($root, $resolved) || ! $this->hasMarker($config, $root)) throw new RuntimeException('Referenced storage state is unknown.');
        return true;
    }

    private function absolutePath(string $disk, string $path): string
    {
        $config = config("filesystems.disks.{$disk}");
        return rtrim((string) $config['root'], DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);
    }

    private function trustedRoot(string $disk): array
    {
        $config = config("filesystems.disks.{$disk}");
        if (! is_array($config) || ($config['driver'] ?? null) !== 'local' || ! is_string($config['root'] ?? null)) throw new RuntimeException('Invalid private disk configuration.');
        $root = realpath($config['root']);
        if ($root === false || ! is_dir($root) || ! is_readable($root) || ! $this->canAccessDirectory($root) || ! $this->hasMarker($config, $root)) throw new RuntimeException('Private storage is unavailable or untrusted.');
        return [$root, $config];
    }

    private function canAccessDirectory(string $root): bool
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return is_executable($root);
        }

        $directory = @opendir($root);
        if ($directory === false) {
            return false;
        }

        try {
            return is_string(@readdir($directory));
        } finally {
            closedir($directory);
        }
    }

    private function rootFingerprint(string $disk): string
    {
        [$root, $config] = $this->trustedRoot($disk);
        $stat = @stat($root);
        if (! is_array($stat)) throw new RuntimeException('Storage root identity is unavailable.');
        $marker = $root.DIRECTORY_SEPARATOR.$config['health_marker'];
        $contents = @file_get_contents($marker);
        $markerStat = @stat($marker);
        if (! is_string($contents) || ! is_array($markerStat)) throw new RuntimeException('Storage marker identity is unavailable.');
        return hash('sha256', $disk.'|'.$root.'|'.($stat['dev'] ?? '').'|'.($stat['ino'] ?? '').'|'.($markerStat['dev'] ?? '').'|'.($markerStat['ino'] ?? '').'|'.hash('sha256', $contents));
    }

    private function assertCursor(object $cursor, string $disk): void
    {
        if ($cursor->cursor_path !== null && (! is_string($cursor->cursor_hash)
            || ! hash_equals((string) $cursor->cursor_hash, hash('sha256', (string) $cursor->cursor_path)))) {
            throw new RuntimeException('Durable inventory cursor is corrupt.');
        }
        if (! is_string($cursor->root_fingerprint) || ! hash_equals((string) $cursor->root_fingerprint, $this->rootFingerprint($disk))) {
            throw new RuntimeException('Storage root changed during inventory generation.');
        }
    }

    private function invalidateBaseline(string $error): void
    {
        try {
            DB::transaction(function () use ($error): void {
                $coordination = $this->coordination->lock();
                $coordination->baseline_ready = false;
                if ($coordination->active_generation_id !== null) {
                    DB::table('storage_inventory_generations')->where('id', $coordination->active_generation_id)->update(['status' => 'manual_review', 'last_error_code' => $error, 'updated_at' => now()]);
                    $coordination->active_generation_id = null;
                }
                $coordination->save();
            }, attempts: 3);
        } catch (Throwable) {
            // If coordination state cannot be verified, deletion remains blocked by the DB error.
        }
    }

    private function hasMarker(array $config, string $root): bool
    {
        $name = $config['health_marker'] ?? null; $expected = $config['health_marker_value'] ?? null;
        if (! is_string($name) || $name === '' || basename($name) !== $name || ! is_string($expected) || $expected === '') return false;
        $path = $root.DIRECTORY_SEPARATOR.$name; clearstatcache(true, $path);
        if (is_link($path) || ! is_file($path) || ! is_readable($path)) return false;
        $contents = @file_get_contents($path); $a = @stat($root); $b = @stat($path);
        return is_string($contents) && hash_equals($expected, $contents) && is_array($a) && is_array($b) && ($a['dev'] ?? null) === ($b['dev'] ?? null);
    }

    private function withinRoot(string $root, string $path): bool
    {
        $prefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        return str_starts_with(DIRECTORY_SEPARATOR === '\\' ? strtolower($path) : $path, DIRECTORY_SEPARATOR === '\\' ? strtolower($prefix) : $prefix);
    }

    private function result(string $status): array
    {
        return array_fill_keys(['profile_photos', 'identity_documents'], ['status' => $status, 'scanned' => 0, 'queued' => 0, 'referenced' => 0, 'existing' => 0, 'recent' => 0]);
    }

    private function emptyBatch(): array
    {
        return ['status' => 'ok', 'scanned' => 0, 'queued' => 0, 'referenced' => 0, 'existing' => 0];
    }
}
