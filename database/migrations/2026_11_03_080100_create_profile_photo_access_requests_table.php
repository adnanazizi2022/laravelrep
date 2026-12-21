<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_photo_access_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('requester_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['owner_user_id', 'requester_user_id'],
                'profile_photo_access_owner_requester_unique',
            );
            $table->index(
                ['owner_user_id', 'status', 'created_at'],
                'profile_photo_access_owner_status_created_index',
            );
            $table->index(
                ['requester_user_id', 'status'],
                'profile_photo_access_requester_status_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_photo_access_requests');
    }
};
