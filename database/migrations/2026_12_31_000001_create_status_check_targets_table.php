<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('status_check_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_inventory_device_id')
                ->nullable()
                ->constrained('network_inventory_devices')
                ->nullOnDelete();
            $table->string('name', 120);
            $table->string('check_type', 16);
            $table->string('target', 2048);
            $table->unsignedSmallInteger('port')->nullable();
            $table->unsignedInteger('interval_seconds')->default(300);
            $table->unsignedInteger('timeout_ms')->default(5000);
            $table->unsignedTinyInteger('failure_threshold')->default(2);
            $table->unsignedTinyInteger('ssl_warning_days')->default(7);
            $table->boolean('is_enabled')->default(true);
            $table->boolean('is_public')->default(false);
            $table->string('last_status', 16)->nullable();
            $table->unsignedInteger('failure_streak')->default(0);
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamps();

            $table->index(['is_enabled', 'last_checked_at'], 'status_targets_due_idx');
            $table->index(['check_type', 'last_status'], 'status_targets_type_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_check_targets');
    }
};
