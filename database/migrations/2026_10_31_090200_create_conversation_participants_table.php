<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')
                ->constrained('conversations')
                ->restrictOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('last_read_message_id')
                ->nullable();
            $table->timestamps();

            $table->unique(
                ['conversation_id', 'user_id'],
                'conversation_participants_conversation_user_unique',
            );
            $table->index(
                ['user_id', 'archived_at'],
                'conversation_participants_user_archived_index',
            );
            $table->index('last_read_message_id');
            $table->foreign(
                ['conversation_id', 'last_read_message_id'],
                'conversation_participants_read_cursor_foreign',
            )
                ->references(['conversation_id', 'id'])
                ->on('messages')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_participants');
    }
};
