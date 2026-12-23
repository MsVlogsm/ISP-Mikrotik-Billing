<?php

namespace App\Http\Controllers;

use App\Models\BillingInfo;
use App\Models\CollectionSummary;
use App\Models\CustomerPaymentSubmission;
use App\Models\CustomersInfo;
use App\Services\CustomerAdvanceLedgerService;
use App\Services\PrepaidBillingCycle;
use App\Services\PrepaidExpiryGuard;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerPaymentSubmissionController extends Controller
{
    private function authorizeSubmissions(): void
    {
        abort_unless(hasAccess(['Super Admin'], ['payment-submissions']), 403, 'Unauthorized action.');
    }

    public function index(Request $request)
    {
        $this->authorizeSubmissions();
        $query = CustomerPaymentSubmission::with(['customer', 'reviewer', 'collectionSummary'])->latest();

        if ($request->filled('status') && in_array($request->input('status'), ['pending', 'approved', 'rejected'], true)) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('q')) {
            $term = trim((string) $request->input('q'));
            $query->whereHas('customer', fn ($customer) => $customer
                ->where('customer_unique_id', 'like', "%{$term}%")
                ->orWhere('customer_name', 'like', "%{$term}%")
                ->orWhere('mobile', 'like', "%{$term}%"));
        }

        return view('billing.payment-submissions', [
            'submissions' => $query->paginate(25)->withQueryString(),
            'stats' => [
                'pending' => CustomerPaymentSubmission::pending()->count(),
                'approved' => CustomerPaymentSubmission::where('status', 'approved')->count(),
                'rejected' => CustomerPaymentSubmission::where('status', 'rejected')->count(),
                'total' => CustomerPaymentSubmission::count(),
            ],
        ]);
    }

    public function approve(Request $request, CustomerPaymentSubmission $submission)
    {
        $this->authorizeSubmissions();
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:2000']]);

        try {
            $approved = DB::transaction(function () use ($submission, $data): CustomerPaymentSubmission {
                $locked = CustomerPaymentSubmission::query()->lockForUpdate()->findOrFail($submission->id);
                abort_unless($locked->status === 'pending', 409, 'This submission has already been reviewed.');

                $customer = CustomersInfo::query()->lockForUpdate()->findOrFail($locked->customer_id);
                $billing = BillingInfo::query()->where('customer_bill_unique_id', $customer->customer_unique_id)
                    ->lockForUpdate()->firstOrFail();
                $reference = trim((string) $locked->transaction_reference);

                if ($reference !== '' && CollectionSummary::where('transaction_id', $reference)->exists()) {
                    throw ValidationException::withMessages(['submission' => 'This transaction reference is already present in the paid collection ledger.']);
                }

                $amount = round((float) $locked->amount, 2);
                $collectionDate = Carbon::parse($locked->paid_at);
                $currentDue = (float) $billing->due_amount;
                $newDue = max(0, round($currentDue - $amount, 2));
                $details = 'Customer-submitted payment approved (#'.$locked->id.').';
                if (filled($locked->customer_note)) $details .= ' Customer note: '.trim($locked->customer_note);
                if (filled($data['review_note'] ?? null)) $details .= ' Review note: '.trim($data['review_note']);

                $collection = CollectionSummary::create([
                    'customer_collection_unique_id' => $customer->customer_unique_id,
                    'collection_date' => $collectionDate,
                    'collection_amount' => $amount,
                    'collected_by' => auth()->user()->email,
                    'payment_type' => $locked->payment_method === 'cash' ? 'cash' : 'online',
                    'payment_method' => $locked->payment_method,
                    'transaction_id' => $reference !== '' ? $reference : null,
                    'payment_attempt_key' => (string) Str::uuid(),
                    'details' => $details,
                    'payment_status' => 'paid',
                    'invoice_no' => CollectionSummary::nextInvoiceNumber(),
                ]);

                app(CustomerAdvanceLedgerService::class)->recordCollectionOverpayment($collection, $billing, $currentDue, $amount, $details);
                $billing->paid_amount = round((float) $billing->paid_amount + $amount, 2);
                $billing->paid_date = $collectionDate;
                $billing->due_amount = $newDue;

                if ($billing->billing_type === 'prepaid') {
                    $connectionDate = $customer->connection_date ?: $collectionDate;
                    $currentExpiry = $billing->auto_disable_date;
                    $futureExpiry = $currentExpiry && Carbon::parse($currentExpiry)->startOfDay()->gt($collectionDate->copy()->startOfDay());
                    if ($futureExpiry) {
                        $advance = max(0, round($amount - max(0, $currentDue), 2));
                        $newExpiry = $advance <= 0.009
                            ? PrepaidBillingCycle::alignToConnectionDay($connectionDate, $currentExpiry)
                            : PrepaidBillingCycle::expiryAfterPayment($connectionDate, $currentExpiry, 0, $advance, (float) $billing->monthly_rent, $collectionDate);
                    } else {
                        $newExpiry = PrepaidBillingCycle::expiryAfterPayment($connectionDate, null, $currentDue, $amount, (float) $billing->monthly_rent, $collectionDate);
                    }
                    if ($newExpiry) $billing->auto_disable_date = $newExpiry->toDateString();
                    app(PrepaidExpiryGuard::class)->saveAfterPaidCollection($billing);
                } else {
                    $rent = max(1, (int) $billing->monthly_rent);
                    $advance = max(0, round($amount - max(0, $currentDue), 2));
                    if ($newDue > 0) {
                        $extraMonth = (int) floor($newDue / $rent);
                        $billing->auto_disable_date = ($extraMonth < (int) $billing->auto_disable_month
                            ? $collectionDate->copy()->subMonths($extraMonth)
                            : $collectionDate->copy()->subMonths((int) $billing->auto_disable_month)->addMonth())->toDateString();
                    } elseif ($advance > 0) {
                        $billing->auto_disable_date = $collectionDate->copy()->addMonthsNoOverflow(1 + (int) floor($advance / $rent))->toDateString();
                    } else {
                        $billing->auto_disable_date = $collectionDate->copy()->addMonthNoOverflow()->toDateString();
                    }
                    $billing->save();
                }

                $locked->update([
                    'status' => 'approved',
                    'reviewed_by' => auth()->id(),
                    'reviewed_at' => now(),
                    'review_note' => $data['review_note'] ?? null,
                    'collection_summary_id' => $collection->id,
                ]);

                return $locked->fresh(['customer', 'collectionSummary']);
            });
        } catch (QueryException $exception) {
            report($exception);
            return back()->withErrors(['submission' => 'The payment could not be approved because its reference may already exist. Check the paid collection ledger.']);
        }

        $customer = CustomersInfo::with('billing', 'pppUser')->find($approved->customer_id);
        if ($customer && in_array($customer->status, ['pending', 'disable'], true)) {
            $canEnable = $customer->billing?->billing_type !== 'prepaid'
                || ((float) $customer->billing?->due_amount <= 0.009
                    && $customer->billing?->auto_disable_date
                    && Carbon::parse($customer->billing->auto_disable_date)->startOfDay()->gt(today()));
            if ($canEnable) {
                try {
                    $response = (new CustomersController)->customerEnable(encrypt($customer->customer_unique_id));
                    $result = $response instanceof \Illuminate\Http\JsonResponse ? $response->getData(true) : [];
                    if (($result['success'] ?? true) === false || ! empty($result['router_sync_pending'])) {
                        return back()->with('payment_submission_message', 'Payment approved and recorded. Activation did not fully complete; use Retry Enable without collecting again.');
                    }
                } catch (\Throwable $error) {
                    report($error);
                    return back()->with('payment_submission_message', 'Payment approved and recorded. Activation could not be confirmed; use Retry Enable without collecting again.');
                }
            }
        }

        return back()->with('payment_submission_message', 'Payment submission approved and posted to the paid collection ledger.');
    }

    public function reject(Request $request, CustomerPaymentSubmission $submission)
    {
        $this->authorizeSubmissions();
        $data = $request->validate(['review_note' => ['required', 'string', 'max:2000']]);

        DB::transaction(function () use ($submission, $data): void {
            $locked = CustomerPaymentSubmission::query()->lockForUpdate()->findOrFail($submission->id);
            abort_unless($locked->status === 'pending', 409, 'This submission has already been reviewed.');
            $locked->update([
                'status' => 'rejected',
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
                'review_note' => $data['review_note'],
            ]);
        });

        return back()->with('payment_submission_message', 'Payment submission rejected. No accounting collection was created.');
    }

    public function proof(CustomerPaymentSubmission $submission)
    {
        $this->authorizeSubmissions();
        abort_unless($submission->proof_path && Storage::disk('local')->exists($submission->proof_path), 404);
        return Storage::disk('local')->download($submission->proof_path);
    }
}
