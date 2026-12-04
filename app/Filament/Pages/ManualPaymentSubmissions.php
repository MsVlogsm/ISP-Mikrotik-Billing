<?php

namespace App\Filament\Pages;

use App\Models\CollectionSummary;
use App\Models\CustomerPaymentSubmission;
use App\Models\CustomersInfo;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Livewire\WithFileUploads;

class ManualPaymentSubmissions extends Page
{
    use WithFileUploads;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';
    protected string $view = 'filament.pages.manual-payment-submissions';
    protected static ?string $navigationLabel = 'Manual Payment Submission';
    protected static string|\UnitEnum|null $navigationGroup = 'Billing & Finance';
    protected static ?string $title = 'Manual Payment Submission';
    protected static ?int $navigationSort = 5;

    public string $amount = '';
    public string $paymentMethod = 'cash';
    public string $transactionReference = '';
    public string $paidAt = '';
    public string $customerNote = '';
    public $proof = null;

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->guard('ppp')->check();
    }

    public function mount(): void
    {
        abort_unless(Auth::guard('ppp')->check(), 403);
        $this->paidAt = now()->format('Y-m-d\TH:i');
    }

    protected function customerProfile(): ?CustomersInfo
    {
        $pppUser = Auth::guard('ppp')->user();
        return $pppUser ? CustomersInfo::where('ppp_user_id', $pppUser->id)->first() : null;
    }

    public function submit(): void
    {
        $customer = $this->customerProfile();
        abort_unless($customer, 403, 'Your PPP account is not linked to a customer profile.');

        $data = $this->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'paymentMethod' => ['required', 'in:cash,bank,bkash,nagad,rocket,other'],
            'transactionReference' => ['nullable', 'string', 'max:120'],
            'paidAt' => ['required', 'date', 'before_or_equal:now'],
            'customerNote' => ['nullable', 'string', 'max:1000'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $reference = trim($data['transactionReference']);
        if ($reference === '' && ! $this->proof) {
            $this->addError('proof', 'Add a transaction reference or upload a deposit slip / receipt.');
            return;
        }

        $referenceHash = $reference !== ''
            ? CustomerPaymentSubmission::referenceHash($data['paymentMethod'], $reference)
            : null;
        if ($reference !== '' && (
            CollectionSummary::where('transaction_id', $reference)->exists()
            || CustomerPaymentSubmission::where('reference_hash', $referenceHash)->exists()
        )) {
            $this->addError('transactionReference', 'This transaction reference has already been submitted or recorded.');
            return;
        }

        $proofPath = $this->proof?->store('payment-submissions', 'local');
        CustomerPaymentSubmission::create([
            'customer_id' => $customer->id,
            'payment_method' => $data['paymentMethod'],
            'amount' => round((float) $data['amount'], 2),
            'transaction_reference' => $reference !== '' ? $reference : null,
            'reference_hash' => $referenceHash,
            'paid_at' => $data['paidAt'],
            'proof_path' => $proofPath,
            'customer_note' => $data['customerNote'] ?: null,
            'status' => 'pending',
        ]);

        $this->reset(['amount', 'transactionReference', 'customerNote', 'proof']);
        $this->paymentMethod = 'cash';
        $this->paidAt = now()->format('Y-m-d\TH:i');
        session()->flash('submission_success', 'Payment submitted for admin verification. It has not been added to your paid ledger yet.');
    }

    public function getCustomerProperty(): ?CustomersInfo
    {
        return $this->customerProfile();
    }

    public function getSubmissionsProperty()
    {
        $customer = $this->customerProfile();
        return $customer
            ? CustomerPaymentSubmission::where('customer_id', $customer->id)->latest()->limit(20)->get()
            : collect();
    }
}
