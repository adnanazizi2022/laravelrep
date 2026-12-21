<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_action_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_admin_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('target_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('action', 50);
            $table->text('reason');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(
                ['actor_admin_id', 'created_at'],
                'admin_action_audits_actor_created_index',
            );
            $table->index(
                ['target_user_id', 'created_at'],
                'admin_action_audits_target_created_index',
            );
            $table->index(
                ['action', 'created_at'],
                'admin_action_audits_action_created_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_action_audits');
    }
};
