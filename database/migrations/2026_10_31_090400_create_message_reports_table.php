<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')
                ->constrained('conversations')
                ->restrictOnDelete();
            $table->foreignId('message_id')
                ->nullable();
            $table->foreignId('reporter_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('reported_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('reason', 100);
            $table->text('details')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamps();

            $table->index(
                ['status', 'created_at'],
                'message_reports_status_created_index',
            );
            $table->index(
                ['reported_user_id', 'status'],
                'message_reports_reported_status_index',
            );
            $table->index(
                ['reporter_user_id', 'created_at'],
                'message_reports_reporter_created_index',
            );
            $table->index(
                ['conversation_id', 'message_id'],
                'message_reports_conversation_message_index',
            );
            $table->foreign(
                ['conversation_id', 'message_id'],
                'message_reports_conversation_message_foreign',
            )
                ->references(['conversation_id', 'id'])
                ->on('messages')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_reports');
    }
};
