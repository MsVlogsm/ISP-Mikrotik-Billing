<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title', 190);
            $table->text('description')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers_infos')->nullOnDelete();
            $table->foreignId('support_ticket_id')->nullable()->constrained('support_tickets')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('priority', 16)->default('normal');
            $table->string('status', 24)->default('assigned');
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('location_updated_at')->nullable();
            $table->timestamps();
            $table->index(['assigned_to', 'status', 'scheduled_at'], 'employee_tasks_assignee_status_schedule_idx');
            $table->index(['priority', 'status'], 'employee_tasks_priority_status_idx');
        });

        Schema::create('employee_task_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_task_id')->constrained('employee_tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->nullable();
            $table->text('note')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamps();
            $table->index(['employee_task_id', 'id'], 'employee_task_updates_task_id_idx');
            $table->index(['user_id', 'created_at'], 'employee_task_updates_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_task_updates');
        Schema::dropIfExists('employee_tasks');
    }
};
