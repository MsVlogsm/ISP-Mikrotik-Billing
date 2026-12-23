<?php

namespace App\Http\Controllers;

use App\Models\CollectionSummary;
use App\Models\CustomerPackageChangeRequest;
use App\Models\CustomersInfo;
use App\Models\NetworkInventoryDevice;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\NetworkInventoryHealthProbe;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class ApiV1Controller extends Controller
{
    /**
     * List customers for trusted X-Link Android/backend integrations.
     * GET /api/v1/customers?status=active
     */
    public function customers(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeTokenAbility($request, 'api:customers:read')) {
            return $denied;
        }

        $status = strtolower((string) $request->query('status', 'active'));
        $allowedStatuses = ['active', 'inactive', 'pending', 'deleted', 'disable', 'free', 'all'];

        if (! in_array($status, $allowedStatuses, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid status filter.',
                'allowed_statuses' => $allowedStatuses,
            ], 422);
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 50)));

        $query = CustomersInfo::query()
            ->with(['pppUser', 'package', 'billing'])
            ->orderBy('customer_unique_id');

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $page = $query->paginate($perPage)->withQueryString();

        $data = $page->getCollection()->map(function (CustomersInfo $customer): array {
            $ppp = $customer->pppUser;
            $billing = $customer->billing;
            $package = $customer->package;

            return [
                'customerId' => $customer->customer_unique_id,
                'name' => $customer->customer_name,
                'mobile' => $customer->mobile,
                'email' => $customer->email,
                'address' => $customer->address,
                'status' => $customer->status,
                'connectionDate' => $customer->connection_date,
                'pppoe' => $ppp ? [
                    'username' => $ppp->username,
                    'routerName' => $ppp->router_name,
                    'service' => $ppp->service,
                    'profile' => $ppp->profile,
                    'status' => $ppp->status,
                    'remoteIp' => $ppp->ppp_remote_ip,
                ] : null,
                'package' => $package ? [
                    'id' => $package->id,
                    'name' => $package->package,
                    'price' => $package->price,
                ] : null,
                'billing' => $billing ? [
                    'monthlyRent' => (float) $billing->monthly_rent,
                    'dueAmount' => (float) $billing->due_amount,
                    'expiryDate' => $billing->auto_disable_date,
                ] : null,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * Return one customer record for staff mobile workflows.
     * GET /api/v1/customers/{customerId}
     */
    public function customerDetail(Request $request, string $customerId): JsonResponse
    {
        if ($denied = $this->authorizeTokenAbility($request, 'api:customers:read')) {
            return $denied;
        }

        $customer = CustomersInfo::query()
            ->with(['pppUser', 'package', 'billing'])
            ->where('customer_unique_id', $customerId)
            ->first();

        if (! $customer) {
            return response()->json([
                'success' => false,
                'message' => 'Customer not found.',
            ], 404);
        }

        $ppp = $customer->pppUser;
        $billing = $customer->billing;
        $package = $customer->package;

        return response()->json([
            'success' => true,
            'data' => [
                'customerId' => $customer->customer_unique_id,
                'name' => $customer->customer_name,
                'mobile' => $customer->mobile,
                'email' => $customer->email,
                'address' => $customer->address,
                'status' => $customer->status,
                'connectionDate' => $customer->connection_date,
                'pppoe' => $ppp ? [
                    'username' => $ppp->username,
                    'routerName' => $ppp->router_name,
                    'service' => $ppp->service,
                    'profile' => $ppp->profile,
                    'status' => $ppp->status,
                    'remoteIp' => $ppp->ppp_remote_ip,
                ] : null,
                'package' => $package ? [
                    'id' => $package->id,
                    'name' => $package->package,
                    'price' => $package->price,
                ] : null,
                'billing' => $billing ? [
                    'billingType' => $billing->billing_type,
                    'monthlyRent' => (float) $billing->monthly_rent,
                    'paidAmount' => (float) $billing->paid_amount,
                    'dueAmount' => (float) $billing->due_amount,
                    'expiryDate' => $billing->auto_disable_date,
                ] : null,
            ],
        ]);
    }

    /**
     * List posted manual collections for a customer.
     * GET /api/v1/collections?customer_id=...
     */
    public function collections(Request $request): JsonResponse
    {
        if ($denied = $this->authorizePaymentCollectionRead($request)) {
            return $denied;
        }

        $validated = $request->validate([
            'customer_id' => ['required', 'string', 'max:100', 'exists:customers_infos,customer_unique_id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = CollectionSummary::query()
            ->where('customer_collection_unique_id', $validated['customer_id'])
            ->latest('collection_date')
            ->latest('id')
            ->paginate((int) ($validated['per_page'] ?? 50))
            ->withQueryString();

        return response()->json([
            'success' => true,
            'data' => $page->getCollection()->map(fn (CollectionSummary $collection): array => [
                'id' => $collection->id,
                'invoice_number' => (int) $collection->invoice_no,
                'date' => $collection->collection_date
                    ? Carbon::parse($collection->collection_date)->toIso8601String()
                    : null,
                'amount' => (float) $collection->collection_amount,
                'payment_method' => $collection->payment_method,
                'payment_status' => $collection->payment_status,
                'transaction_id' => $collection->transaction_id,
                'collected_by' => $collection->collected_by,
                'details' => $collection->details,
            ])->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * Record a staff-confirmed cash, bank or MFS collection through the same
     * billing workflow used by the Payment Collection Livewire screen.
     */
    public function createCollection(Request $request, \App\Services\ManualPaymentCollectionService $collectionService): JsonResponse
    {
        if ($denied = $this->authorizePaymentCollection($request)) {
            return $denied;
        }

        try {
            $result = $collectionService->collect($request->user(), $request->all());
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::error('X-Link Android manual collection failed.', [
                'customer_id' => $request->input('customer_id'),
                'payment_attempt_key' => $request->input('payment_attempt_key'),
                'exception' => get_class($exception),
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Payment could not be confirmed. Check Collection History before retrying.',
            ], 500);
        }

        if ($result['duplicate']) {
            return response()->json([
                'success' => true,
                'status' => 'duplicate',
                'message' => 'This payment request was already recorded. Do not submit it again.',
                'payment_attempt_key' => $result['collection']->payment_attempt_key,
            ]);
        }

        return response()->json([
            'success' => true,
            'status' => 'success',
            'message' => 'Payment recorded successfully.',
            'collection' => [
                'id' => $result['collection']->id,
                'invoice_number' => (int) $result['collection']->invoice_no,
                'amount' => (float) $result['collection']->collection_amount,
                'payment_method' => $result['collection']->payment_method,
                'payment_status' => $result['collection']->payment_status,
                'transaction_id' => $result['collection']->transaction_id,
            ],
            'billing' => $result['billing'],
            'warnings' => $result['warnings'],
            'sms_message' => $result['sms_message'],
            'sms_sent' => $result['sms_sent'],
        ], 201);
    }

    /**
     * List network routers visible to an authenticated staff token with network access.
     */
    public function routers(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeNetworkRead($request)) {
            return $denied;
        }

        return response()->json([
            'success' => true,
            'data' => \App\Models\RouterList::query()->orderBy('router_name')->get([
                'id', 'router_name', 'action', 'latitude', 'longitude',
                'location', 'last_latency_ms', 'last_checked_at',
            ]),
        ]);
    }

    /**
     * List OLT inventory without returning SNMP, SSH, Telnet, API or login credentials.
     */
    public function olts(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeNetworkRead($request)) {
            return $denied;
        }

        return response()->json([
            'success' => true,
            'data' => \App\Models\NetworkInventoryDevice::query()
                ->where('type', 'olt')->orderBy('name')
                ->get([
                    'id', 'name', 'ip_address', 'vendor', 'model', 'firmware', 'serial_no',
                    'status', 'health_status', 'onu_total', 'onu_online', 'pon_ports', 'last_checked_at',
                ]),
        ]);
    }

    /**
     * List ONU/PON mappings and explicitly mark the age of optical power readings.
     */
    public function onus(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeNetworkRead($request)) {
            return $denied;
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 50)));
        $rows = \App\Models\OltOnuCustomerMapping::query()
            ->with(['olt:id,name', 'customer:id,customer_unique_id,customer_name'])
            ->latest('id')
            ->paginate($perPage);
        $freshCutoff = now()->subMinutes(max(1, (int) config('olt_dashboard.opm_fresh_minutes', 30)));

        return response()->json([
            'success' => true,
            'data' => $rows->getCollection()->map(fn ($mapping) => [
                'olt' => $mapping->olt?->name,
                'pon_port' => $mapping->pon_port,
                'onu_id' => $mapping->onu_id,
                'serial' => $mapping->onu_serial,
                'mac' => $mapping->onu_mac,
                'status' => $mapping->status,
                'rx_power_dbm' => $mapping->opm_last_seen_at && $mapping->opm_last_seen_at->greaterThanOrEqualTo($freshCutoff)
                    ? $mapping->rx_power : null,
                'tx_power_dbm' => $mapping->opm_last_seen_at && $mapping->opm_last_seen_at->greaterThanOrEqualTo($freshCutoff)
                    ? $mapping->tx_power : null,
                'opm_last_seen_at' => $mapping->opm_last_seen_at?->toIso8601String(),
                'opm_fresh' => (bool) ($mapping->opm_last_seen_at && $mapping->opm_last_seen_at->greaterThanOrEqualTo($freshCutoff)),
                'customer_id' => $mapping->customer?->customer_unique_id,
                'customer_name' => $mapping->customer?->customer_name,
            ])->values(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }


    /**
     * Read global PPP session counts or a single customer's live traffic.
     * Customer identity is resolved from the customer directory, never from a
     * client-supplied router or PPPoE username.
     */
    public function networkTraffic(Request $request, MikrotikController $mikrotik): JsonResponse
    {
        if ($denied = $this->authorizeNetworkRead($request)) {
            return $denied;
        }

        $customerId = trim((string) $request->query('customer_id', ''));

        if ($customerId !== '') {
            $customer = CustomersInfo::query()
                ->with('pppUser')
                ->where('customer_unique_id', $customerId)
                ->first();

            if (! $customer || ! $customer->pppUser) {
                return response()->json([
                    'success' => false,
                    'message' => 'Customer or linked PPPoE account not found.',
                ], 404);
            }

            $account = $customer->pppUser;
            $routerName = trim((string) $account->router_name);
            $username = trim((string) $account->username);

            if ($routerName === '' || $username === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'No MikroTik router is linked to this PPPoE account.',
                ], 422);
            }

            $traffic = $mikrotik->getLiveCustomerTraffic($routerName, $username);

            return response()->json([
                'success' => true,
                'scope' => 'customer',
                'customer' => [
                    'customer_id' => $customer->customer_unique_id,
                    'name' => $customer->customer_name,
                    'pppoe_username' => $username,
                    'router_name' => $routerName,
                ],
                'online' => ! empty($traffic['interface']),
                'download_bits_per_second' => (int) ($traffic['tx-bits-per-second'] ?? 0),
                'upload_bits_per_second' => (int) ($traffic['rx-bits-per-second'] ?? 0),
                'download_bytes' => (int) ($traffic['tx-bytes'] ?? 0),
                'upload_bytes' => (int) ($traffic['rx-bytes'] ?? 0),
                'timestamp' => now()->toIso8601String(),
            ]);
        }

        $telemetry = $mikrotik->getLivePppTelemetry();
        $routers = collect($telemetry['routers'] ?? [])
            ->map(fn (array $router, string $name): array => [
                'router_name' => $name,
                'status' => $router['status'] ?? 'unavailable',
                'active_sessions' => isset($router['count']) ? (int) $router['count'] : null,
                'synced_at' => $router['synced_at'] ?? null,
            ])->values();

        return response()->json([
            'success' => true,
            'scope' => 'network',
            'status' => $telemetry['status'] ?? 'unavailable',
            'active_sessions' => isset($telemetry['total']) ? (int) $telemetry['total'] : null,
            'successful_routers' => (int) ($telemetry['successful_routers'] ?? 0),
            'router_count' => (int) ($telemetry['router_count'] ?? 0),
            'routers' => $routers,
            'checked_at' => $telemetry['checked_at'] ?? now()->toIso8601String(),
        ]);
    }

    /**
     * Run an explicit read-only SNMP reachability check for one OLT.
     */
    public function diagnoseOlt(
        Request $request,
        NetworkInventoryDevice $device,
        NetworkInventoryHealthProbe $probe
    ): JsonResponse {
        if ($denied = $this->authorizeNetworkRead($request)) {
            return $denied;
        }

        abort_unless($device->type === 'olt', 404);

        $result = $probe->check($device);

        return response()->json([
            'success' => true,
            'device' => [
                'id' => $device->id,
                'name' => $device->name,
                'vendor' => $device->vendor,
                'model' => $device->model,
            ],
            'diagnostic' => [
                'ok' => (bool) ($result['ok'] ?? false),
                'status' => $result['status'] ?? 'unknown',
                'message' => $result['message'] ?? 'No diagnostic result was returned.',
                'latency_ms' => (int) ($result['latency_ms'] ?? 0),
                'protocol' => $result['protocol'] ?? 'snmp',
                'port' => (int) ($result['port'] ?? 161),
                'checked_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * List package-change requests for staff who have the dedicated permission.
     */
    public function packageChangeRequests(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeRequestRead($request)) {
            return $denied;
        }

        $status = trim((string) $request->query('status', ''));
        if ($status !== '' && ! in_array($status, ['pending', 'reviewing', 'rejected', 'completed'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid package-change request status.',
            ], 422);
        }

        $rows = CustomerPackageChangeRequest::query()
            ->with(['customer:id,customer_unique_id,customer_name', 'reviewer:id,name'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(min(100, max(1, (int) $request->query('per_page', 30))));

        return response()->json([
            'success' => true,
            'data' => $rows->getCollection()->map(fn (CustomerPackageChangeRequest $row): array => [
                'id' => $row->id,
                'customer_id' => $row->customer?->customer_unique_id,
                'customer_name' => $row->customer?->customer_name,
                'current_package' => $row->current_package_name,
                'requested_package' => $row->requested_package_name,
                'monthly_price' => (float) $row->requested_monthly_price,
                'status' => $row->status,
                'customer_note' => $row->customer_note,
                'review_note' => $row->review_note,
                'reviewer' => $row->reviewer?->name,
                'created_at' => $row->created_at?->toIso8601String(),
                'reviewed_at' => $row->reviewed_at?->toIso8601String(),
            ])->values(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    /**
     * Update request workflow state only. Completing a request is allowed only
     * after the customer's assigned package matches the requested package.
     */
    public function updatePackageChangeRequest(Request $request, CustomerPackageChangeRequest $changeRequest): JsonResponse
    {
        if ($denied = $this->authorizeRequestManagement($request)) {
            return $denied;
        }

        $validated = $request->validate([
            'status' => ['required', 'in:reviewing,rejected,completed'],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $changeRequest->loadMissing('customer');
        if (
            $validated['status'] === 'completed'
            && (int) $changeRequest->customer?->package_id !== (int) $changeRequest->requested_package_id
        ) {
            return response()->json([
                'success' => false,
                'message' => 'The customer package must be changed through the verified billing workflow before this request can be marked completed.',
            ], 409);
        }

        $changeRequest->forceFill([
            'status' => $validated['status'],
            'review_note' => $validated['review_note'] ?? null,
            'reviewed_by' => $request->user()->getKey(),
            'reviewed_at' => $validated['status'] === 'reviewing' ? null : now(),
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'Package-change request status updated. No customer service configuration was changed by this endpoint.',
            'data' => [
                'id' => $changeRequest->id,
                'status' => $changeRequest->status,
                'review_note' => $changeRequest->review_note,
                'reviewed_at' => $changeRequest->reviewed_at?->toIso8601String(),
            ],
        ]);
    }

    private function authorizePaymentCollectionRead(Request $request): ?JsonResponse
    {
        if ($denied = $this->authorizeTokenAbility($request, 'payments:read')) {
            if ($this->authorizeTokenAbility($request, 'payments:collect')) {
                return $denied;
            }
        }

        $user = $request->user();
        if (! $user->hasRole('Super Admin') && ! $user->hasAnyPermission(['view-payment-collections', 'payment-collection'])) {
            return response()->json([
                'success' => false,
                'message' => 'This staff account no longer has payment collection history access.',
            ], 403);
        }

        return null;
    }

    private function authorizePaymentCollection(Request $request): ?JsonResponse
    {
        if ($denied = $this->authorizeTokenAbility($request, 'payments:collect')) {
            return $denied;
        }

        $user = $request->user();
        if (! $user->hasRole('Super Admin') && ! $user->hasAnyPermission(['payment-collection'])) {
            return response()->json([
                'success' => false,
                'message' => 'This staff account no longer has payment collection access.',
            ], 403);
        }

        return null;
    }

    private function authorizeRequestRead(Request $request): ?JsonResponse
    {
        if ($denied = $this->authorizeTokenAbility($request, 'customer:package-requests:read')) {
            if ($this->authorizeTokenAbility($request, 'customer:package-requests:manage')) {
                return $denied;
            }
        }

        $user = $request->user();
        if (! $user->hasRole('Super Admin') && ! $user->hasAnyPermission(['view-purchase-requests', 'manage-purchase-requests'])) {
            return response()->json([
                'success' => false,
                'message' => 'This staff account no longer has package request visibility access.',
            ], 403);
        }

        return null;
    }

    private function authorizeRequestManagement(Request $request): ?JsonResponse
    {
        if ($denied = $this->authorizeTokenAbility($request, 'customer:package-requests:manage')) {
            return $denied;
        }

        $user = $request->user();
        if (! $user->hasRole('Super Admin') && ! $user->hasAnyPermission(['manage-purchase-requests'])) {
            return response()->json([
                'success' => false,
                'message' => 'This staff account no longer has package request management access.',
            ], 403);
        }

        return null;
    }

    private function authorizeNetworkRead(Request $request): ?JsonResponse
    {
        if ($denied = $this->authorizeTokenAbility($request, 'network:read')) {
            return $denied;
        }

        $user = $request->user();
        if (! $user->hasRole('Super Admin') && ! $user->hasAnyPermission(['network-inventory', 'mikrotik-setup', 'view-noc-network'])) {
            return response()->json([
                'success' => false,
                'message' => 'This staff account no longer has network inventory access.',
            ], 403);
        }

        return null;
    }

    /**
     * Record a confirmed payment through the existing billing service.
     * POST /api/v1/payments
     *
     * Call this endpoint only after the payment provider/backend has verified
     * that the transaction succeeded. Never embed the privileged bearer token
     * in a publicly distributed Android APK.
     */
    public function createPayment(Request $request, PaymentService $paymentService): JsonResponse
    {
        if ($denied = $this->authorizeTokenAbility($request, 'api:payments:create')) {
            return $denied;
        }

        // Never accept a client claim as proof of payment. Keep writes disabled
        // until a trusted server-side payment-provider verification flow is configured.
        if (! (bool) config('services.android_api.payment_writes_enabled', false)) {
            return response()->json([
                'success' => false,
                'status' => 'payment_verification_not_configured',
                'message' => 'Payment recording is disabled until server-side payment-provider verification is configured.',
            ], 503);
        }

        $request->merge([
            'method' => strtolower(trim((string) $request->input('method', ''))),
        ]);

        $validated = $request->validate([
            'customerId' => ['required', 'string', 'max:100'],
            'invoiceId' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'method' => ['required', 'string', 'in:bkash,nagad,rocket,upay,sslcommerz'],
            'transactionId' => ['required', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $customer = CustomersInfo::query()
            ->where('customer_unique_id', trim($validated['customerId']))
            ->first();

        if (! $customer) {
            return response()->json([
                'success' => false,
                'message' => 'Customer not found.',
            ], 404);
        }

        if (! $customer->billing) {
            return response()->json([
                'success' => false,
                'message' => 'Billing information is not configured for this customer.',
            ], 422);
        }

        $transactionId = trim($validated['transactionId']);
        $existing = CollectionSummary::query()
            ->where('transaction_id', $transactionId)
            ->first();

        if ($existing) {
            if (
                $existing->payment_status === 'paid'
                && $existing->customer_collection_unique_id === $customer->customer_unique_id
                && (float) $existing->collection_amount === (float) $validated['amount']
            ) {
                return response()->json([
                    'success' => true,
                    'status' => 'duplicate',
                    'message' => 'This payment was already processed.',
                    'transactionId' => $transactionId,
                ]);
            }

            return response()->json([
                'success' => false,
                'status' => 'transaction_id_conflict',
                'message' => 'This transaction ID has already been used.',
            ], 409);
        }

        $metadata = [
            'source' => 'xlink_android_api',
            'external_invoice_id' => trim($validated['invoiceId']),
            'notes' => $validated['notes'] ?? null,
            'api_token_id' => $request->user()->currentAccessToken()->getKey(),
        ];

        try {
            $processed = $paymentService->processSuccessPayment(
                $customer,
                (float) $validated['amount'],
                strtolower($validated['method']),
                $transactionId,
                $metadata
            );

            if (! $processed) {
                return response()->json([
                    'success' => true,
                    'status' => 'duplicate',
                    'message' => 'This payment was already processed.',
                    'transactionId' => $transactionId,
                ]);
            }

            $customer->refresh();
            $billing = $customer->billing;

            return response()->json([
                'success' => true,
                'status' => 'success',
                'message' => 'Payment recorded successfully.',
                'customerId' => $customer->customer_unique_id,
                'invoiceId' => $validated['invoiceId'],
                'transactionId' => $transactionId,
                'amount' => (float) $validated['amount'],
                'method' => strtolower($validated['method']),
                'customerStatus' => $customer->status,
                'dueAmount' => $billing ? (float) $billing->due_amount : null,
            ], 201);
        } catch (\Throwable $e) {
            Log::error('X-Link Android API payment failed.', [
                'customer_id' => $customer->customer_unique_id,
                'transaction_id' => $transactionId,
                'exception' => get_class($e),
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Payment could not be processed. Check the customer billing record and server logs.',
            ], 500);
        }
    }

    private function authorizeTokenAbility(Request $request, string $ability): ?JsonResponse
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        // Reject browser/session authentication. These endpoints require a real,
        // scoped Sanctum personal access token.
        if (! $user || ! $token instanceof PersonalAccessToken) {
            return response()->json([
                'success' => false,
                'message' => 'A valid API bearer token is required.',
            ], 401);
        }

        if (! ($user instanceof User) || ! $user->hasAnyRole(['Super Admin', 'Admin', 'Manager', 'NOC'])) {
            return response()->json([
                'success' => false,
                'message' => 'This staff account is no longer permitted to use the Android staff API.',
            ], 403);
        }

        if (! $token->can($ability)) {
            return response()->json([
                'success' => false,
                'message' => 'This API token does not have permission for this operation.',
            ], 403);
        }

        return null;
    }
}