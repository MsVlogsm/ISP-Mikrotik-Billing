<?php

namespace App\Http\Controllers;

use App\Models\CollectionSummary;
use App\Models\CustomerPackageChangeRequest;
use App\Models\CustomerPaymentSubmission;
use App\Models\PackageList;
use App\Models\CustomersInfo;
use App\Models\PPPSecrets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;

class CustomerPortalApiController extends Controller
{
    /**
     * Authenticate a PPPoE account linked to a customer and issue a
     * customer-only token for the Android portal.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $account = PPPSecrets::query()
            ->where('username', trim($validated['username']))
            ->first();

        $provider = Auth::guard('ppp')->getProvider();

        if (
            ! $account
            || ! $provider->validateCredentials($account, ['password' => $validated['password']])
            || ! $account->customer()->exists()
        ) {
            return response()->json([
                'success' => false,
                'message' => 'The supplied credentials are invalid or customer portal access is unavailable.',
            ], 401);
        }

        $deviceName = trim((string) ($validated['device_name'] ?? 'X-Link Android'));
        $deviceName = preg_replace('/[^A-Za-z0-9 ._:-]/', '', $deviceName) ?: 'X-Link Android';
        $expiresAt = now()->addDays(30);

        $issuedToken = $account->createToken(
            'x-link-android: '.$deviceName,
            ['customer:portal'],
            $expiresAt
        );

        $customer = $account->customer()->firstOrFail();

        return response()->json([
            'success' => true,
            'token_type' => 'Bearer',
            'access_token' => $issuedToken->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => [
                'id' => $account->getKey(),
                'username' => $account->username,
                'customer_id' => $customer->customer_unique_id,
                'name' => $customer->customer_name,
            ],
        ]);
    }

    /**
     * Return only the customer linked to the authenticated PPPoE account.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $customer = $this->customerFor($request);

        if ($customer instanceof JsonResponse) {
            return $customer;
        }

        $account = $request->user();
        $customer->load(['package', 'billing']);
        $package = $customer->package;
        $billing = $customer->billing;

        $recentPayments = $customer->collectionSummary()
            ->orderByDesc('collection_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (CollectionSummary $payment): array => $this->paymentPayload($payment))
            ->values();

        return response()->json([
            'success' => true,
            'customer' => [
                'customer_id' => $customer->customer_unique_id,
                'name' => $customer->customer_name,
                'mobile' => $customer->mobile,
                'email' => $customer->email,
                'address' => $customer->address,
                'status' => $customer->status,
                'connection_date' => $customer->connection_date,
            ],
            'service' => [
                'username' => $account->username,
                'service' => $account->service,
                'profile' => $account->profile,
                'ppp_status' => $account->status,
            ],
            'package' => $package ? [
                'name' => $package->package,
                'price' => (float) $package->price,
            ] : null,
            'billing' => $billing ? [
                'type' => $billing->billing_type,
                'monthly_rent' => (float) $billing->monthly_rent,
                'additional_charge' => (float) $billing->additional_charge,
                'discount' => (float) $billing->discount,
                'advance' => (float) $billing->advance,
                'vat' => (float) $billing->vat,
                'previous_due' => (float) $billing->previous_due,
                'paid_amount' => (float) $billing->paid_amount,
                'due_amount' => (float) $billing->due_amount,
                'total_amount' => (float) $billing->total_amount,
                'expiry_date' => $billing->auto_disable_date
                    ? Carbon::parse($billing->auto_disable_date)->toDateString()
                    : null,
            ] : null,
            'recent_payments' => $recentPayments,
        ]);
    }

    /**
     * Read live traffic for the PPPoE account authenticated by this token.
     * The router and username are always resolved from the token owner; callers
     * cannot select another customer, router, or interface.
     */
    public function traffic(Request $request): JsonResponse
    {
        $account = $this->authorizedAccount($request);

        if ($account instanceof JsonResponse) {
            return $account;
        }

        $customer = $this->customerFor($request);

        if ($customer instanceof JsonResponse) {
            return $customer;
        }

        $routerName = trim((string) $account->router_name);
        $username = trim((string) $account->username);

        if ($routerName === '' || $username === '') {
            return response()->json([
                'success' => false,
                'message' => 'No MikroTik router is linked to this PPPoE account.',
            ], 422);
        }

        $traffic = app(MikrotikController::class)->getLiveCustomerTraffic($routerName, $username);

        return response()->json([
            'success' => true,
            'customer_id' => $customer->customer_unique_id,
            'online' => ! empty($traffic['interface']),
            'download_bits_per_second' => (int) ($traffic['tx-bits-per-second'] ?? 0),
            'upload_bits_per_second' => (int) ($traffic['rx-bits-per-second'] ?? 0),
            'download_bytes' => (int) ($traffic['tx-bytes'] ?? 0),
            'upload_bytes' => (int) ($traffic['rx-bytes'] ?? 0),
            'download_mb' => (float) ($traffic['tx-mb'] ?? 0),
            'upload_mb' => (float) ($traffic['rx-mb'] ?? 0),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * List this customer's collection history only.
     */
    public function payments(Request $request): JsonResponse
    {
        $customer = $this->customerFor($request);

        if ($customer instanceof JsonResponse) {
            return $customer;
        }

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $customer->collectionSummary()
            ->orderByDesc('collection_date')
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20));

        return response()->json([
            'success' => true,
            'data' => $page->getCollection()
                ->map(fn (CollectionSummary $payment): array => $this->paymentPayload($payment))
                ->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }


    /**
     * List only packages available on this customer's current MikroTik router.
     */
    public function packages(Request $request): JsonResponse
    {
        $customer = $this->customerFor($request);

        if ($customer instanceof JsonResponse) {
            return $customer;
        }

        $account = $request->user();
        $routerName = trim((string) $account->router_name);
        $query = PackageList::query()
            ->where('show_on_site', true)
            ->orderBy('sort_order')
            ->orderBy('package');

        if ($routerName === '') {
            $query->whereNull('router_name');
        } else {
            $query->where('router_name', $routerName);
        }

        return response()->json([
            'success' => true,
            'data' => $query->get([
                'id', 'package', 'price', 'description', 'speed',
                'bandwidth_type', 'features',
            ])->map(fn (PackageList $package): array => [
                'id' => $package->id,
                'name' => $package->package,
                'price' => (float) $package->price,
                'description' => $package->description,
                'speed' => $package->speed,
                'bandwidth_type' => $package->bandwidth_type,
                'features' => $package->features ?? [],
                'is_current' => (int) $customer->package_id === (int) $package->id,
            ])->values(),
        ]);
    }

    /**
     * Create a tracked package-change request without changing the live service.
     */
    public function createPackageChangeRequest(Request $request): JsonResponse
    {
        $customer = $this->customerFor($request);

        if ($customer instanceof JsonResponse) {
            return $customer;
        }

        $validated = $request->validate([
            'package_id' => ['required', 'integer', 'exists:package_lists,id'],
            'customer_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $account = $request->user();
        $routerName = trim((string) $account->router_name);
        $packageQuery = PackageList::query()
            ->whereKey($validated['package_id'])
            ->where('show_on_site', true);

        if ($routerName === '') {
            $packageQuery->whereNull('router_name');
        } else {
            $packageQuery->where('router_name', $routerName);
        }

        $package = $packageQuery->first();

        if (! $package) {
            return response()->json([
                'success' => false,
                'message' => 'The requested package is not available on your current router.',
            ], 422);
        }

        if ((int) $customer->package_id === (int) $package->id) {
            return response()->json([
                'success' => false,
                'message' => 'This package is already assigned to your account.',
            ], 422);
        }

        $existing = CustomerPackageChangeRequest::query()
            ->where('customer_id', $customer->id)
            ->whereIn('status', ['pending', 'reviewing'])
            ->latest('id')
            ->first();

        if ($existing) {
            return response()->json([
                'success' => false,
                'status' => 'request_already_pending',
                'message' => 'You already have a package-change request awaiting review.',
                'request_id' => $existing->id,
            ], 409);
        }

        $changeRequest = DB::transaction(function () use ($customer, $package, $validated): CustomerPackageChangeRequest {
            $lockedCustomer = CustomersInfo::query()->lockForUpdate()->findOrFail($customer->id);
            $pending = CustomerPackageChangeRequest::query()
                ->where('customer_id', $lockedCustomer->id)
                ->whereIn('status', ['pending', 'reviewing'])
                ->exists();

            if ($pending) {
                abort(409, 'You already have a package-change request awaiting review.');
            }

            return CustomerPackageChangeRequest::create([
                'customer_id' => $lockedCustomer->id,
                'current_package_id' => $lockedCustomer->package_id,
                'requested_package_id' => $package->id,
                'current_package_name' => $lockedCustomer->package?->package,
                'requested_package_name' => $package->package,
                'requested_monthly_price' => $package->price,
                'status' => 'pending',
                'customer_note' => $validated['customer_note'] ?? null,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Package-change request submitted. Your current package has not been changed.',
            'data' => [
                'id' => $changeRequest->id,
                'current_package' => $changeRequest->current_package_name,
                'requested_package' => $changeRequest->requested_package_name,
                'monthly_price' => (float) $changeRequest->requested_monthly_price,
                'status' => $changeRequest->status,
                'created_at' => $changeRequest->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * List package-change requests belonging to the authenticated customer only.
     */
    public function packageChangeRequests(Request $request): JsonResponse
    {
        $customer = $this->customerFor($request);

        if ($customer instanceof JsonResponse) {
            return $customer;
        }

        $rows = CustomerPackageChangeRequest::query()
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->limit(20)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $rows->map(fn (CustomerPackageChangeRequest $row): array => [
                'id' => $row->id,
                'current_package' => $row->current_package_name,
                'requested_package' => $row->requested_package_name,
                'monthly_price' => (float) $row->requested_monthly_price,
                'status' => $row->status,
                'customer_note' => $row->customer_note,
                'review_note' => $row->review_note,
                'created_at' => $row->created_at?->toIso8601String(),
                'reviewed_at' => $row->reviewed_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    /**
     * Submit a payment reference or receipt for staff verification.
     * This does not mark the bill as paid or update the accounting ledger.
     */
    public function submitPayment(Request $request): JsonResponse
    {
        $customer = $this->customerFor($request);

        if ($customer instanceof JsonResponse) {
            return $customer;
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'payment_method' => ['required', 'in:cash,bank,bkash,nagad,rocket,other'],
            'transaction_reference' => ['nullable', 'string', 'max:120'],
            'paid_at' => ['required', 'date', 'before_or_equal:now'],
            'customer_note' => ['nullable', 'string', 'max:1000'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $reference = trim((string) ($validated['transaction_reference'] ?? ''));
        $proof = $request->file('proof');

        if ($reference === '' && ! $proof) {
            return response()->json([
                'success' => false,
                'message' => 'Enter a transaction reference or attach a receipt.',
            ], 422);
        }

        $referenceHash = $reference !== ''
            ? CustomerPaymentSubmission::referenceHash($validated['payment_method'], $reference)
            : null;

        if ($reference !== '' && (
            CollectionSummary::query()->where('transaction_id', $reference)->exists()
            || CustomerPaymentSubmission::query()->where('reference_hash', $referenceHash)->exists()
        )) {
            return response()->json([
                'success' => false,
                'message' => 'This transaction reference has already been submitted or recorded.',
            ], 409);
        }

        $proofPath = $proof?->store('payment-submissions', 'local');

        try {
            $submission = DB::transaction(fn (): CustomerPaymentSubmission => CustomerPaymentSubmission::create([
                'customer_id' => $customer->id,
                'payment_method' => $validated['payment_method'],
                'amount' => round((float) $validated['amount'], 2),
                'transaction_reference' => $reference !== '' ? $reference : null,
                'reference_hash' => $referenceHash,
                'paid_at' => $validated['paid_at'],
                'proof_path' => $proofPath,
                'customer_note' => $validated['customer_note'] ?? null,
                'status' => 'pending',
            ]));
        } catch (QueryException $exception) {
            if ($proofPath) {
                Storage::disk('local')->delete($proofPath);
            }

            if ($referenceHash && CustomerPaymentSubmission::query()->where('reference_hash', $referenceHash)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'This transaction reference has already been submitted.',
                ], 409);
            }

            throw $exception;
        }

        return response()->json([
            'success' => true,
            'status' => 'pending',
            'message' => 'Payment submitted for staff verification. It has not been added to the paid ledger yet.',
            'data' => [
                'id' => $submission->id,
                'amount' => (float) $submission->amount,
                'payment_method' => $submission->payment_method,
                'transaction_reference' => $submission->transaction_reference,
                'paid_at' => $submission->paid_at?->toIso8601String(),
                'status' => $submission->status,
                'created_at' => $submission->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * List only payment submissions made by the authenticated customer.
     */
    public function paymentSubmissions(Request $request): JsonResponse
    {
        $customer = $this->customerFor($request);

        if ($customer instanceof JsonResponse) {
            return $customer;
        }

        $rows = CustomerPaymentSubmission::query()
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->limit(20)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $rows->map(fn (CustomerPaymentSubmission $row): array => [
                'id' => $row->id,
                'amount' => (float) $row->amount,
                'payment_method' => $row->payment_method,
                'transaction_reference' => $row->transaction_reference,
                'paid_at' => $row->paid_at?->toIso8601String(),
                'status' => $row->status,
                'review_note' => $row->review_note,
                'created_at' => $row->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    /**
     * Revoke only the bearer token used by this request.
     */
    public function logout(Request $request): JsonResponse
    {
        $account = $this->authorizedAccount($request);

        if ($account instanceof JsonResponse) {
            return $account;
        }

        $account->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Customer portal token revoked.',
        ]);
    }

    private function customerFor(Request $request): CustomersInfo|JsonResponse
    {
        $account = $this->authorizedAccount($request);

        if ($account instanceof JsonResponse) {
            return $account;
        }

        $customer = $account->customer()->first();

        if (! $customer) {
            $account->currentAccessToken()?->delete();

            return response()->json([
                'success' => false,
                'message' => 'Customer portal access is no longer available.',
            ], 403);
        }

        return $customer;
    }

    private function authorizedAccount(Request $request): PPPSecrets|JsonResponse
    {
        $account = $request->user();

        if (! ($account instanceof PPPSecrets)) {
            return response()->json([
                'success' => false,
                'message' => 'A customer portal account is required.',
            ], 403);
        }

        $token = $account->currentAccessToken();

        if (! ($token instanceof PersonalAccessToken) || ! $token->can('customer:portal')) {
            return response()->json([
                'success' => false,
                'message' => 'This token is not permitted to access the customer portal.',
            ], 403);
        }

        return $account;
    }

    private function paymentPayload(CollectionSummary $payment): array
    {
        return [
            'invoice_number' => $payment->invoice_no,
            'date' => $payment->collection_date,
            'amount' => (float) $payment->collection_amount,
            'method' => $payment->payment_method ?: $payment->payment_type,
            'status' => $payment->payment_status ?: 'unknown',
            'transaction_id' => $payment->transaction_id,
            'bill_month' => $payment->bill_month,
        ];
    }
}