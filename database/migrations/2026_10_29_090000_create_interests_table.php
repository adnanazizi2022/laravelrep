<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['sender_user_id', 'recipient_user_id'],
                'interests_sender_recipient_unique',
            );
            $table->index(
                ['sender_user_id', 'status', 'created_at'],
                'interests_sender_status_created_index',
            );
            $table->index(
                ['recipient_user_id', 'status', 'created_at'],
                'interests_recipient_status_created_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interests');
    }
};
