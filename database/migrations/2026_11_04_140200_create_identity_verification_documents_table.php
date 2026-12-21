<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_verification_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('verification_request_id')
                ->constrained('identity_verification_requests')
                ->restrictOnDelete();
            $table->string('document_type', 30);
            $table->string('storage_path', 255)->unique();
            $table->string('mime_type', 50);
            $table->unsignedInteger('size_bytes');
            $table->timestamps();

            $table->index(
                ['verification_request_id', 'created_at'],
                'identity_verification_documents_request_created_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_verification_documents');
    }
};
