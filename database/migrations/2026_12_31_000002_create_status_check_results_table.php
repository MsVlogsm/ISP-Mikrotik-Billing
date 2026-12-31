<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('status_check_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('status_check_target_id')
                ->constrained('status_check_targets')
                ->cascadeOnDelete();
            $table->timestamp('checked_at');
            $table->string('status', 16);
            $table->unsignedInteger('latency_ms')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->integer('ssl_days_remaining')->nullable();
            $table->string('error_code', 80)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['status_check_target_id', 'checked_at'], 'status_results_target_checked_idx');
            $table->index(['status', 'checked_at'], 'status_results_status_checked_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_check_results');
    }
};
