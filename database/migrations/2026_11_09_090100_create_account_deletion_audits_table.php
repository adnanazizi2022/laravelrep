<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_deletion_audits', function (Blueprint $table): void {
            $table->id();
            $table->enum('event_category', [
                'admin_action',
                'moderation_report',
                'identity_verification',
            ]);
            $table->enum('action_code', [
                'user.updated',
                'user.role_changed',
                'user.suspended',
                'user.reactivated',
                'report.status_changed',
                'verification.submitted',
                'verification.decided',
            ]);
            $table->enum('outcome_code', [
                'pending',
                'under_review',
                'resolved',
                'rejected',
                'submitted',
                'approved',
            ])->nullable();
            $table->enum('previous_state', [
                'pending',
                'under_review',
                'submitted',
            ])->nullable();
            $table->dateTime('occurred_at');
            $table->dateTime('expires_at');

            $table->index('expires_at', 'account_deletion_audits_expiry_index');
            $table->index(
                ['event_category', 'action_code', 'occurred_at'],
                'account_deletion_audits_event_lookup_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_deletion_audits');
    }
};
