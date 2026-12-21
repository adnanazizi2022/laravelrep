<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('suspension_expires_at')->nullable();
            $table->text('suspension_reason')->nullable();
            $table->foreignId('suspended_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->index(
                ['suspended_at', 'suspension_expires_at'],
                'users_suspension_status_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['suspended_by']);
            $table->dropIndex('users_suspension_status_index');
            $table->dropColumn([
                'suspended_at',
                'suspension_expires_at',
                'suspension_reason',
                'suspended_by',
            ]);
        });
    }
};
