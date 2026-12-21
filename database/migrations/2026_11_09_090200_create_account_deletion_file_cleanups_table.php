<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_deletion_file_cleanups', function (Blueprint $table): void {
            $table->id();
            $table->enum('disk', [
                'profile_photos',
                'identity_documents',
            ]);
            $table->string('relative_path', 255);
            $table->enum('status', [
                'pending',
                'processing',
                'completed',
                'failed',
            ])->default('pending');
            $table->unsignedInteger('attempt_count')->default(0);
            $table->dateTime('next_attempt_at');
            $table->enum('last_error_code', [
                'invalid_disk',
                'invalid_path',
                'storage_unavailable',
                'delete_failed',
            ])->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['disk', 'relative_path'],
                'account_deletion_file_cleanups_disk_path_unique',
            );
            $table->index(
                ['status', 'next_attempt_at'],
                'account_deletion_file_cleanups_retry_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_deletion_file_cleanups');
    }
};
