<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customer_payment_submissions')
            && \Illuminate\Support\Facades\DB::table('migrations')->where('migration', '2026_12_04_000003_add_manual_payment_submissions_and_coverage_fields')->exists()) {
            return;
        }

        Schema::create('customer_payment_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers_infos')->cascadeOnDelete();
            $table->string('payment_method', 50);
            $table->decimal('amount', 12, 2);
            $table->string('transaction_reference', 120)->nullable();
            $table->char('reference_hash', 64)->nullable()->unique();
            $table->timestamp('paid_at');
            $table->string('proof_path')->nullable();
            $table->text('customer_note')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('collection_summary_id')->nullable()->constrained('collection_summaries')->nullOnDelete()->unique();
            $table->timestamps();
            $table->index(['customer_id', 'status']);
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('migrations')->where('migration', '2026_12_04_000003_add_manual_payment_submissions_and_coverage_fields')->exists()) {
            return;
        }

        Schema::dropIfExists('customer_payment_submissions');
    }
};
