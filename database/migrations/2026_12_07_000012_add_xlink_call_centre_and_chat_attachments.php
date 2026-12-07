<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_ticket_messages', function (Blueprint $table) {
            $table->string('attachment_path')->nullable();
            $table->string('attachment_mime', 120)->nullable();
            $table->unsignedBigInteger('attachment_size')->nullable();
        });

        Schema::create('support_agent_presences', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('offline');
            $table->foreignId('current_call_id')->nullable()->constrained('support_calls')->nullOnDelete();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('support_call_callbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers_infos')->cascadeOnDelete();
            $table->foreignId('support_ticket_id')->nullable()->constrained('support_tickets')->nullOnDelete();
            $table->foreignId('support_call_id')->nullable()->constrained('support_calls')->nullOnDelete();
            $table->string('requester_type', 20);
            $table->unsignedBigInteger('requester_id');
            $table->string('status', 20)->default('requested');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 1000)->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'requested_at']);
            $table->index(['assigned_to', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_call_callbacks');
        Schema::dropIfExists('support_agent_presences');
        Schema::table('support_ticket_messages', function (Blueprint $table) {
            $table->dropColumn(['attachment_path', 'attachment_mime', 'attachment_size']);
        });
    }
};