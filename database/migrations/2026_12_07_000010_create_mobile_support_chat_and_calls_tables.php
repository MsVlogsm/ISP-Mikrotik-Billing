<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->string('sender_type', 20);
            $table->unsignedBigInteger('sender_id');
            $table->text('message');
            $table->timestamps();
            $table->index(['support_ticket_id', 'id']);
        });

        Schema::create('support_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->nullable()->constrained('support_tickets')->nullOnDelete();
            $table->string('room_name', 100)->unique();
            $table->string('initiator_type', 20);
            $table->unsignedBigInteger('initiator_id');
            $table->string('recipient_type', 20);
            $table->unsignedBigInteger('recipient_id')->nullable();
            $table->string('status', 20)->default('ringing');
            $table->string('accepted_by_type', 20)->nullable();
            $table->unsignedBigInteger('accepted_by_id')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('expires_at')->useCurrent()->index();
            $table->timestamps();
            $table->index(['recipient_type', 'recipient_id', 'status']);
            $table->index(['initiator_type', 'initiator_id', 'status']);
        });
    }

    public function down(): void
    {
        if ((Schema::hasTable('support_calls') && DB::table('support_calls')->exists())
            || (Schema::hasTable('support_ticket_messages') && DB::table('support_ticket_messages')->exists())) {
            return;
        }

        Schema::dropIfExists('support_calls');
        Schema::dropIfExists('support_ticket_messages');
    }
};