<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')
                ->constrained('conversations')
                ->restrictOnDelete();
            $table->foreignId('sender_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->unique(
                ['conversation_id', 'id'],
                'messages_conversation_id_id_unique',
            );
            $table->index(
                ['sender_user_id', 'created_at'],
                'messages_sender_created_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
