<?php

namespace Tests\Feature;

use App\Models\BillingInfo;
use App\Models\CollectionSummary;
use App\Models\CustomersInfo;
use App\Models\PPPSecrets;
use App\Models\PackageList;
use App\Models\RouterList;
use App\Models\User;
use App\Http\Controllers\MikrotikController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class CustomerPortalApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_mobile_login_selects_client_mode_for_a_linked_pppoe_account(): void
    {
        [$account, $customer] = $this->createCustomerAccount('android-shared-client-001', 'ANDROID-SHARED-CLIENT-001');

        $response = $this->postJson('/api/mobile/v1/auth/login', [
            'login' => $account->username,
            'password' => 'portal-password',
            'device_name' => 'X-Link Android',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('account_type', 'client')
            ->assertJsonPath('abilities.0', 'customer:portal')
            ->assertJsonPath('user.customer_id', $customer->customer_unique_id);
    }

    public function test_shared_mobile_login_selects_admin_mode_for_an_approved_staff_account(): void
    {
        $staff = User::factory()->create([
            'email' => 'mobile.admin@example.test',
            'password' => bcrypt('admin-password'),
        ]);
        $staff->assignRole(\Spatie\Permission\Models\Role::findOrCreate('Super Admin', 'web'));

        $response = $this->postJson('/api/mobile/v1/auth/login', [
            'login' => $staff->email,
            'password' => 'admin-password',
            'device_name' => 'X-Link Android',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('account_type', 'admin')
            ->assertJsonPath('abilities.0', 'api:customers:read')
            ->assertJsonPath('abilities.1', 'network:read')
            ->assertJsonPath('user.email', $staff->email);
    }

    public function test_shared_mobile_login_limits_support_role_to_support_only_abilities(): void
    {
        $staff = User::factory()->create([
            'email' => 'mobile.support-only@example.test',
            'password' => bcrypt('support-password'),
        ]);
        $staff->assignRole(\Spatie\Permission\Models\Role::findOrCreate('Support', 'web'));

        $response = $this->postJson('/api/mobile/v1/auth/login', [
            'login' => $staff->email,
            'password' => 'support-password',
            'device_name' => 'X-Link Android Support',
        ]);

        $response->assertOk()
            ->assertJsonPath('account_type', 'admin')
            ->assertJsonPath('abilities.0', 'support:manage')
            ->assertJsonPath('abilities.1', 'support:only');

        $token = $response->json('access_token');

        $this->withToken($token)
            ->getJson('/api/v1/customers')
            ->assertForbidden();

        $this->withToken($token)
            ->getJson('/api/mobile/v1/support/tickets')
            ->assertOk();
    }

    public function test_shared_mobile_login_grants_payment_collection_only_to_authorized_staff(): void
    {
        $staff = User::factory()->create([
            'email' => 'mobile.collector@example.test',
            'password' => bcrypt('collector-password'),
        ]);
        $staff->assignRole(\Spatie\Permission\Models\Role::findOrCreate('NOC', 'web'));
        $staff->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('payment-collection', 'web'));

        $response = $this->postJson('/api/mobile/v1/auth/login', [
            'login' => $staff->email,
            'password' => 'collector-password',
            'device_name' => 'X-Link Android Collector',
        ]);

        $response->assertOk()
            ->assertJsonFragment(['payments:collect']);
    }

    public function test_shared_mobile_logout_revokes_the_current_account_token(): void
    {
        [$account] = $this->createCustomerAccount('android-shared-logout-001', 'ANDROID-SHARED-LOGOUT-001');
        $token = $account->createToken('x-link-android: shared', ['customer:portal'])->plainTextToken;
        $tokenId = $account->tokens()->latest('id')->value('id');

        $this->withToken($token)
            ->postJson('/api/mobile/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenId]);
    }

    public function test_staff_mobile_collection_posts_to_the_existing_billing_ledger_and_is_idempotent(): void
    {
        [$account, $customer] = $this->createCustomerAccount('android-collection-api-001', 'ANDROID-COLLECTION-API-001');
        $customer->forceFill(['connection_date' => now()->subMonths(2)->toDateString()])->save();
        BillingInfo::create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
            'monthly_rent' => 500,
            'total_amount' => 500,
            'due_amount' => 500,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => now()->subDay()->toDateString(),
            'auto_disable_month' => 0,
        ]);

        $staff = User::factory()->create([
            'email' => 'mobile-collection-admin@example.test',
            'password' => bcrypt('collector-password'),
        ]);
        $staff->assignRole(\Spatie\Permission\Models\Role::findOrCreate('NOC', 'web'));
        $staff->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('payment-collection', 'web'));
        $token = $staff->createToken('x-link-android: collection', [
            'api:customers:read',
            'payments:collect',
        ])->plainTextToken;

        $payload = [
            'customer_id' => $customer->customer_unique_id,
            'amount' => 500,
            'payment_method' => 'cash',
            'collection_date' => now()->subMinute()->toDateTimeString(),
            'payment_attempt_key' => (string) \Illuminate\Support\Str::uuid(),
            'send_sms' => false,
        ];

        $this->withToken($token)
            ->postJson('/api/v1/collections', $payload)
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('collection.amount', 500);

        $this->assertDatabaseCount('collection_summaries', 1);
        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'paid_amount' => 500,
            'due_amount' => 0,
        ]);
        $this->assertTrue(
            \Carbon\Carbon::parse($customer->billing()->value('auto_disable_date'))
                ->gt(now()->startOfDay())
        );

        $this->withToken($token)
            ->getJson('/api/v1/customers/'.$customer->customer_unique_id)
            ->assertOk()
            ->assertJsonPath('data.customerId', $customer->customer_unique_id)
            ->assertJsonPath('data.billing.paidAmount', 500);

        $this->withToken($token)
            ->getJson('/api/v1/collections?customer_id='.$customer->customer_unique_id.'&per_page=50')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.amount', 500)
            ->assertJsonPath('meta.total', 1);

        $this->withToken($token)
            ->postJson('/api/v1/collections', $payload)
            ->assertOk()
            ->assertJsonPath('status', 'duplicate');

        $this->assertDatabaseCount('collection_summaries', 1);

        $duplicateReceipt = $payload;
        $duplicateReceipt['payment_attempt_key'] = (string) \Illuminate\Support\Str::uuid();

        $this->withToken($token)
            ->postJson('/api/v1/collections', $duplicateReceipt)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('notes');

        $this->assertDatabaseCount('collection_summaries', 1);
    }

    public function test_staff_mobile_overpayment_creates_the_existing_customer_advance_credit(): void
    {
        [, $customer] = $this->createCustomerAccount('android-advance-api-001', 'ANDROID-ADVANCE-API-001');
        $customer->forceFill(['connection_date' => now()->subMonths(2)->toDateString()])->save();
        BillingInfo::create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'postpaid',
            'monthly_rent' => 500,
            'total_amount' => 500,
            'due_amount' => 500,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => now()->subDay()->toDateString(),
            'auto_disable_month' => 0,
        ]);

        $staff = User::factory()->create([
            'email' => 'mobile-advance-collector@example.test',
            'password' => bcrypt('collector-password'),
        ]);
        $staff->assignRole(\Spatie\Permission\Models\Role::findOrCreate('NOC', 'web'));
        $staff->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('payment-collection', 'web'));
        $token = $staff->createToken('x-link-android: collection', ['payments:collect'])->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/collections', [
                'customer_id' => $customer->customer_unique_id,
                'amount' => 1100,
                'payment_method' => 'cash',
                'collection_date' => now()->subMinute()->toDateTimeString(),
                'payment_attempt_key' => (string) \Illuminate\Support\Str::uuid(),
                'send_sms' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('customer_advance_ledger_entries', [
            'customer_unique_id' => $customer->customer_unique_id,
            'direction' => 'credit',
            'transaction_type' => 'overpayment',
            'amount' => 600,
        ]);
        $this->assertSame(
            600.0,
            app(\App\Services\CustomerAdvanceLedgerService::class)->balance($customer->customer_unique_id)
        );
    }

    public function test_mobile_collection_rechecks_the_staff_payment_permission_on_every_request(): void
    {
        $staff = User::factory()->create([
            'email' => 'mobile-collection-revoked@example.test',
            'password' => bcrypt('collector-password'),
        ]);
        $staff->assignRole(\Spatie\Permission\Models\Role::findOrCreate('NOC', 'web'));
        $staff->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('payment-collection', 'web'));
        $token = $staff->createToken('x-link-android: collection', ['payments:collect'])->plainTextToken;
        $staff->revokePermissionTo('payment-collection');

        $this->withToken($token)
            ->getJson('/api/v1/collections?customer_id=not-used')
            ->assertForbidden();
    }

    public function test_linked_pppoe_customer_can_sign_in_and_receive_a_customer_token(): void
    {
        [$account, $customer] = $this->createCustomerAccount('android-login-001', 'ANDROID-CID-001');

        $response = $this->postJson('/api/portal/v1/auth/login', [
            'username' => $account->username,
            'password' => 'portal-password',
            'device_name' => 'X-Link Android',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'success',
                'token_type',
                'access_token',
                'expires_at',
                'user' => ['id', 'username', 'customer_id', 'name'],
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('user.customer_id', $customer->customer_unique_id)
            ->assertJsonPath('user.name', $customer->customer_name);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => PPPSecrets::class,
            'tokenable_id' => $account->getKey(),
            'name' => 'x-link-android: X-Link Android',
        ]);
    }

    public function test_customer_token_only_returns_its_own_dashboard_and_payment_history(): void
    {
        [$accountA, $customerA] = $this->createCustomerAccount('android-owner-a', 'ANDROID-OWNER-A');
        [, $customerB] = $this->createCustomerAccount('android-owner-b', 'ANDROID-OWNER-B');

        $this->createCollection($customerA, 101001, 'ANDROID-TRX-A');
        $this->createCollection($customerB, 101002, 'ANDROID-TRX-B');

        $token = $accountA->createToken(
            'x-link-android: test',
            ['customer:portal'],
            now()->addDays(30)
        )->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/portal/v1/dashboard?customer_id=ANDROID-OWNER-B')
            ->assertOk()
            ->assertJsonPath('customer.customer_id', 'ANDROID-OWNER-A')
            ->assertJsonCount(1, 'recent_payments')
            ->assertJsonPath('recent_payments.0.invoice_number', 101001)
            ->assertJsonPath('recent_payments.0.transaction_id', 'ANDROID-TRX-A');

        $this->withToken($token)
            ->getJson('/api/portal/v1/payments?customer_id=ANDROID-OWNER-B&per_page=20')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_number', 101001)
            ->assertJsonPath('data.0.transaction_id', 'ANDROID-TRX-A')
            ->assertJsonPath('meta.total', 1);
    }

    public function test_customer_token_can_read_only_its_own_live_traffic(): void
    {
        [$account, $customer] = $this->createCustomerAccount('android-traffic-001', 'ANDROID-TRAFFIC-001');
        RouterList::create([
            'router_name' => 'Portal Test Router',
            'ip_address' => '192.0.2.1',
            'username' => 'test',
            'password' => 'test',
        ]);
        $account->forceFill(['router_name' => 'Portal Test Router'])->save();
        $token = $account->createToken('x-link-android: traffic', ['customer:portal'])->plainTextToken;

        $this->mock(MikrotikController::class, function ($mock): void {
            $mock->shouldReceive('getLiveCustomerTraffic')
                ->once()
                ->with('Portal Test Router', 'android-traffic-001')
                ->andReturn([
                    'interface' => '<pppoe-android-traffic-001>',
                    'rx-bits-per-second' => 250000,
                    'tx-bits-per-second' => 1000000,
                    'rx-bytes' => 2048,
                    'tx-bytes' => 8192,
                    'rx-mb' => 0.00,
                    'tx-mb' => 0.01,
                ]);
        });

        $this->withToken($token)
            ->getJson('/api/portal/v1/traffic?customer_id=ANOTHER-CUSTOMER&router=OTHER-ROUTER')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('customer_id', $customer->customer_unique_id)
            ->assertJsonPath('online', true)
            ->assertJsonPath('download_bits_per_second', 1000000)
            ->assertJsonPath('upload_bits_per_second', 250000)
            ->assertJsonPath('download_bytes', 8192)
            ->assertJsonPath('upload_bytes', 2048);
    }

    public function test_customer_live_traffic_requires_a_linked_router(): void
    {
        [$account] = $this->createCustomerAccount('android-traffic-no-router', 'ANDROID-TRAFFIC-NO-ROUTER');
        $token = $account->createToken('x-link-android: traffic', ['customer:portal'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/portal/v1/traffic')
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_staff_api_token_cannot_access_customer_portal_endpoints(): void
    {
        $staff = User::factory()->create();
        $token = $staff->createToken('staff-api-token')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/portal/v1/dashboard')
            ->assertForbidden();

        $this->withToken($token)
            ->getJson('/api/portal/v1/traffic')
            ->assertForbidden();
    }

    public function test_customer_can_revoke_only_the_current_portal_token(): void
    {
        [$account] = $this->createCustomerAccount('android-logout-001', 'ANDROID-LOGOUT-001');
        $plainTextToken = $account->createToken(
            'x-link-android: test',
            ['customer:portal'],
            now()->addDays(30)
        )->plainTextToken;
        $tokenId = $account->tokens()->latest('id')->value('id');

        $this->withToken($plainTextToken)
            ->postJson('/api/portal/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenId]);

        Auth::forgetGuards();

        $this->withToken($plainTextToken)
            ->getJson('/api/portal/v1/dashboard')
            ->assertUnauthorized();
    }

    public function test_invalid_credentials_and_unlinked_pppoe_accounts_cannot_sign_in(): void
    {
        $linked = $this->createCustomerAccount('android-invalid-001', 'ANDROID-INVALID-001')[0];
        $unlinked = PPPSecrets::create([
            'username' => 'android-unlinked-001',
            'password' => 'portal-password',
        ]);

        $this->postJson('/api/portal/v1/auth/login', [
            'username' => $linked->username,
            'password' => 'incorrect-password',
        ])->assertUnauthorized();

        $this->postJson('/api/portal/v1/auth/login', [
            'username' => $unlinked->username,
            'password' => 'portal-password',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }


    public function test_customer_can_request_only_a_published_package_on_their_current_router(): void
    {
        [$account, $customer] = $this->createCustomerAccount('android-package-001', 'ANDROID-PACKAGE-001');
        foreach (['Router Package A', 'Router Package B'] as $routerName) {
            RouterList::create([
                'router_name' => $routerName,
                'ip_address' => '192.0.2.2',
                'username' => 'test',
                'password' => 'test',
            ]);
        }
        $account->forceFill(['router_name' => 'Router Package A'])->save();

        $current = PackageList::create([
            'package' => 'Android Current 10M',
            'price' => 500,
            'router_name' => 'Router Package A',
            'show_on_site' => true,
        ]);
        $requested = PackageList::create([
            'package' => 'Android Requested 20M',
            'price' => 700,
            'router_name' => 'Router Package A',
            'show_on_site' => true,
        ]);
        PackageList::create([
            'package' => 'Android Other Router 30M',
            'price' => 900,
            'router_name' => 'Router Package B',
            'show_on_site' => true,
        ]);
        $customer->forceFill(['package_id' => $current->id])->save();
        $token = $account->createToken('x-link-android: package', ['customer:portal'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/portal/v1/packages')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->withToken($token)
            ->postJson('/api/portal/v1/package-change-requests', [
                'package_id' => $requested->id,
                'customer_note' => 'Please change at next billing cycle.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.requested_package', 'Android Requested 20M');

        $this->assertDatabaseHas('customers_infos', [
            'id' => $customer->id,
            'package_id' => $current->id,
        ]);

        $this->withToken($token)
            ->getJson('/api/portal/v1/package-change-requests')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'pending');

        $this->withToken($token)
            ->postJson('/api/portal/v1/package-change-requests', [
                'package_id' => $requested->id,
            ])
            ->assertStatus(409);
    }

    public function test_customer_can_submit_payment_reference_for_admin_review_without_posting_paid_ledger(): void
    {
        [$account, $customer] = $this->createCustomerAccount('android-payment-001', 'ANDROID-PAYMENT-001');
        $token = $account->createToken('x-link-android: payment', ['customer:portal'])->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/portal/v1/payment-submissions', [
                'amount' => 650,
                'payment_method' => 'bkash',
                'transaction_reference' => 'ANDROID-BKASH-REF-001',
                'paid_at' => now()->subDay()->toDateTimeString(),
                'customer_note' => 'Monthly prepaid bill',
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'pending');

        $this->assertDatabaseHas('customer_payment_submissions', [
            'customer_id' => $customer->id,
            'transaction_reference' => 'ANDROID-BKASH-REF-001',
            'status' => 'pending',
        ]);
        $this->assertDatabaseMissing('collection_summaries', [
            'transaction_id' => 'ANDROID-BKASH-REF-001',
        ]);

        $this->withToken($token)
            ->getJson('/api/portal/v1/payment-submissions')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_customer_token_cannot_access_staff_customer_or_network_endpoints(): void
    {
        [$account] = $this->createCustomerAccount('android-isolation-001', 'ANDROID-ISOLATION-001');
        $token = $account->createToken('x-link-android: client', ['customer:portal'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/customers')
            ->assertForbidden();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertForbidden();

        $this->withToken($token)
            ->getJson('/api/v1/network/traffic')
            ->assertForbidden();
    }

    private function createCustomerAccount(string $username, string $customerId): array
    {
        $account = PPPSecrets::create([
            'username' => $username,
            'password' => 'portal-password',
        ]);

        $customer = CustomersInfo::create([
            'customer_unique_id' => $customerId,
            'customer_name' => 'Customer '.$customerId,
            'status' => 'active',
            'ppp_user_id' => $account->getKey(),
            'disable_count' => 0,
        ]);

        return [$account, $customer];
    }

    private function createCollection(CustomersInfo $customer, int $invoiceNumber, string $transactionId): void
    {
        CollectionSummary::create([
            'customer_collection_unique_id' => $customer->customer_unique_id,
            'collection_date' => now(),
            'collection_amount' => 500,
            'payment_type' => 'online',
            'payment_method' => 'bkash',
            'payment_status' => 'paid',
            'transaction_id' => $transactionId,
            'invoice_no' => $invoiceNumber,
        ]);
    }
}