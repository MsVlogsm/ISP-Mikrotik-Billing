<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('network_events', function (Blueprint $table) {
            $table->foreignId('status_check_target_id')
                ->nullable()
                ->constrained('status_check_targets')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('network_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('status_check_target_id');
        });
    }
};
