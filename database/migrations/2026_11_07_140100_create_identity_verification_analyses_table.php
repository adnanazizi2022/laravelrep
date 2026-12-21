<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_verification_analyses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('verification_document_id');
            $table->string('status', 20)->default('pending');
            $table->longText('result')->nullable();
            $table->string('failure_code', 50)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('analyzed_at')->nullable();
            $table->timestamps();

            $table->unique(
                'verification_document_id',
                'identity_verification_analysis_document_unique',
            );
            $table->foreign(
                'verification_document_id',
                'identity_verification_analysis_document_foreign',
            )->references('id')->on('identity_verification_documents')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_verification_analyses');
    }
};
