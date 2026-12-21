<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('invited_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('invited_email', 254)->nullable();
            $table->string('relationship_type', 20);
            $table->string('status', 20)->default('pending');
            $table->json('permissions');
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('active_email_key', 254)
                ->nullable()
                ->virtualAs("CASE WHEN status IN ('pending', 'accepted') THEN invited_email ELSE NULL END");
            $table->unsignedBigInteger('active_invited_user_id')
                ->nullable()
                ->virtualAs("CASE WHEN status IN ('pending', 'accepted') THEN invited_user_id ELSE NULL END");
            $table->timestamps();

            $table->unique(
                ['owner_user_id', 'active_invited_user_id'],
                'family_owner_active_user_unique',
            );
            $table->unique(
                ['owner_user_id', 'active_email_key'],
                'family_owner_active_email_unique',
            );
            $table->index(
                ['owner_user_id', 'status', 'created_at'],
                'family_owner_status_created_index',
            );
            $table->index(
                ['invited_user_id', 'status', 'created_at'],
                'family_invited_status_created_index',
            );
            $table->index(
                ['invited_email', 'status'],
                'family_invited_email_status_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_invitations');
    }
};
