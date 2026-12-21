<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_verification_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('submitted');
            $table->unsignedBigInteger('active_user_id')
                ->nullable()
                ->virtualAs("CASE WHEN status IN ('submitted', 'under_review') THEN user_id ELSE NULL END");
            $table->timestamp('submitted_at')->useCurrent();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique('active_user_id', 'identity_verification_one_active_request_unique');
            $table->index(
                ['user_id', 'created_at'],
                'identity_verification_requests_user_created_index',
            );
            $table->index(
                ['status', 'created_at'],
                'identity_verification_requests_status_created_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_verification_requests');
    }
};
