<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_districts', function (Blueprint $table): void {
            $table->string('division_name', 150)->nullable()->index();
            $table->string('coverage_status', 24)->nullable()->index();
            $table->text('coverage_note')->nullable();
        });

        Schema::create('customer_payment_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers_infos')->restrictOnDelete();
            $table->string('payment_method', 30);
            $table->decimal('amount', 12, 2);
            $table->string('transaction_reference', 120)->nullable();
            $table->char('reference_hash', 64)->nullable()->unique();
            $table->timestamp('paid_at');
            $table->string('proof_path')->nullable();
            $table->text('customer_note')->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('collection_summary_id')->nullable()->unique()->constrained('collection_summaries')->nullOnDelete();
            $table->timestamps();
            $table->index(['customer_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_payment_submissions');
        Schema::table('service_districts', function (Blueprint $table): void {
            $table->dropIndex(['division_name']);
            $table->dropIndex(['coverage_status']);
            $table->dropColumn(['division_name', 'coverage_status', 'coverage_note']);
        });
    }
};
