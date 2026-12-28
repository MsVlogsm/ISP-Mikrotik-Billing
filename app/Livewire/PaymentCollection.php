<?php

namespace App\Livewire;

use App\Http\Controllers\CustomersController;
use App\Http\Controllers\SMSController;
use App\Models\BillingInfo;
use App\Services\PrepaidExpiryGuard;
use App\Services\CustomerAdvanceLedgerService;
use App\Models\CollectionSummary;
use App\Models\CustomersInfo;
use App\Services\PrepaidBillingCycle;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

class PaymentCollection extends Component
{
    use WithPagination;

    public $user_list;

    public $customer_list = '';

    public ?CustomersInfo $info_data = null;

    public $collectionSummary = [];

    public $highlightedIndex = 0;

    public $customers = [];

    public $limit = 10;

    public $hasMoreCustomers = false;

    // In your Livewire component
    public $total_amount = 0;

    public $paid_amount;

    public $due_amount = '';

    public $expire_date = '';

    public $expiry_mode = 'date_to_date';

    public $expire_date_manually_set = false;

    public $advance_paid = 0;

    public $payment_method = 'cash';

    public $transaction_id = '';

    public $payment_details = '';

    public $collection_date = '';

    public $send_sms = true;

    /** Stable across retries of one Livewire payment request. */
    public $payment_attempt_key = '';

    public function boot(): void
    {
        $this->authorizePaymentCollection();
    }

    public function mount()
    {
        $this->authorizePaymentCollection();
        $this->payment_attempt_key = (string) Str::uuid();

        return true;
    }

    private function authorizePaymentCollection(): void
    {
        abort_unless(hasAccess(['Super Admin'], ['payment-collection']), 403, 'You do not have permission to collect payments.');
    }
    
    /**
     * Returns a CustomersInfo query builder scoped to the reseller's
     * own customers when the logged-in user is a Reseller, otherwise
     * returns an unscoped query for admins.
     */
    private function resellerScope()
    {
        $user = auth()->user();

        if ($user->hasRole('Reseller') && $user->reseller) {
            return CustomersInfo::where('reseller_id', $user->reseller->id);
        }

        return CustomersInfo::query();
    }

    public function updatingCustomerList()
    {
        $this->limit = 10;
        $this->hasMoreCustomers = false;
    }

    public function updatedCustomerList()
    {
        if (filled($this->customer_list)) {
            // Fetch one extra row so the mobile dropdown knows whether another page exists.
            $results = $this->resellerScope()
                ->search($this->customer_list)
                ->leftJoin('p_p_p_secrets', 'p_p_p_secrets.id', '=', 'customers_infos.ppp_user_id')
                ->with('customerAddress')
                ->select('customers_infos.id', 'customers_infos.customer_unique_id', 'customers_infos.customer_name', 'customers_infos.email', 'customers_infos.mobile', 'customers_infos.status', 'p_p_p_secrets.username as username')
                ->orderBy('customers_infos.id')
                ->take($this->limit + 1)
                ->get();

            $this->hasMoreCustomers = $results->count() > $this->limit;
            $this->customers = $results->take($this->limit)->values();
        } else {
            $this->customers = [];
            $this->hasMoreCustomers = false;
        }

        // Reset highlighted index whenever the list updates
        $this->highlightedIndex = 0;
    }

    public function loadMore()
    {
        if (! $this->hasMoreCustomers || ! filled($this->customer_list)) {
            return;
        }

        $this->limit += 10;
        $this->updatedCustomerList();
    }

    public function incrementHighlight()
    {
        if ($this->highlightedIndex < count($this->customers) - 1) {
            $this->highlightedIndex++;
        }
    }

    public function decrementHighlight()
    {
        if ($this->highlightedIndex > 0) {
            $this->highlightedIndex--;
        }
    }

    public function selectHighlightedCustomer()
    {
        if (isset($this->customers[$this->highlightedIndex])) {
            $selectedCustomer = $this->customers[$this->highlightedIndex];
            $this->selectCustomer(encrypt($selectedCustomer->customer_unique_id));
        }
    }

    public function updatedCollectionDate(): void
    {
        if ($this->info_data?->billing?->billing_type === 'prepaid' && $this->expiry_mode === 'manual') {
            return;
        }

        $this->expire_date_manually_set = false;

        if ($this->info_data?->billing) {
            $this->calculatePayment();
        }
    }

    public function updatedExpireDate(): void
    {
        $this->expire_date_manually_set = true;
        $this->expiry_mode = 'manual';
    }

    public function updatedExpiryMode(): void
    {
        if ($this->info_data?->billing?->billing_type !== 'prepaid') {
            return;
        }

        $this->expire_date_manually_set = false;

        if ($this->expiry_mode === 'manual') {
            $timezone = config('app.timezone') ?: 'Asia/Dhaka';
            $expiry = $this->info_data->billing->auto_disable_date;
            $this->expire_date = $expiry
                ? Carbon::parse($expiry, $timezone)->toDateString()
                : '';

            return;
        }

        $this->calculatePayment();
    }

    public function calculatePayment()
    {
        if (! $this->info_data?->billing) {
            return;
        }

        $timezone = config('app.timezone') ?: 'Asia/Dhaka';
        $collectionDate = filled($this->collection_date)
            ? Carbon::parse($this->collection_date, $timezone)
            : now($timezone);
        $manualExpirySelected = $this->expiry_mode === 'manual' || $this->expire_date_manually_set;
        $preview = app(\App\Services\ManualPaymentCollectionService::class)->preview(
            $this->info_data,
            $this->info_data->billing,
            max(0, (float) ($this->paid_amount ?? 0)),
            $collectionDate,
            $manualExpirySelected ? $this->expire_date : null,
            $this->expiry_mode
        );

        $this->due_amount = $preview['due_amount'];
        $this->advance_paid = $preview['advance_paid'];

        if (! $this->expire_date_manually_set) {
            $this->expire_date = $preview['expiry_date'];
        }
    }

    public function selectCustomer($value)
    {
        $this->authorizePaymentCollection();
        // $this->paid_amount;
        $this->expire_date = '';
        $this->expire_date_manually_set = false;
        $this->expiry_mode = 'date_to_date';
        $customer_id = decrypt($value);
        $this->customer_list = '';
        $this->customers = [];
        $this->hasMoreCustomers = false;
        $this->info_data = $this->resellerScope()
            ->where('customer_unique_id', $customer_id)
            ->with([
                'customerAddress',
                'billing',
                'official',
                'pppUser',
                'reseller',
                // 'collectionSummary' => function ($query) {
                //     $query->whereMonth('collection_date', Carbon::now()->month)
                //         ->whereYear('collection_date', Carbon::now()->year);
                // }
            ])
            ->first();
        $this->collectionSummary = CollectionSummary::where('customer_collection_unique_id', $customer_id)
            ->whereMonth('collection_date', Carbon::now()->month)
            ->whereYear('collection_date', Carbon::now()->year)
            ->get();
        $this->paid_amount = '';
        $this->payment_method = 'cash';
        $this->transaction_id = '';
        $this->payment_details = '';
        $this->collection_date = now()->format('Y-m-d\TH:i');
        $this->send_sms = true;
        $this->payment_attempt_key = (string) Str::uuid();
        $this->total_amount = $this->info_data->billing->due_amount;
        $this->due_amount = (float) $this->total_amount;
        if ($this->info_data->billing->billing_type === 'prepaid') {
            $this->expire_date = $this->info_data->billing->auto_disable_date
                ? Carbon::parse($this->info_data->billing->auto_disable_date)->toDateString()
                : '';
        }
    }

    public function savePayment(): bool
    {
        // Payment recording and service activation are separate operations.
        // A failed activation must never make the operator submit the receipt again.
        return $this->paymentSubmit();
    }

    public function paymentSubmit(): bool
    {
        $this->authorizePaymentCollection();
        if (! $this->info_data || ! $this->info_data->billing) {
            flash()->error('Select a valid customer with billing information first.');
            return false;
        }

        $isPrepaid = $this->info_data->billing->billing_type === 'prepaid';
        $manualExpirySelected = $this->expiry_mode === 'manual' || $this->expire_date_manually_set;
        $monthlyRent = (float) $this->info_data->billing->monthly_rent;
        $resellerProrationEnabled = (bool) ($this->info_data->reseller?->getSetting('use_prorated_validity', true) ?? true);
        $partialPrepaidWithoutProration = $isPrepaid
            && ! $resellerProrationEnabled
            && $monthlyRent > 0
            && (float) $this->paid_amount > 0
            && (float) $this->paid_amount < $monthlyRent
            && ! $manualExpirySelected;

        $this->validate([
            'paid_amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'payment_method' => ['required', Rule::in(['cash', 'bkash', 'nagad', 'rocket', 'bank', 'other'])],
            'transaction_id' => ['nullable', 'string', 'max:120', Rule::unique('collection_summaries', 'transaction_id')->where(fn ($q) => $q->whereNotNull('transaction_id'))],
            'payment_details' => ['nullable', 'string', 'max:2000'],
            'collection_date' => ['required', 'date', 'before_or_equal:now'],
            'expiry_mode' => [$isPrepaid ? 'required' : 'nullable', Rule::in(['date_to_date', 'fixed_30_days', 'manual'])],
            'expire_date' => [$isPrepaid && ! $manualExpirySelected && ! $partialPrepaidWithoutProration ? 'nullable' : 'required', 'date_format:Y-m-d'],
            'send_sms' => ['boolean'],
        ]);

        if ($isPrepaid && $manualExpirySelected
            && Carbon::parse($this->expire_date)->startOfDay()->lte(Carbon::parse($this->collection_date)->startOfDay())) {
            $this->addError('expire_date', 'The new expiry date must be after the collection date.');
            return false;
        }

        try {
            $result = app(\App\Services\ManualPaymentCollectionService::class)->collect(auth()->user(), [
                'customer_id' => $this->info_data->customer_unique_id,
                'amount' => $this->paid_amount,
                'payment_method' => $this->payment_method,
                'transaction_id' => $this->transaction_id,
                'notes' => $this->payment_details,
                'collection_date' => $this->collection_date,
                'expiry_date' => $manualExpirySelected ? $this->expire_date : null,
                'expiry_mode' => $manualExpirySelected ? 'manual' : $this->expiry_mode,
                'payment_attempt_key' => $this->payment_attempt_key,
                'send_sms' => $this->send_sms,
            ]);
        } catch (ValidationException $exception) {
            if (isset($exception->errors()['notes'])) {
                $this->addError('payment_details', $exception->errors()['notes'][0]);
                return false;
            }

            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);
            \Log::error('Payment collection transaction failed.', [
                'customer_unique_id' => $this->info_data->customer_unique_id,
                'payment_attempt_key' => $this->payment_attempt_key,
                'error' => $exception->getMessage(),
            ]);
            sweetalert()->error('Unable to process the payment action. Check Collection History before retrying.', ['title' => 'Payment not confirmed']);
            return false;
        }

        if ($result['duplicate']) {
            flash()->warning('This payment request was already recorded. Do not submit it again.');
            return false;
        }

        foreach ($result['warnings'] as $warning) {
            flash()->warning($warning);
        }

        flash()->success('Payment recorded successfully. Check Collection History before making another receipt.');
        if ($result['sms_message']) {
            if ($result['sms_sent']) {
                flash()->success($result['sms_message']);
            } else {
                flash()->warning($result['sms_message']);
            }
        }

        $this->reset();
        $this->payment_attempt_key = (string) Str::uuid();
        $this->dispatch('focusInput');

        return true;
    }

    public function enableSelectedCustomerWithoutPayment(): bool
    {
        $this->authorizePaymentCollection();
        if (! $this->info_data || ! in_array($this->info_data->status, ['pending', 'disable'], true)) {
            flash()->warning('Select a pending or disabled customer first.');
            return false;
        }

        $customerUniqueId = (string) $this->info_data->customer_unique_id;
        $billing = BillingInfo::where('customer_bill_unique_id', $customerUniqueId)->first();
        if ($billing?->billing_type === 'prepaid') {
            if ((float) $billing->due_amount > 0.009
                || ! $billing->auto_disable_date
                || Carbon::parse($billing->auto_disable_date)->startOfDay()->lte(today())) {
                flash()->warning('Prepaid expiry/payment balance must be reconciled first. This action will not create another payment.');
                return false;
            }
        }

        try {
            $response = (new CustomersController)->customerEnable(encrypt($customerUniqueId));
            $result = $response instanceof \Illuminate\Http\JsonResponse ? $response->getData(true) : [];
            if (($result['success'] ?? true) === false) {
                flash()->error($result['message'] ?? 'Customer activation failed.');
                return false;
            }
            if (! empty($result['router_sync_pending'])) {
                flash()->warning('Customer enabled in billing. MikroTik activation is queued; no new payment was recorded.');
            } else {
                flash()->success('Customer enabled. No new payment was recorded.');
            }
            $this->info_data->refresh();
            $this->info_data->load('billing', 'pppUser');
            return true;
        } catch (\Throwable $e) {
            report($e);
            flash()->error('Enable retry failed. No new payment was recorded.');
            return false;
        }
    }

    public function render()
    {
        $this->authorizePaymentCollection();

        return view('livewire.payment-collection')->layout('layouts.app');
    }
}