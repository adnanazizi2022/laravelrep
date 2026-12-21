<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_photo_normalization_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('profile_photo_id')
                ->constrained('profile_photos')
                ->restrictOnDelete();
            $table->unsignedBigInteger('generation');
            $table->uuid('owner_token')->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            $table->string('staged_path')->nullable()->unique();
            $table->string('legacy_filename')->nullable();
            $table->enum('status', [
                'copying',
                'staged_copy',
                'legacy_cleanup_pending',
                'stale_cleanup_pending',
                'failed_manual_review',
                'completed',
                'cancelled',
            ]);
            $table->unsignedInteger('attempt_count')->default(0);
            $table->enum('last_error_code', [
                'source_missing',
                'invalid_path',
                'copy_failed',
                'content_mismatch',
                'database_update_failed',
                'legacy_delete_failed',
                'storage_unavailable',
            ])->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique('profile_photo_id');
            $table->index(
                ['profile_photo_id', 'generation'],
                'profile_photo_normalization_photo_generation_index',
            );
            $table->index(
                ['status', 'lease_expires_at'],
                'profile_photo_normalization_status_lease_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_photo_normalization_runs');
    }
};
