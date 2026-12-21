<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')
                ->constrained('messages')
                ->restrictOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('emoji', 16);
            $table->timestamps();

            $table->unique(
                ['message_id', 'user_id'],
                'message_reactions_message_user_unique',
            );
            $table->index(
                ['user_id', 'message_id'],
                'message_reactions_user_message_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_reactions');
    }
};
