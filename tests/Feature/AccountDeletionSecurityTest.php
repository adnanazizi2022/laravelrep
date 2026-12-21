<?php

namespace Tests\Feature;

use App\Services\AccountDeletionProcessor;
use App\Services\OrphanFileCleanupProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountDeletionSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeTrustedPrivateDisk('profile_photos');
    }

    public function test_windows_platform_is_denied_without_a_native_handle_deleter(): void
    {
        $processor = app(AccountDeletionProcessor::class);

        $this->assertFalse($processor->supportsDeletionForPlatform('Windows'));
        $this->assertTrue($processor->supportsDeletionForPlatform('Linux'));
    }

    public function test_unreferenced_file_with_ledger_owner_mismatch_is_failed_and_manual_reviewed(): void
    {
        $owner = \App\Models\User::factory()->create(['deletion_started_at' => now()]);
        $otherOwner = \App\Models\User::factory()->create();
        $path = $owner->getKey().'/'.\Illuminate\Support\Str::uuid().'.webp';
        Storage::disk('profile_photos')->put($path, 'private-file');

        $now = now();
        $runId = DB::table('account_deletion_runs')->insertGetId([
            'user_id' => $owner->getKey(),
            'status' => 'cleanup_pending',
            'cleanup_tasks_remaining' => 1,
            'attempt_count' => 0,
            'next_attempt_at' => null,
            'last_error_code' => null,
            'relational_deleted_at' => null,
            'completed_at' => null,
            'expires_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('account_deletion_file_cleanups')->insert([
            'deletion_run_id' => $runId,
            'disk' => 'profile_photos',
            'relative_path' => $path,
            'status' => 'pending',
            'attempt_count' => 0,
            'next_attempt_at' => $now,
            'last_error_code' => null,
            'completed_at' => null,
            'lease_token' => null,
            'lease_expires_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('storage_inventory_path_ledger')->insert([
            'disk' => 'profile_photos',
            'relative_path' => $path,
            'path_hash' => hash('sha256', $path),
            'owner_user_id' => $otherOwner->getKey(),
            'state' => 'account_pending',
            'reference_type' => null,
            'reference_id' => null,
            'changed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        app(AccountDeletionProcessor::class)->processDueWork();

        $this->assertSame('failed', DB::table('account_deletion_file_cleanups')->value('status'));
        $this->assertSame('storage_unavailable', DB::table('account_deletion_file_cleanups')->value('last_error_code'));
        $this->assertSame('manual_review', DB::table('account_deletion_runs')->where('id', $runId)->value('status'));
        Storage::disk('profile_photos')->assertExists($path);

        $attemptCount = DB::table('account_deletion_file_cleanups')->value('attempt_count');
        app(AccountDeletionProcessor::class)->processDueWork();
        $this->assertSame($attemptCount, DB::table('account_deletion_file_cleanups')->value('attempt_count'));

        DB::table('orphan_file_cleanups')->insert([
            'disk' => 'profile_photos',
            'relative_path' => $path,
            'status' => 'pending',
            'attempt_count' => 0,
            'next_attempt_at' => $now,
            'lease_token' => null,
            'lease_expires_at' => null,
            'last_error_code' => null,
            'file_created_at' => $now,
            'completed_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        app(OrphanFileCleanupProcessor::class)->processDueTasks();

        $this->assertSame('pending', DB::table('orphan_file_cleanups')->value('status'));
        Storage::disk('profile_photos')->assertExists($path);
    }

    public function test_matching_account_pending_ledger_without_database_reference_is_not_authorization(): void
    {
        $owner = \App\Models\User::factory()->create(['deletion_started_at' => now()]);
        $path = $owner->getKey().'/'.\Illuminate\Support\Str::uuid().'.webp';
        Storage::disk('profile_photos')->put($path, 'private-file');
        $now = now();
        $runId = DB::table('account_deletion_runs')->insertGetId([
            'user_id' => $owner->getKey(), 'status' => 'cleanup_pending',
            'cleanup_tasks_remaining' => 1, 'attempt_count' => 0,
            'next_attempt_at' => null, 'last_error_code' => null,
            'relational_deleted_at' => null, 'completed_at' => null, 'expires_at' => null,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('account_deletion_file_cleanups')->insert([
            'deletion_run_id' => $runId, 'disk' => 'profile_photos', 'relative_path' => $path,
            'status' => 'pending', 'attempt_count' => 0, 'next_attempt_at' => $now,
            'last_error_code' => null, 'completed_at' => null,
            'lease_token' => null, 'lease_expires_at' => null,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('storage_inventory_path_ledger')->insert([
            'disk' => 'profile_photos', 'relative_path' => $path,
            'path_hash' => hash('sha256', $path), 'owner_user_id' => $owner->getKey(),
            'state' => 'account_pending', 'reference_type' => null, 'reference_id' => null,
            'changed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);

        app(AccountDeletionProcessor::class)->processDueWork();

        $this->assertSame('failed', DB::table('account_deletion_file_cleanups')->value('status'));
        $this->assertSame('manual_review', DB::table('account_deletion_runs')->where('id', $runId)->value('status'));
        Storage::disk('profile_photos')->assertExists($path);
    }
}
