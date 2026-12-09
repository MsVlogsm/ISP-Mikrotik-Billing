<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('network_reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained('customers_infos')->nullOnDelete();
            $table->string('customer_code', 100)->index();
            $table->date('expiry_date');
            $table->string('reminder_stage', 20);
            $table->string('channel', 20);
            $table->string('status', 24)->default('pending')->index();
            $table->text('error_message')->nullable();
            $table->timestamp('attempted_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['customer_code', 'expiry_date', 'reminder_stage', 'channel'], 'network_reminder_stage_channel_unique');
        });

        Schema::create('push_notification_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->text('token');
            $table->char('token_hash', 64)->unique();
            $table->string('platform', 16)->default('android');
            $table->boolean('active')->default(true)->index();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->index(['tokenable_type', 'tokenable_id', 'active'], 'push_tokens_owner_active_idx');
        });

        Schema::create('support_chat_automations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('trigger_type', 32)->index();
            $table->string('keyword', 120)->nullable();
            $table->text('response_text');
            $table->unsignedSmallInteger('priority')->default(100);
            $table->boolean('active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('support_chat_automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_chat_automation_id')->constrained('support_chat_automations')->cascadeOnDelete();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->string('trigger_key', 140);
            $table->foreignId('support_ticket_message_id')->nullable()->constrained('support_ticket_messages')->nullOnDelete();
            $table->string('status', 20)->default('sent');
            $table->timestamps();
            $table->unique(['support_chat_automation_id', 'trigger_key'], 'support_chat_automation_trigger_unique');
        });

        Schema::create('support_chat_typing_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->string('user_type', 20);
            $table->unsignedBigInteger('user_id');
            $table->string('user_name', 120);
            $table->boolean('is_typing')->default(true);
            $table->timestamp('expires_at')->index();
            $table->timestamps();
            $table->unique(['support_ticket_id', 'user_type', 'user_id'], 'support_chat_typing_owner_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_chat_typing_states');
        Schema::dropIfExists('support_chat_automation_runs');
        Schema::dropIfExists('support_chat_automations');
        Schema::dropIfExists('push_notification_tokens');
        Schema::dropIfExists('network_reminder_logs');
    }
};
