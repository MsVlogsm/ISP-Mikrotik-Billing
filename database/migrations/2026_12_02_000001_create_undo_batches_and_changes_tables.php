<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undo_batches', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('causer_type', 120);
            $table->string('causer_id', 64);
            $table->string('label', 160);
            $table->string('status', 20)->default('applied');
            $table->boolean('is_undoable')->default(true);
            $table->text('reason')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->timestamp('redone_at')->nullable();
            $table->timestamps();

            $table->index(['causer_type', 'causer_id', 'status'], 'undo_batches_user_status_index');
        });

        Schema::create('undo_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('undo_batch_id')->constrained('undo_batches')->cascadeOnDelete();
            $table->string('model_type', 191);
            $table->string('connection_name', 64);
            $table->string('table_name', 100);
            $table->string('primary_key', 100);
            $table->string('primary_value', 191);
            $table->string('operation', 20);
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->timestamps();

            $table->index(['undo_batch_id', 'id'], 'undo_changes_batch_order_index');
            $table->index(['table_name', 'primary_key'], 'undo_changes_subject_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undo_changes');
        Schema::dropIfExists('undo_batches');
    }
};
