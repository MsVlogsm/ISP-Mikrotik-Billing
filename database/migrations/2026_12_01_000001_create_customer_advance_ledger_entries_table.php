<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customer_advance_ledger_entries')) {
            Schema::create('customer_advance_ledger_entries', function (Blueprint $table) {
                $table->id();
                $table->string('customer_unique_id', 255)->index();
                $table->enum('direction', ['credit', 'debit']);
                $table->string('transaction_type', 40);
                $table->decimal('amount', 11, 2)->unsigned();
                $table->unsignedBigInteger('related_transaction_id')->nullable()->index();
                $table->string('reference_type', 50)->nullable();
                $table->string('reference_id', 100)->nullable();
                $table->string('idempotency_key', 64)->unique();
                $table->date('bill_month')->nullable();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->index(['customer_unique_id', 'bill_month', 'transaction_type'], 'customer_advance_month_type_idx');
            });
        }

        $sourceTable = 'customer_advance_transactions';
        $sourceColumns = [
            'id',
            'customer_unique_id',
            'direction',
            'transaction_type',
            'amount',
            'related_transaction_id',
            'reference_type',
            'reference_id',
            'idempotency_key',
            'bill_month',
            'notes',
            'created_by',
            'created_at',
            'updated_at',
        ];
        $copyPreviousLedger = Schema::hasTable($sourceTable);

        if ($copyPreviousLedger) {
            foreach ($sourceColumns as $column) {
                if (! Schema::hasColumn($sourceTable, $column)) {
                    $copyPreviousLedger = false;
                    break;
                }
            }
        }

        if ($copyPreviousLedger) {
            DB::table($sourceTable)->orderBy('id')->chunk(500, function ($transactions) use ($sourceColumns) {
                foreach ($transactions as $transaction) {
                    $row = [];
                    foreach ($sourceColumns as $column) {
                        $row[$column] = $transaction->{$column};
                    }

                    DB::table('customer_advance_ledger_entries')->insertOrIgnore($row);
                }
            });
        }

        $now = date('Y-m-d H:i:s');
        DB::table('billing_infos')->where('advance', '>', 0)->orderBy('id')->chunk(500, function ($billings) use ($now) {
            foreach ($billings as $billing) {
                $summaryDate = DB::table('payment_summaries')
                    ->where('customer_payment_unique_id', $billing->customer_bill_unique_id)
                    ->orderByDesc('summary_date')
                    ->value('summary_date');
                $billMonth = $summaryDate ? date('Y-m-01', strtotime($summaryDate)) : date('Y-m-01');
                $referenceId = (string) $billing->id;
                $creditKey = hash('sha256', $billing->customer_bill_unique_id.'|legacy_opening_advance|'.$referenceId);
                $creditId = DB::table('customer_advance_ledger_entries')
                    ->where('idempotency_key', $creditKey)
                    ->value('id');

                if (! $creditId) {
                    $creditId = DB::table('customer_advance_ledger_entries')->insertGetId([
                        'customer_unique_id' => $billing->customer_bill_unique_id,
                        'direction' => 'credit',
                        'transaction_type' => 'legacy_opening_advance',
                        'amount' => $billing->advance,
                        'reference_type' => 'legacy_billing_info',
                        'reference_id' => $referenceId,
                        'idempotency_key' => $creditKey,
                        'bill_month' => $billMonth,
                        'notes' => 'Legacy advance already applied to the existing bill before Advance Ledger migration.',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                $debitKey = hash('sha256', $billing->customer_bill_unique_id.'|legacy_bill_adjustment|'.$referenceId.'|'.$creditId);
                DB::table('customer_advance_ledger_entries')->insertOrIgnore([
                    'customer_unique_id' => $billing->customer_bill_unique_id,
                    'direction' => 'debit',
                    'transaction_type' => 'legacy_bill_adjustment',
                    'amount' => $billing->advance,
                    'related_transaction_id' => $creditId,
                    'reference_type' => 'legacy_billing_info',
                    'reference_id' => $referenceId,
                    'idempotency_key' => $debitKey,
                    'bill_month' => $billMonth,
                    'notes' => 'Legacy advance consumption carried into the current bill.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    public function down(): void
    {
        // Preserve customer advance history during application rollback.
    }
};
