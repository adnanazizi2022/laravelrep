<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orphan_file_cleanups', function (Blueprint $table): void {
            $table->foreignId('owner_user_id')
                ->nullable()
                ->after('relative_path')
                ->constrained('users', 'id', 'orphan_file_cleanups_owner_user_foreign')
                ->nullOnDelete()
                ->restrictOnUpdate();
            $table->index(
                ['owner_user_id', 'status', 'next_attempt_at'],
                'orphan_file_cleanups_owner_status_retry_index',
            );
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('orphan_file_cleanups')
            && DB::table('orphan_file_cleanups')->whereNotNull('owner_user_id')->exists()) {
            throw new RuntimeException('Cannot remove orphan cleanup ownership while owner data is present.');
        }

        Schema::table('orphan_file_cleanups', function (Blueprint $table): void {
            $table->dropIndex('orphan_file_cleanups_owner_status_retry_index');
            $table->dropForeign('orphan_file_cleanups_owner_user_foreign');
            $table->dropColumn('owner_user_id');
        });
    }
};
