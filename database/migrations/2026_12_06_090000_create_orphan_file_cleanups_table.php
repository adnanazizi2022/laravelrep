<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orphan_file_cleanups', function (Blueprint $table): void {
            $table->id();
            $table->enum('disk', [
                'profile_photos',
                'identity_documents',
            ]);
            $table->string('relative_path', 255);
            $table->enum('status', [
                'pending',
                'processing',
                'failed',
                'manual_review',
                'completed',
            ])->default('pending');
            $table->unsignedInteger('attempt_count')->default(0);
            $table->dateTime('next_attempt_at');
            $table->uuid('lease_token')->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            $table->enum('last_error_code', [
                'invalid_disk',
                'invalid_path',
                'storage_unavailable',
                'storage_state_unknown',
                'delete_failed',
                'file_still_referenced',
            ])->nullable();
            $table->dateTime('file_created_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['disk', 'relative_path'],
                'orphan_file_cleanups_disk_path_unique',
            );
            $table->index(
                ['status', 'next_attempt_at'],
                'orphan_file_cleanups_retry_index',
            );
            $table->index(
                'lease_expires_at',
                'orphan_file_cleanups_lease_expiry_index',
            );
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('orphan_file_cleanups')
            && DB::table('orphan_file_cleanups')->exists()) {
            throw new RuntimeException(
                'Cannot drop orphan_file_cleanups while cleanup tasks are present; resolve or preserve them first.',
            );
        }

        Schema::dropIfExists('orphan_file_cleanups');
    }
};
