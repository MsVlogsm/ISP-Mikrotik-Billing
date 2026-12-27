<?php

namespace App\Services;

use App\Events\PackagePurchased;
use App\Http\Controllers\CustomersController;
use App\Http\Controllers\SMSController;
use App\Models\BillingInfo;
use App\Models\CollectionSummary;
use App\Models\CustomersInfo;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ManualPaymentCollectionService
{
    public function preview(
        CustomersInfo $customer,
        BillingInfo $billing,
        float $amount,
        Carbon $collectionDate,
        ?string $manualExpiry = null
    ): array {
        $currentDue = (float) $billing->due_amount;
        $dueAmount = max(0, round($currentDue - $amount, 2));
        $advancePaid = max(0, round($amount - max(0, $currentDue), 2));
        $proratedExpiry = filled($manualExpiry)
            ? null
            : $this->calculateProratedPrepaidExpiry($customer, $billing, $amount, $collectionDate);

        if ($proratedExpiry) {
            $expiry = $proratedExpiry;
        } elseif (filled($manualExpiry)) {
            $expiry = Carbon::parse($manualExpiry)->startOfDay();
        } elseif ($billing->billing_type === 'prepaid') {
            $expiry = $this->calculatePrepaidExpiry(
                $customer,
                $billing,
                $currentDue,
                $amount,
                $collectionDate
            );
        } else {
            $expiry = $this->calculatePostpaidExpiry(
                $billing,
                $dueAmount,
                $advancePaid,
                $amount,
                $collectionDate
            );
        }

        return [
            'due_amount' => $dueAmount,
            'advance_paid' => $advancePaid,
            'expiry_date' => $expiry?->toDateString()
                ?: ($billing->auto_disable_date ? Carbon::parse($billing->auto_disable_date)->toDateString() : ''),
            'expiry_to_save' => $expiry?->toDateString(),
        ];
    }

    public function requiredPaymentAmount(BillingInfo $billing): float
    {
        $currentDue = round((float) $billing->due_amount, 2);

        if ($currentDue > 0.009) {
            return $currentDue;
        }

        return $billing->billing_type === 'prepaid'
            ? round((float) $billing->monthly_rent, 2)
            : 0.0;
    }

    public function collect(User $collector, array $input): array
    {
        $attemptKey = filled($input['payment_attempt_key'] ?? null)
            ? (string) $input['payment_attempt_key']
            : (string) Str::uuid();

        $existingAttempt = CollectionSummary::query()
            ->where('payment_attempt_key', $attemptKey)
            ->first();

        if ($existingAttempt) {
            return $this->existingAttemptResult($existingAttempt, $input);
        }

        $validated = Validator::make(array_merge($input, [
            'payment_attempt_key' => $attemptKey,
        ]), [
            'customer_id' => ['required', 'string', 'max:100', 'exists:customers_infos,customer_unique_id'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'payment_method' => ['required', Rule::in(['cash', 'bkash', 'nagad', 'rocket', 'bank', 'other'])],
            'transaction_id' => ['nullable', 'string', 'max:120', Rule::unique('collection_summaries', 'transaction_id')->where(fn ($query) => $query->whereNotNull('transaction_id'))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'collection_date' => ['required', 'date', 'before_or_equal:now'],
            'expiry_date' => ['nullable', 'date'],
            'payment_attempt_key' => ['required', 'uuid'],
            'send_sms' => ['sometimes', 'boolean'],
            'enforce_exact_amount' => ['sometimes', 'boolean'],
        ])->validate();

        $customer = CustomersInfo::query()
            ->with(['billing', 'pppUser', 'reseller'])
            ->where('customer_unique_id', trim($validated['customer_id']))
            ->firstOrFail();

        if (! $customer->billing) {
            throw ValidationException::withMessages([
                'customer_id' => 'Billing information is not configured for this customer.',
            ]);
        }

        $amount = round((float) $validated['amount'], 2);
        $collectionDate = Carbon::parse($validated['collection_date']);
        $manualExpiry = filled($validated['expiry_date'] ?? null)
            ? (string) $validated['expiry_date']
            : null;

        if (
            $customer->billing->billing_type === 'prepaid'
            && $manualExpiry
            && Carbon::parse($manualExpiry)->startOfDay()->lte($collectionDate->copy()->startOfDay())
        ) {
            throw ValidationException::withMessages([
                'expiry_date' => 'The new expiry date must be after the collection date.',
            ]);
        }

        $transactionId = filled($validated['transaction_id'] ?? null)
            ? trim((string) $validated['transaction_id'])
            : null;
        $notes = filled($validated['notes'] ?? null)
            ? trim((string) $validated['notes'])
            : null;

        if (! $transactionId && ! $notes) {
            $duplicateReceipt = CollectionSummary::query()
                ->where('customer_collection_unique_id', $customer->customer_unique_id)
                ->where('payment_status', 'paid')
                ->where('payment_method', $validated['payment_method'])
                ->where('collection_amount', $amount)
                ->whereNull('transaction_id')
                ->whereDate('collection_date', $collectionDate->toDateString())
                ->exists();

            if ($duplicateReceipt) {
                throw ValidationException::withMessages([
                    'notes' => 'An identical payment is already recorded for this customer today. Check Collection History. For a separate real receipt, enter its receipt/reference ID or explain it in Notes.',
                ]);
            }
        }

        try {
            $result = DB::transaction(function () use (
                $customer,
                $collector,
                $validated,
                $attemptKey,
                $amount,
                $collectionDate,
                $manualExpiry,
                $transactionId,
                $notes
            ): array {
                $existing = CollectionSummary::query()
                    ->where('payment_attempt_key', $attemptKey)
                    ->first();

                if ($existing) {
                    return $this->existingAttemptResult($existing, $validated);
                }

                if (($validated['enforce_exact_amount'] ?? false) === true) {
                    $customer = CustomersInfo::query()
                        ->where('customer_unique_id', $customer->customer_unique_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $customerStatus = strtolower(trim((string) $customer->status));
                    if (! in_array($customerStatus, ['active', 'disable', 'pending'], true)) {
                        throw ValidationException::withMessages([
                            'customer_id' => 'This customer account is not eligible for online payment.',
                        ]);
                    }
                }

                $billing = BillingInfo::query()
                    ->where('customer_bill_unique_id', $customer->customer_unique_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (($validated['enforce_exact_amount'] ?? false) === true) {
                    $requiredAmount = $this->requiredPaymentAmount($billing);

                    if ($requiredAmount <= 0.009 || abs($amount - $requiredAmount) > 0.009) {
                        throw ValidationException::withMessages([
                            'amount' => 'The payment amount no longer matches the current payable bill. Refresh the customer quote and try again.',
                        ]);
                    }
                }

                if (! $transactionId && ! $notes) {
                    $duplicateReceipt = CollectionSummary::query()
                        ->where('customer_collection_unique_id', $customer->customer_unique_id)
                        ->where('payment_status', 'paid')
                        ->where('payment_method', $validated['payment_method'])
                        ->where('collection_amount', $amount)
                        ->whereNull('transaction_id')
                        ->whereDate('collection_date', $collectionDate->toDateString())
                        ->exists();

                    if ($duplicateReceipt) {
                        throw ValidationException::withMessages([
                            'notes' => 'An identical payment is already recorded for this customer today. Check Collection History. For a separate real receipt, enter its receipt/reference ID or explain it in Notes.',
                        ]);
                    }
                }

                $currentDue = (float) $billing->due_amount;
                $preview = $this->preview($customer, $billing, $amount, $collectionDate, $manualExpiry);

                if ($billing->billing_type === 'prepaid') {
                    if ($preview['expiry_to_save']) {
                        $billing->auto_disable_date = $preview['expiry_to_save'];
                    }
                } else {
                    $billing->auto_disable_date = $preview['expiry_to_save'];
                }

                $collection = CollectionSummary::create([
                    'customer_collection_unique_id' => $customer->customer_unique_id,
                    'collection_date' => $collectionDate,
                    'collection_amount' => $amount,
                    'collected_by' => $collector->email,
                    'payment_type' => $validated['payment_method'] === 'cash' ? 'cash' : 'online',
                    'payment_method' => $validated['payment_method'],
                    'transaction_id' => $transactionId,
                    'payment_attempt_key' => $attemptKey,
                    'details' => $notes,
                    'payment_status' => 'paid',
                    'invoice_no' => CollectionSummary::nextInvoiceNumber(),
                ]);

                app(CustomerAdvanceLedgerService::class)->recordCollectionOverpayment(
                    $collection,
                    $billing,
                    $currentDue,
                    $amount,
                    $notes
                );

                $billing->paid_amount = round((float) $billing->paid_amount + $amount, 2);
                $billing->paid_date = $collectionDate;
                $billing->due_amount = $preview['due_amount'];

                if ($billing->billing_type === 'prepaid') {
                    app(PrepaidExpiryGuard::class)->saveAfterPaidCollection($billing);
                } else {
                    $billing->save();
                }

                return [
                    'duplicate' => false,
                    'collection' => $collection,
                    'billing' => $billing->fresh(),
                    'preview' => $preview,
                ];
            });
        } catch (QueryException $exception) {
            $existing = CollectionSummary::query()
                ->where('payment_attempt_key', $attemptKey)
                ->first();

            if ($existing) {
                return $this->existingAttemptResult($existing, $validated);
            }

            throw $exception;
        }

        if ($result['duplicate']) {
            return $result;
        }

        return $this->finishCollection(
            $customer,
            $result['collection'],
            (float) $amount,
            (bool) ($validated['send_sms'] ?? true)
        );
    }

    private function existingAttemptResult(CollectionSummary $existing, array $input): array
    {
        if (($input['enforce_exact_amount'] ?? false) === true) {
            $existingTransactionId = filled($existing->transaction_id)
                ? trim((string) $existing->transaction_id)
                : null;
            $requestedTransactionId = filled($input['transaction_id'] ?? null)
                ? trim((string) $input['transaction_id'])
                : null;

            $matches = $existing->customer_collection_unique_id === trim((string) ($input['customer_id'] ?? ''))
                && abs(round((float) $existing->collection_amount, 2) - round((float) ($input['amount'] ?? 0), 2)) <= 0.009
                && strtolower((string) $existing->payment_method) === strtolower(trim((string) ($input['payment_method'] ?? '')))
                && $existingTransactionId === $requestedTransactionId;

            if (! $matches) {
                throw new ConflictHttpException('This payment attempt key has already been used with different payment details.');
            }
        }

        return ['duplicate' => true, 'collection' => $existing];
    }

    private function calculateProratedPrepaidExpiry(
        CustomersInfo $customer,
        BillingInfo $billing,
        float $amount,
        Carbon $collectionDate
    ): ?Carbon {
        $monthlyRent = (float) $billing->monthly_rent;
        $reseller = $customer->reseller;
        $prorationEnabled = $reseller
            ? (bool) $reseller->getSetting('use_prorated_validity', true)
            : true;

        if (
            $billing->billing_type !== 'prepaid'
            || ! $prorationEnabled
            || $monthlyRent <= 0
            || $amount <= 0
            || $amount >= $monthlyRent
        ) {
            return null;
        }

        $timezone = config('app.timezone') ?: 'Asia/Dhaka';
        $days = max(1, (int) round(($amount / $monthlyRent) * 30));
        $currentExpiry = $billing->auto_disable_date;
        $hasFutureExpiry = $currentExpiry
            && Carbon::parse($currentExpiry, $timezone)->startOfDay()->gt($collectionDate->copy()->startOfDay());
        $baseDate = $hasFutureExpiry
            ? Carbon::parse($currentExpiry, $timezone)
            : $collectionDate->copy();

        return $baseDate->startOfDay()->addDays($days);
    }

    private function calculatePrepaidExpiry(
        CustomersInfo $customer,
        BillingInfo $billing,
        float $currentDue,
        float $amount,
        Carbon $collectionDate
    ): ?Carbon {
        $connectionDate = $customer->connection_date ?: $collectionDate;
        $currentExpiry = $billing->auto_disable_date;
        $hasFutureExpiry = $currentExpiry
            && Carbon::parse($currentExpiry)->startOfDay()->gt($collectionDate->copy()->startOfDay());

        if ($hasFutureExpiry) {
            $advanceAmount = max(0, round($amount - max(0, $currentDue), 2));

            if ($advanceAmount <= 0.009) {
                return PrepaidBillingCycle::alignToConnectionDay($connectionDate, $currentExpiry);
            }

            return PrepaidBillingCycle::expiryAfterPayment(
                $connectionDate,
                $currentExpiry,
                0,
                $advanceAmount,
                (float) $billing->monthly_rent,
                $collectionDate
            );
        }

        return PrepaidBillingCycle::expiryAfterPayment(
            $connectionDate,
            null,
            $currentDue,
            $amount,
            (float) $billing->monthly_rent,
            $collectionDate
        );
    }

    private function calculatePostpaidExpiry(
        BillingInfo $billing,
        float $dueAmount,
        float $advancePaid,
        float $amount,
        Carbon $collectionDate
    ): Carbon {
        if ($amount <= 0) {
            return $collectionDate->copy()->addMonthNoOverflow();
        }

        $rent = max(1, (int) $billing->monthly_rent);
        if ($dueAmount > 0) {
            $extraMonth = (int) floor($dueAmount / $rent);
            $base = $collectionDate->copy();

            return $extraMonth < (int) $billing->auto_disable_month
                ? $base->subMonths($extraMonth)
                : $base->subMonths((int) $billing->auto_disable_month)->addMonth();
        }

        if ($advancePaid > 0) {
            $extraMonth = 1 + (int) floor($advancePaid / $rent);

            return $collectionDate->copy()->addMonthsNoOverflow($extraMonth);
        }

        return $collectionDate->copy()->addMonthNoOverflow();
    }

    private function finishCollection(
        CustomersInfo $customer,
        CollectionSummary $collection,
        float $amount,
        bool $sendSms
    ): array {
        $warnings = [];
        $smsMessage = null;
        $smsSent = false;

        $freshCustomer = CustomersInfo::with('billing', 'pppUser')
            ->where('customer_unique_id', $customer->customer_unique_id)
            ->first();

        if ($freshCustomer && in_array($freshCustomer->status, ['pending', 'disable'], true)) {
            $canEnable = true;
            if ($freshCustomer->billing?->billing_type === 'prepaid') {
                $canEnable = (float) $freshCustomer->billing->due_amount <= 0.009
                    && $freshCustomer->billing->auto_disable_date
                    && Carbon::parse($freshCustomer->billing->auto_disable_date)->startOfDay()->gt(today());
            }

            if ($canEnable) {
                try {
                    $response = (new CustomersController)->customerEnable(encrypt($customer->customer_unique_id));
                    $enableResult = $response instanceof JsonResponse ? $response->getData(true) : [];

                    if (($enableResult['success'] ?? true) === false) {
                        $warnings[] = 'Payment recorded. Activation did not finish: '.($enableResult['message'] ?? 'Use Retry Enable without collecting another payment.');
                    } elseif (! empty($enableResult['router_sync_pending'])) {
                        $warnings[] = 'Payment recorded. MikroTik activation is queued. Do not collect the same bill again; use Retry Enable if needed.';
                    }
                } catch (\Throwable $activationError) {
                    report($activationError);
                    $warnings[] = 'Payment recorded, but activation could not be confirmed. Use Retry Enable without collecting another payment.';
                }
            } elseif ($freshCustomer->billing?->billing_type === 'prepaid') {
                $warnings[] = 'Payment recorded, but the prepaid due is not fully covered. Customer was not enabled.';
            }
        }

        try {
            event(new PackagePurchased($freshCustomer ?: $customer, $amount));

            if ($sendSms && $freshCustomer) {
                $smsData = [
                    'recipient' => $freshCustomer->mobile,
                    'customer_name' => $freshCustomer->customer_name,
                    'collection_amount' => $amount,
                    'ip_or_user_name' => $freshCustomer->pppUser->username ?? '',
                    'due_amount' => $freshCustomer->billing?->due_amount,
                    'company_name' => siteUrlSettings('site_name'),
                ];
                $smsResponse = app(SMSController::class)->paymentCollectionSMS($smsData);
                if ($smsResponse && $smsResponse->isSuccessful()) {
                    $smsSent = true;
                    $smsMessage = $smsResponse->getMessage();
                } else {
                    $smsMessage = 'Payment was recorded, but the SMS receipt was not confirmed.';
                }
            }
        } catch (\Throwable $notificationError) {
            report($notificationError);
            $smsMessage = 'Payment was recorded. A post-payment notification failed; do not submit the receipt again.';
        }

        return [
            'duplicate' => false,
            'collection' => $collection->fresh(),
            'customer' => $freshCustomer,
            'billing' => [
                'due_amount' => (float) ($freshCustomer?->billing?->due_amount ?? 0),
                'expiry_date' => $freshCustomer?->billing?->auto_disable_date,
            ],
            'warnings' => $warnings,
            'sms_message' => $smsMessage,
            'sms_sent' => $smsSent,
        ];
    }
}
