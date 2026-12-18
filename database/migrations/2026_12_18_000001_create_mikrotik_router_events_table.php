<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mikrotik_router_events', function (Blueprint $table): void {
            $table->id();
            $table->string('router_name')->index();
            $table->string('router_log_id')->nullable();
            $table->string('router_time')->nullable();
            $table->string('topics')->nullable();
            $table->longText('raw_message');
            $table->string('event_type', 40)->index();
            $table->string('ppp_username')->nullable()->index();
            $table->string('caller_mac', 32)->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('interface_name')->nullable()->index();
            $table->string('link_state', 8)->nullable();
            $table->string('customer_unique_id')->nullable()->index();
            $table->string('customer_name_snapshot')->nullable();
            $table->char('event_hash', 64)->unique();
            $table->timestamp('captured_at')->useCurrent();
            $table->timestamps();

            $table->index(['router_name', 'captured_at']);
            $table->index(['router_name', 'ppp_username', 'captured_at'], 'router_ppp_event_timeline_idx');
            $table->index(['customer_unique_id', 'captured_at'], 'customer_router_event_customer_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mikrotik_router_events');
    }
};
