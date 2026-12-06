<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_package_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers_infos')->restrictOnDelete();
            $table->foreignId('current_package_id')->nullable()->constrained('package_lists')->nullOnDelete();
            $table->foreignId('requested_package_id')->constrained('package_lists')->restrictOnDelete();
            $table->string('current_package_name')->nullable();
            $table->string('requested_package_name');
            $table->decimal('requested_monthly_price', 10, 2);
            $table->string('status', 24)->default('pending')->index();
            $table->text('customer_note')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_package_change_requests');
    }
};