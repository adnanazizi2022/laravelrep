<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OrphanFileCleanupProcessor;
use App\Services\OrphanFileCleanupService;
use App\Services\StorageCoordinationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrphanFileCleanupPlatformSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeTrustedPrivateDisk('profile_photos');
    }

    public function test_windows_gate_prevents_all_storage_work_and_file_deletion(): void
    {
        $path = $this->insertOrphanTask();
        Storage::disk('profile_photos')->put($path, 'private');
        $storageOperations = 0;
        $processor = new OrphanFileCleanupProcessor(
            app(OrphanFileCleanupService::class),
            app(StorageCoordinationService::class),
            static fn (): string => 'Windows',
            static function (string $disk, string $path) use (&$storageOperations): bool {
                $storageOperations++;
                return Storage::disk($disk)->delete($path);
            },
        );

        $processor->processDueTasks();

        $this->assertSame(0, $storageOperations);
        Storage::disk('profile_photos')->assertExists($path);
        $this->assertSame('failed', DB::table('orphan_file_cleanups')->value('status'));
        $this->assertSame('storage_state_unknown', DB::table('orphan_file_cleanups')->value('last_error_code'));
    }

    public function test_manual_review_account_deletion_task_fences_orphan_worker(): void
    {
        $path = $this->insertOrphanTask();
        Storage::disk('profile_photos')->put($path, 'private');
        $now = now();
        $runId = DB::table('account_deletion_runs')->insertGetId([
            'user_id' => null, 'status' => 'manual_review', 'cleanup_tasks_remaining' => 1,
            'attempt_count' => 0, 'next_attempt_at' => $now, 'last_error_code' => 'global_storage_cleanup_unresolved',
            'relational_deleted_at' => null, 'completed_at' => null, 'expires_at' => null,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('account_deletion_file_cleanups')->insert([
            'deletion_run_id' => $runId, 'disk' => 'profile_photos', 'relative_path' => $path,
            'status' => 'failed', 'attempt_count' => 1, 'next_attempt_at' => $now,
            'last_error_code' => 'storage_unavailable', 'completed_at' => null, 'lease_token' => null,
            'lease_expires_at' => null, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $storageOperations = 0;
        $processor = new OrphanFileCleanupProcessor(
            app(OrphanFileCleanupService::class), app(StorageCoordinationService::class),
            static fn (): string => 'Linux',
            static function () use (&$storageOperations): bool { $storageOperations++; return true; },
        );

        $processor->processDueTasks();

        $this->assertSame(0, $storageOperations);
        Storage::disk('profile_photos')->assertExists($path);
        $this->assertSame('pending', DB::table('orphan_file_cleanups')->value('status'));
    }

    public function test_posix_path_still_deletes_and_records_verified_ledger_state(): void
    {
        $owner = User::factory()->create();
        $path = $this->insertOrphanTask($owner->getKey());
        Storage::disk('profile_photos')->put($path, 'private');
        $processor = new OrphanFileCleanupProcessor(
            app(OrphanFileCleanupService::class), app(StorageCoordinationService::class),
            static fn (): string => 'Linux',
        );

        $processor->processDueTasks();

        Storage::disk('profile_photos')->assertMissing($path);
        $this->assertSame('completed', DB::table('orphan_file_cleanups')->value('status'));
        $this->assertSame('deleted_verified', DB::table('storage_inventory_path_ledger')->where('relative_path', $path)->value('state'));
    }

    private function insertOrphanTask(?int $ownerId = null): string
    {
        $path = ($ownerId ?? 1).'/'.Str::uuid().'.webp';
        $now = now();
        DB::table('orphan_file_cleanups')->insert([
            'disk' => 'profile_photos', 'relative_path' => $path, 'owner_user_id' => $ownerId,
            'status' => 'pending', 'attempt_count' => 0, 'next_attempt_at' => $now,
            'lease_token' => null, 'lease_expires_at' => null, 'last_error_code' => null,
            'file_created_at' => $now, 'completed_at' => null, 'created_at' => $now, 'updated_at' => $now,
        ]);
        return $path;
    }
}
