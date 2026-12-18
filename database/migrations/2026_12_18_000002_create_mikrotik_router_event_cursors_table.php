<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mikrotik_router_event_cursors', function (Blueprint $table): void {
            $table->id();
            $table->string('router_name')->unique();
            $table->string('last_log_id');
            $table->char('last_log_fingerprint', 64);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mikrotik_router_event_cursors');
    }
};
