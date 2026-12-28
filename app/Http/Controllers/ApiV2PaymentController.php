<?php

namespace App\Http\Controllers;

use App\Models\CustomersInfo;
use App\Services\ApiScopeAuthorizer;
use App\Services\ManualPaymentCollectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ApiV2PaymentController extends Controller
{
    private function authorized(Request $request, string $scope): ?JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return response()->json([
                'success' => false,
                'message' => 'A valid bearer token is required.',
            ], 401);
        }

        if (! $token->can($scope) && ! $token->can('*')) {
            return response()->json([
                'success' => false,
                'message' => 'This token does not have the required scope: '.$scope,
            ], 403);
        }

        if (! ApiScopeAuthorizer::ownerCanUse($request->user(), $token->abilities ?? [])) {
            return response()->json([
                'success' => false,
                'message' => 'The API client owner no longer has permission for this token scope.',
            ], 403);
        }

        return null;
    }

    /**
     * Return the amount currently payable for one customer reference.
     * GET /api/v2/payment/customers/{customerId}/quote
     */
    public function quote(
        Request $request,
        string $customerId,
        ManualPaymentCollectionService $collectionService
    ): JsonResponse {
        if ($denied = $this->authorized($request, 'payments:quote')) {
            return $denied;
        }

        $customer = CustomersInfo::query()
            ->with('billing')
            ->where('customer_unique_id', trim($customerId))
            ->first();

        if (! $customer) {
            return response()->json([
                'success' => false,
                'status' => 'customer_not_found',
                'message' => 'Customer reference was not found.',
            ], 404);
        }

        $customerStatus = strtolower(trim((string) $customer->status));
        if (! in_array($customerStatus, ['active', 'disable', 'pending'], true)) {
            return response()->json([
                'success' => false,
                'status' => 'customer_not_payable',
                'message' => 'This customer account is not eligible for online payment.',
            ], 409);
        }

        $billing = $customer->billing;
        if (! $billing) {
            return response()->json([
                'success' => false,
                'status' => 'billing_not_configured',
                'message' => 'Billing information is not configured for this customer.',
            ], 409);
        }

        $payableAmount = $collectionService->requiredPaymentAmount($billing);
        if ($payableAmount <= 0.009) {
            return response()->json([
                'success' => false,
                'status' => 'no_amount_due',
                'message' => 'There is no payable amount for this customer at the moment.',
            ], 409);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'customer_id' => $customer->customer_unique_id,
                'customer_status' => $customerStatus,
                'billing' => [
                    'billing_type' => $billing->billing_type,
                    'due_amount' => max(0, round((float) $billing->due_amount, 2)),
                    'monthly_rent' => round((float) $billing->monthly_rent, 2),
                    'payable_amount' => round($payableAmount, 2),
                    'expiry_date' => $billing->auto_disable_date,
                ],
                'quoted_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * Post a provider-verified payment through the existing Billing collection
     * service. X-Link Pay must call this only after server-side verification.
     * POST /api/v2/payments/collections
     */
    public function store(
        Request $request,
        ManualPaymentCollectionService $collectionService
    ): JsonResponse {
        if ($denied = $this->authorized($request, 'payments:collect')) {
            return $denied;
        }

        $validated = $request->validate([
            'customer_id' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'payment_method' => ['required', 'string', 'in:bkash,nagad,rocket,bank'],
            'transaction_id' => ['required', 'string', 'max:120'],
            'payment_attempt_key' => ['required', 'uuid'],
            'notes' => ['nullable', 'string', 'max:1800'],
            'send_sms' => ['sometimes', 'boolean'],
        ]);

        $notes = 'X-Link Pay provider-verified payment.';
        if (filled($validated['notes'] ?? null)) {
            $notes .= ' '.trim((string) $validated['notes']);
        }

        try {
            $result = $collectionService->collect($request->user(), [
                'customer_id' => trim($validated['customer_id']),
                'amount' => $validated['amount'],
                'payment_method' => $validated['payment_method'],
                'transaction_id' => trim($validated['transaction_id']),
                'payment_attempt_key' => $validated['payment_attempt_key'],
                'collection_date' => now(),
                'notes' => $notes,
                'send_sms' => $validated['send_sms'] ?? true,
                'enforce_exact_amount' => true,
            ]);
        } catch (ConflictHttpException $exception) {
            return response()->json([
                'success' => false,
                'status' => 'idempotency_conflict',
                'message' => $exception->getMessage(),
            ], 409);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::error('X-Link Pay verified collection could not be posted to Billing.', [
                'customer_id' => $validated['customer_id'],
                'payment_attempt_key' => $validated['payment_attempt_key'],
                'exception' => get_class($exception),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'The verified payment could not be posted. Check Billing Collection History before retrying.',
            ], 500);
        }

        if ($result['duplicate']) {
            return response()->json([
                'success' => true,
                'status' => 'duplicate',
                'message' => 'This payment attempt was already recorded.',
                'collection' => [
                    'id' => $result['collection']->id,
                    'transaction_id' => $result['collection']->transaction_id,
                    'amount' => (float) $result['collection']->collection_amount,
                ],
            ]);
        }

        return response()->json([
            'success' => true,
            'status' => 'success',
            'message' => 'Verified payment was recorded through the Billing collection workflow.',
            'collection' => [
                'id' => $result['collection']->id,
                'transaction_id' => $result['collection']->transaction_id,
                'amount' => (float) $result['collection']->collection_amount,
                'payment_method' => $result['collection']->payment_method,
                'payment_status' => $result['collection']->payment_status,
            ],
            'billing' => $result['billing'],
            'warnings' => $result['warnings'],
            'sms_sent' => $result['sms_sent'],
        ], 201);
    }
}
