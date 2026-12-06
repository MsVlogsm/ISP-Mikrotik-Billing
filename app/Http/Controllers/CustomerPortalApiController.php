<?php

namespace App\\Http\\Controllers;

use App\\Models\\CollectionSummary;
use App\\Models\\CustomersInfo;
use App\\Models\\PPPSecrets;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Carbon;
use Illuminate\\Support\\Facades\\Auth;
use Laravel\\Sanctum\\PersonalAccessToken;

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
