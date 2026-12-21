<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_report_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_report_id')
                ->constrained('message_reports')
                ->restrictOnDelete();
            $table->foreignId('moderator_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('previous_status', 20);
            $table->string('new_status', 20);
            $table->text('moderator_note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(
                ['message_report_id', 'created_at'],
                'message_report_audits_report_created_index',
            );
            $table->index(
                ['moderator_user_id', 'created_at'],
                'message_report_audits_moderator_created_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_report_audits');
    }
};
