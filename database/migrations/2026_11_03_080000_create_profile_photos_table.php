<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('path', 255)->unique();
            $table->string('mime_type', 30);
            $table->boolean('is_primary')->default(false);
            $table->unsignedBigInteger('primary_user_id')
                ->nullable()
                ->virtualAs('CASE WHEN is_primary = 1 THEN user_id ELSE NULL END');
            $table->timestamps();

            $table->unique('primary_user_id', 'profile_photos_one_primary_per_user_unique');
            $table->index(['user_id', 'is_primary'], 'profile_photos_user_primary_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_photos');
    }
};
