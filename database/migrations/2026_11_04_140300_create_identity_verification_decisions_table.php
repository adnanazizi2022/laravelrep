<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_verification_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('verification_request_id')
                ->constrained('identity_verification_requests')
                ->restrictOnDelete();
            $table->foreignId('admin_user_id')->constrained('users')->restrictOnDelete();
            $table->string('decision', 20);
            $table->text('reason')->nullable();
            $table->timestamp('decided_at')->useCurrent();

            $table->unique(
                'verification_request_id',
                'identity_verification_decisions_request_unique',
            );
            $table->index(
                ['admin_user_id', 'decided_at'],
                'identity_verification_decisions_admin_decided_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_verification_decisions');
    }
};
