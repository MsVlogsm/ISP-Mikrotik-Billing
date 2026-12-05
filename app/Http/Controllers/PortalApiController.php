<?php

namespace App\Http\Controllers;

use App\Models\CollectionSummary;
use App\Models\CustomersInfo;
use App\Models\PPPSecrets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class PortalApiController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $account = $this->requirePortalAccount($request);
        if ($account instanceof JsonResponse) {
            return $account;
        }

        if (! $account->currentAccessToken()->can('portal:account:read')) {
            return response()->json([
                'success' => false,
                'message' => 'This API token does not have permission for this operation.',
            ], 403);
        }

        $customer = CustomersInfo::query()
            ->with(['package', 'billing'])
            ->where('ppp_user_id', $account->getKey())
            ->first();

        if (! $customer) {
            return response()->json([
                'success' => false,
                'message' => 'No customer profile is linked to this portal account.',
            ], 404);
        }

        $billing = $customer->billing;
        $package = $customer->package;
        $recentPayments = CollectionSummary::query()
            ->where('customer_collection_unique_id', $customer->customer_unique_id)
            ->where('payment_status', 'paid')
            ->orderByDesc('collection_date')
            ->limit(5)
            ->get([
                'invoice_no',
                'collection_date',
                'collection_amount',
                'payment_method',
                'payment_status',
                'transaction_id',
            ])
            ->map(fn (CollectionSummary $payment): array => [
                'invoice_number' => $payment->invoice_no,
                'date' => $payment->collection_date,
                'amount' => (float) $payment->collection_amount,
                'method' => $payment->payment_method,
                'status' => $payment->payment_status,
                'transaction_id' => $payment->transaction_id,
            ])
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
                'expiry_date' => $billing->auto_disable_date,
            ] : null,
            'recent_payments' => $recentPayments,
        ]);
    }

    public function payments(Request $request): JsonResponse
    {
        $account = $this->requirePortalAccount($request);
        if ($account instanceof JsonResponse) {
            return $account;
        }

        if (! $account->currentAccessToken()->can('portal:payments:read')) {
            return response()->json([
                'success' => false,
                'message' => 'This API token does not have permission for this operation.',
            ], 403);
        }

        $customer = CustomersInfo::query()
            ->where('ppp_user_id', $account->getKey())
            ->first();

        if (! $customer) {
            return response()->json([
                'success' => false,
                'message' => 'No customer profile is linked to this portal account.',
            ], 404);
        }

        $perPage = min(50, max(1, (int) $request->query('per_page', 20)));
        $payments = CollectionSummary::query()
            ->where('customer_collection_unique_id', $customer->customer_unique_id)
            ->where('payment_status', 'paid')
            ->orderByDesc('collection_date')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $payments->getCollection()->map(fn (CollectionSummary $payment): array => [
                'invoice_number' => $payment->invoice_no,
                'date' => $payment->collection_date,
                'amount' => (float) $payment->collection_amount,
                'method' => $payment->payment_method,
                'status' => $payment->payment_status,
                'transaction_id' => $payment->transaction_id,
                'bill_month' => $payment->bill_month,
            ])->values(),
            'meta' => [
                'current_page' => $payments->currentPage(),
                'last_page' => $payments->lastPage(),
                'per_page' => $payments->perPage(),
                'total' => $payments->total(),
            ],
        ]);
    }

    private function requirePortalAccount(Request $request): PPPSecrets|JsonResponse
    {
        $account = $request->user();
        $token = $account?->currentAccessToken();

        if (! $account instanceof PPPSecrets || ! $token instanceof PersonalAccessToken) {
            return response()->json([
                'success' => false,
                'message' => 'A valid customer portal bearer token is required.',
            ], 401);
        }

        return $account;
    }
}
