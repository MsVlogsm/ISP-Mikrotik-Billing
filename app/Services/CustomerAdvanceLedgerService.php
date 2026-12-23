<?php

namespace App\Services;

use App\Models\BillingInfo;
use App\Models\CollectionSummary;
use App\Models\CustomerAdvanceTransaction;
use App\Models\PaymentSummary;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

final class CustomerAdvanceLedgerService
{
    public function balance(string $customerUniqueId): float
    {
        $credits = CustomerAdvanceTransaction::query()
            ->where('customer_unique_id', $customerUniqueId)
            ->where('direction', 'credit')
            ->sum('amount');
        $debits = CustomerAdvanceTransaction::query()
            ->where('customer_unique_id', $customerUniqueId)
            ->where('direction', 'debit')
            ->sum('amount');

        return round(max(0, (float) $credits - (float) $debits), 2);
    }

    public function recordCollectionOverpayment(
        CollectionSummary $collection,
        BillingInfo $billing,
        float $currentDue,
        float $paymentAmount,
        ?string $notes = null,
        ?string $consumeAs = null
    ): float {
        $excess = round(max(0, $paymentAmount - max(0, $currentDue)), 2);
        if ($excess <= 0) {
            return 0.0;
        }

        $billMonth = Carbon::parse($collection->collection_date)->startOfMonth();
        $credit = $this->createEntry(
            $billing->customer_bill_unique_id,
            'credit',
            'overpayment',
            $excess,
            'collection_summary',
            (string) $collection->id,
            $billMonth,
            $notes
        );

        // Prepaid overpayments already extend paid validity. Keep that amount
        // visible in the ledger, but immediately record that it was consumed.
        $consumeAs ??= $billing->billing_type === 'prepaid' ? 'prepaid_expiry_extension' : null;
        if ($consumeAs !== null) {
            $this->allocateFromCredits(
                $billing->customer_bill_unique_id,
                $excess,
                $consumeAs,
                'collection_summary',
                (string) $collection->id,
                $billMonth,
                $notes,
                [$credit->id]
            );
        }

        return $excess;
    }

    public function overpaymentForMonth(string $customerUniqueId, Carbon $month): float
    {
        $credits = CustomerAdvanceTransaction::query()
            ->where('customer_unique_id', $customerUniqueId)
            ->where('direction', 'credit')
            ->where('transaction_type', 'overpayment')
            ->whereDate('bill_month', $month->copy()->startOfMonth()->toDateString())
            ->get(['id', 'amount']);

        if ($credits->isEmpty()) {
            return 0.0;
        }

        $creditIds = $credits->pluck('id');
        $reversed = CustomerAdvanceTransaction::query()
            ->whereIn('related_transaction_id', $creditIds)
            ->where('direction', 'debit')
            ->whereIn('transaction_type', ['payment_reversal', 'receipt_reversal', 'refund'])
            ->sum('amount');

        return round(max(0, (float) $credits->sum('amount') - (float) $reversed), 2);
    }

    public function recordCycleOverpayment(
        string $customerUniqueId,
        float $amount,
        Carbon $billMonth,
        ?int $createdBy = null
    ): void {
        if ($amount <= 0) {
            return;
        }

        $referenceId = $customerUniqueId.'|'.$billMonth->copy()->startOfMonth()->toDateString();
        $this->createEntry(
            $customerUniqueId,
            'credit',
            'cycle_overpayment',
            $amount,
            'billing_cycle',
            $referenceId,
            $billMonth,
            'Unallocated overpayment identified during monthly bill reconciliation.',
            $createdBy
        );
    }

    public function applyToBill(
        string $customerUniqueId,
        float $amount,
        PaymentSummary $paymentSummary,
        Carbon $billMonth,
        ?int $createdBy = null
    ): float {
        return $this->allocateFromCredits(
            $customerUniqueId,
            $amount,
            'bill_adjustment',
            'payment_summary',
            (string) $paymentSummary->id,
            $billMonth,
            'Advance applied to monthly bill.',
            null,
            $createdBy
        );
    }

    public function refund(
        string $customerUniqueId,
        float $amount,
        CollectionSummary $refundCollection,
        ?string $notes = null
    ): float {
        if ($amount > $this->balance($customerUniqueId) + 0.009) {
            throw ValidationException::withMessages([
                'amount' => 'Refund amount cannot exceed the available customer advance balance.',
            ]);
        }

        $allocated = $this->allocateFromCredits(
            $customerUniqueId,
            $amount,
            'refund',
            'collection_summary',
            (string) $refundCollection->id,
            Carbon::parse($refundCollection->collection_date)->startOfMonth(),
            $notes
        );

        if ($allocated < $amount - 0.009) {
            throw ValidationException::withMessages([
                'amount' => 'Refund amount cannot exceed the available customer advance balance.',
            ]);
        }

        return $allocated;
    }

    public function refundAmountFromMonth(CollectionSummary $refundCollection, Carbon $month): float
    {
        return round((float) CustomerAdvanceTransaction::query()
            ->where('customer_unique_id', $refundCollection->customer_collection_unique_id)
            ->where('direction', 'debit')
            ->where('transaction_type', 'refund')
            ->where('reference_type', 'collection_summary')
            ->where('reference_id', (string) $refundCollection->id)
            ->whereHas('relatedTransaction', function ($query) use ($month) {
                $query->whereDate('bill_month', $month->copy()->startOfMonth()->toDateString());
            })
            ->sum('amount'), 2);
    }

    public function reverseCurrentMonthOverpayment(
        string $customerUniqueId,
        float $amount,
        Carbon $billMonth,
        CollectionSummary $reversalCollection,
        ?string $notes = null
    ): float {
        return $this->allocateFromCredits(
            $customerUniqueId,
            $amount,
            'payment_reversal',
            'collection_summary',
            (string) $reversalCollection->id,
            $billMonth,
            $notes,
            null,
            null,
            ['overpayment'],
            $billMonth
        );
    }

    public function reverseCollectionOverpayment(CollectionSummary $collection): float
    {
        $credit = CustomerAdvanceTransaction::query()
            ->where('customer_unique_id', $collection->customer_collection_unique_id)
            ->where('direction', 'credit')
            ->where('transaction_type', 'overpayment')
            ->where('reference_type', 'collection_summary')
            ->where('reference_id', (string) $collection->id)
            ->lockForUpdate()
            ->first();

        if (! $credit) {
            return 0.0;
        }

        $alreadyDebited = (float) CustomerAdvanceTransaction::query()
            ->where('related_transaction_id', $credit->id)
            ->sum('amount');
        $available = round((float) $credit->amount - $alreadyDebited, 2);

        if ($available < (float) $credit->amount - 0.009) {
            throw ValidationException::withMessages([
                'collection' => 'This receipt has an Advance allocation or refund. Reverse those ledger entries before deleting the receipt.',
            ]);
        }

        return $this->allocateFromCredits(
            $collection->customer_collection_unique_id,
            (float) $credit->amount,
            'receipt_reversal',
            'collection_delete',
            (string) $collection->id,
            Carbon::parse($collection->collection_date)->startOfMonth(),
            'Advance credit reversed because its source receipt was deleted.',
            [$credit->id]
        );
    }

    private function allocateFromCredits(
        string $customerUniqueId,
        float $amount,
        string $transactionType,
        string $referenceType,
        string $referenceId,
        ?Carbon $billMonth = null,
        ?string $notes = null,
        ?array $creditIds = null,
        ?int $createdBy = null,
        ?array $creditTypes = null,
        ?Carbon $creditMonth = null
    ): float {
        $remaining = round(max(0, $amount), 2);
        if ($remaining <= 0) {
            return 0.0;
        }

        $query = CustomerAdvanceTransaction::query()
            ->where('customer_unique_id', $customerUniqueId)
            ->where('direction', 'credit')
            ->orderBy('id')
            ->lockForUpdate();

        if ($creditIds !== null) {
            $query->whereIn('id', $creditIds);
        }
        if ($creditTypes !== null) {
            $query->whereIn('transaction_type', $creditTypes);
        }
        if ($creditMonth !== null) {
            $query->whereDate('bill_month', $creditMonth->copy()->startOfMonth()->toDateString());
        }

        $credits = $query->get();
        $allocated = 0.0;

        foreach ($credits as $credit) {
            if ($remaining <= 0.009) {
                break;
            }

            $alreadyDebited = (float) CustomerAdvanceTransaction::query()
                ->where('related_transaction_id', $credit->id)
                ->sum('amount');
            $available = round(max(0, (float) $credit->amount - $alreadyDebited), 2);
            $take = min($remaining, $available);

            if ($take <= 0) {
                continue;
            }

            $this->createEntry(
                $customerUniqueId,
                'debit',
                $transactionType,
                $take,
                $referenceType,
                $referenceId,
                $billMonth,
                $notes,
                $createdBy,
                (int) $credit->id
            );

            $remaining = round($remaining - $take, 2);
            $allocated = round($allocated + $take, 2);
        }

        return $allocated;
    }

    private function createEntry(
        string $customerUniqueId,
        string $direction,
        string $transactionType,
        float $amount,
        ?string $referenceType,
        ?string $referenceId,
        ?Carbon $billMonth,
        ?string $notes,
        ?int $createdBy = null,
        ?int $relatedTransactionId = null
    ): CustomerAdvanceTransaction {
        $idempotencyKey = hash('sha256', implode('|', [
            $customerUniqueId,
            $direction,
            $transactionType,
            $referenceType ?? '',
            $referenceId ?? '',
            $relatedTransactionId ?? '',
        ]));

        return CustomerAdvanceTransaction::query()->firstOrCreate(
            ['idempotency_key' => $idempotencyKey],
            [
                'customer_unique_id' => $customerUniqueId,
                'direction' => $direction,
                'transaction_type' => $transactionType,
                'amount' => round($amount, 2),
                'related_transaction_id' => $relatedTransactionId,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'bill_month' => $billMonth?->copy()->startOfMonth()->toDateString(),
                'notes' => $notes,
                'created_by' => $createdBy ?? auth()->id(),
            ]
        );
    }
}
