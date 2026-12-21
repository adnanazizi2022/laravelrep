<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_inventory_generations', function (Blueprint $table): void {
            $table->id();
            $table->enum('status', ['scanning', 'completed', 'failed', 'manual_review'])->default('scanning');
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->string('last_error_code', 60)->nullable();
            $table->timestamps();
            $table->index(['status', 'started_at'], 'storage_inventory_generations_status_index');
        });

        Schema::create('storage_inventory_directory_cursors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('generation_id')->constrained('storage_inventory_generations')->cascadeOnDelete();
            $table->enum('disk', ['profile_photos', 'identity_documents']);
            $table->enum('scan_kind', ['storage', 'references']);
            $table->string('cursor_path', 255)->nullable();
            $table->unsignedBigInteger('cursor_id')->nullable();
            $table->char('cursor_hash', 64)->nullable();
            $table->char('root_fingerprint', 64)->nullable();
            $table->enum('status', ['pending', 'scanning', 'completed', 'failed'])->default('pending');
            $table->timestamps();
            $table->unique(['generation_id', 'disk', 'scan_kind'], 'storage_inventory_cursor_generation_disk_kind_unique');
            $table->index(['generation_id', 'status'], 'storage_inventory_cursor_status_index');
        });

        Schema::create('storage_inventory_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('generation_id')->constrained('storage_inventory_generations')->cascadeOnDelete();
            $table->enum('disk', ['profile_photos', 'identity_documents']);
            $table->string('relative_path', 255);
            $table->char('path_hash', 64);
            $table->char('directory_hash', 64)->nullable();
            $table->enum('classification', [
                'referenced', 'reserved', 'orphan_task', 'unreferenced_ownerless',
                'unknown', 'reference_missing', 'stale_file',
            ]);
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete()->restrictOnUpdate();
            $table->string('reference_type', 80)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['generation_id', 'disk', 'relative_path'], 'storage_inventory_entry_exact_path_unique');
            $table->index(['generation_id', 'path_hash'], 'storage_inventory_entry_hash_index');
            $table->index(['generation_id', 'classification'], 'storage_inventory_entry_classification_index');
            $table->index(['disk', 'relative_path'], 'storage_inventory_entry_path_index');
        });

        Schema::create('storage_inventory_path_ledger', function (Blueprint $table): void {
            $table->id();
            $table->enum('disk', ['profile_photos', 'identity_documents']);
            $table->string('relative_path', 255);
            $table->char('path_hash', 64);
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete()->restrictOnUpdate();
            $table->enum('state', [
                'reserved', 'referenced', 'orphan_pending', 'account_pending',
                'deleted_verified', 'unknown',
            ]);
            $table->string('reference_type', 80)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->timestamp('changed_at');
            $table->timestamps();
            $table->unique(['disk', 'relative_path'], 'storage_inventory_ledger_exact_path_unique');
            $table->index(['disk', 'path_hash'], 'storage_inventory_ledger_hash_index');
            $table->index(['owner_user_id', 'state'], 'storage_inventory_ledger_owner_state_index');
        });

        Schema::create('storage_coordination', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->foreignId('active_generation_id')->nullable()->constrained('storage_inventory_generations')->nullOnDelete()->restrictOnUpdate();
            $table->foreignId('last_complete_generation_id')->nullable()->constrained('storage_inventory_generations')->nullOnDelete()->restrictOnUpdate();
            $table->foreignId('active_deletion_run_id')->nullable()->constrained('account_deletion_runs')->nullOnDelete()->restrictOnUpdate();
            $table->boolean('baseline_ready')->default(false);
            $table->timestamps();
        });

        DB::table('storage_coordination')->insert([
            'id' => 1,
            'active_generation_id' => null,
            'last_complete_generation_id' => null,
            'active_deletion_run_id' => null,
            'baseline_ready' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('storage_coordination') && DB::table('storage_coordination')
            ->where(function ($query): void {
                $query->whereNotNull('active_generation_id')->orWhereNotNull('last_complete_generation_id')->orWhereNotNull('active_deletion_run_id')->orWhere('baseline_ready', true);
            })->exists()) {
            throw new RuntimeException('Cannot roll back storage coordination after inventory or deletion coordination has been used.');
        }
        foreach (['storage_inventory_path_ledger', 'storage_inventory_entries', 'storage_inventory_directory_cursors', 'storage_inventory_generations'] as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) throw new RuntimeException("Cannot roll back populated storage inventory table [{$name}].");
        }

        Schema::dropIfExists('storage_coordination');
        Schema::dropIfExists('storage_inventory_path_ledger');
        Schema::dropIfExists('storage_inventory_entries');
        Schema::dropIfExists('storage_inventory_directory_cursors');
        Schema::dropIfExists('storage_inventory_generations');
    }
};
