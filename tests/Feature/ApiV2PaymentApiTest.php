<?php

namespace Tests\Feature;

use App\Models\BillingInfo;
use App\Models\CustomersInfo;
use App\Models\IntegrationApiClient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ApiV2PaymentApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-26 10:00:00', 'Asia/Dhaka'));
        Event::fake();
    }

    public function test_payments_quote_returns_only_customer_reference_and_server_calculated_prepaid_amount(): void
    {
        $customer = $this->createCustomer('XL-PAY-QUOTE-001', 'active', 'prepaid', 0, 500, '2027-01-03');
        $token = $this->integrationToken(['payments:quote']);

        $this->withToken($token)
            ->getJson('/api/v2/payment/customers/'.$customer->customer_unique_id.'/quote')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.customer_id', $customer->customer_unique_id)
            ->assertJsonPath('data.billing.billing_type', 'prepaid')
            ->assertJsonPath('data.billing.payable_amount', 500)
            ->assertJsonMissingPath('data.customer_name')
            ->assertJsonMissingPath('data.mobile');
    }

    public function test_payment_collection_records_verified_amount_and_extends_prepaid_cycle_once(): void
    {
        $customer = $this->createCustomer('XL-PAY-COLLECT-001', 'active', 'prepaid', 0, 500, '2027-01-03');
        $token = $this->integrationToken(['payments:quote', 'payments:collect']);
        $attemptKey = (string) Str::uuid();

        $payload = [
            'customer_id' => $customer->customer_unique_id,
            'amount' => 500,
            'payment_method' => 'bkash',
            'transaction_id' => 'BKASH-XL-PAY-001',
            'payment_attempt_key' => $attemptKey,
            'send_sms' => false,
        ];

        $this->withToken($token)
            ->postJson('/api/v2/payments/collections', $payload)
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('collection.transaction_id', 'BKASH-XL-PAY-001')
            ->assertJsonPath('billing.expiry_date', '2027-02-03');

        $this->assertDatabaseCount('collection_summaries', 1);
        $this->assertDatabaseHas('collection_summaries', [
            'customer_collection_unique_id' => $customer->customer_unique_id,
            'collection_amount' => 500,
            'payment_method' => 'bkash',
            'transaction_id' => 'BKASH-XL-PAY-001',
            'payment_status' => 'paid',
            'payment_attempt_key' => $attemptKey,
        ]);
        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'due_amount' => 0,
            'auto_disable_date' => '2027-02-03',
        ]);

        $this->withToken($token)
            ->postJson('/api/v2/payments/collections', $payload)
            ->assertOk()
            ->assertJsonPath('status', 'duplicate');

        $this->assertDatabaseCount('collection_summaries', 1);
    }

    public function test_payment_collection_rejects_stale_amount_after_bill_changes(): void
    {
        $customer = $this->createCustomer('XL-PAY-STALE-001', 'active', 'postpaid', 500, 500, '2026-12-03');
        $token = $this->integrationToken(['payments:quote', 'payments:collect']);

        $customer->billing()->update(['due_amount' => 600]);

        $this->withToken($token)
            ->postJson('/api/v2/payments/collections', [
                'customer_id' => $customer->customer_unique_id,
                'amount' => 500,
                'payment_method' => 'nagad',
                'transaction_id' => 'NAGAD-XL-PAY-STALE-001',
                'payment_attempt_key' => (string) Str::uuid(),
                'send_sms' => false,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');

        $this->assertDatabaseCount('collection_summaries', 0);
        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'due_amount' => 600,
        ]);
    }

    public function test_payment_collection_requires_its_dedicated_integration_scope(): void
    {
        $customer = $this->createCustomer('XL-PAY-SCOPE-001', 'active', 'postpaid', 500, 500, '2026-12-03');
        $token = $this->integrationToken(['payments:quote']);

        $this->withToken($token)
            ->postJson('/api/v2/payments/collections', [
                'customer_id' => $customer->customer_unique_id,
                'amount' => 500,
                'payment_method' => 'rocket',
                'transaction_id' => 'ROCKET-XL-PAY-SCOPE-001',
                'payment_attempt_key' => (string) Str::uuid(),
                'send_sms' => false,
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('collection_summaries', 0);
    }

    public function test_payment_collection_rechecks_customer_status_after_quote(): void
    {
        $customer = $this->createCustomer('XL-PAY-STATUS-001', 'active', 'postpaid', 500, 500, '2026-12-03');
        $token = $this->integrationToken(['payments:quote', 'payments:collect']);

        $this->withToken($token)
            ->getJson('/api/v2/payment/customers/'.$customer->customer_unique_id.'/quote')
            ->assertOk();

        $customer->update(['status' => 'left']);

        $this->withToken($token)
            ->postJson('/api/v2/payments/collections', [
                'customer_id' => $customer->customer_unique_id,
                'amount' => 500,
                'payment_method' => 'bkash',
                'transaction_id' => 'BKASH-XL-PAY-STATUS-001',
                'payment_attempt_key' => (string) Str::uuid(),
                'send_sms' => false,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('customer_id');

        $this->assertDatabaseCount('collection_summaries', 0);
        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'due_amount' => 500,
        ]);
    }

    public function test_payment_api_denies_an_existing_token_after_its_owner_loses_collection_permission(): void
    {
        $customer = $this->createCustomer('XL-PAY-OWNER-PERMISSION-001', 'active', 'postpaid', 500, 500, '2027-01-03');
        $adminRole = Role::findOrCreate('Admin', 'web');
        $adminRole->revokePermissionTo('payment-collection');
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $owner->assignRole($adminRole);
        $owner->givePermissionTo(Permission::findOrCreate('payment-collection', 'web'));

        $clientId = 'xlink-pay-owner-permission-'.Str::lower(Str::random(10));
        $secret = Str::random(48);
        IntegrationApiClient::create([
            'user_id' => $owner->getKey(),
            'name' => 'Owner permission revocation test',
            'client_id' => $clientId,
            'client_secret_hash' => hash('sha256', $secret),
            'scopes' => ['payments:quote'],
            'rate_limit_per_minute' => 60,
            'is_active' => true,
        ]);

        $token = $this->postJson('/api/v2/auth/token', [
            'client_id' => $clientId,
            'client_secret' => $secret,
        ])->assertOk()->json('access_token');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson('/api/v2/payment/customers/'.$customer->customer_unique_id.'/quote')
            ->assertOk();

        $owner->revokePermissionTo('payment-collection');
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v2/payment/customers/'.$customer->customer_unique_id.'/quote')
            ->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_payment_api_does_not_issue_payment_scopes_without_collection_permission(): void
    {
        $adminRole = Role::findOrCreate('Admin', 'web');
        $adminRole->revokePermissionTo('payment-collection');
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $owner->assignRole($adminRole);
        $clientId = 'xlink-pay-owner-no-permission-'.Str::lower(Str::random(10));
        $secret = Str::random(48);
        IntegrationApiClient::create([
            'user_id' => $owner->getKey(),
            'name' => 'Owner without collection permission',
            'client_id' => $clientId,
            'client_secret_hash' => hash('sha256', $secret),
            'scopes' => ['payments:quote', 'payments:collect'],
            'rate_limit_per_minute' => 60,
            'is_active' => true,
        ]);

        $this->postJson('/api/v2/auth/token', [
            'client_id' => $clientId,
            'client_secret' => $secret,
        ])->assertForbidden();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $owner->getKey(),
            'name' => 'api-client:'.$clientId,
        ]);
    }

    public function test_payment_attempt_key_rejects_reuse_with_different_payment_details(): void
    {
        $customer = $this->createCustomer('XL-PAY-IDEMPOTENCY-001', 'active', 'postpaid', 500, 500, '2026-12-03');
        $otherCustomer = $this->createCustomer('XL-PAY-IDEMPOTENCY-002', 'active', 'postpaid', 500, 500, '2026-12-03');
        $token = $this->integrationToken(['payments:quote', 'payments:collect']);
        $attemptKey = (string) Str::uuid();

        $payload = [
            'customer_id' => $customer->customer_unique_id,
            'amount' => 500,
            'payment_method' => 'bkash',
            'transaction_id' => 'BKASH-XL-PAY-IDEMPOTENCY-001',
            'payment_attempt_key' => $attemptKey,
            'send_sms' => false,
        ];

        $this->withToken($token)
            ->postJson('/api/v2/payments/collections', $payload)
            ->assertCreated();

        $differentPayloads = [
            array_replace($payload, ['customer_id' => $otherCustomer->customer_unique_id]),
            array_replace($payload, ['amount' => 450]),
            array_replace($payload, ['payment_method' => 'nagad']),
            array_replace($payload, ['transaction_id' => 'BKASH-XL-PAY-IDEMPOTENCY-DIFFERENT']),
        ];

        foreach ($differentPayloads as $differentPayload) {
            $this->withToken($token)
                ->postJson('/api/v2/payments/collections', $differentPayload)
                ->assertStatus(409)
                ->assertJsonPath('success', false);
        }

        $this->assertDatabaseCount('collection_summaries', 1);
        $this->assertDatabaseHas('collection_summaries', [
            'customer_collection_unique_id' => $customer->customer_unique_id,
            'collection_amount' => 500,
            'payment_method' => 'bkash',
            'transaction_id' => 'BKASH-XL-PAY-IDEMPOTENCY-001',
            'payment_attempt_key' => $attemptKey,
        ]);
    }

    private function createCustomer(
        string $customerId,
        string $status,
        string $billingType,
        float $dueAmount,
        float $monthlyRent,
        string $expiryDate
    ): CustomersInfo {
        $customer = CustomersInfo::create([
            'customer_unique_id' => $customerId,
            'customer_name' => 'X-Link Pay Test Customer',
            'connection_date' => '2026-10-03',
            'status' => $status,
            'disable_count' => 0,
        ]);

        BillingInfo::create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => $billingType,
            'monthly_rent' => $monthlyRent,
            'total_amount' => $monthlyRent,
            'due_amount' => $dueAmount,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => $expiryDate,
            'auto_disable_month' => 0,
        ]);

        return $customer->load('billing');
    }

    private function integrationToken(array $scopes): string
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $owner->assignRole(Role::findOrCreate('Admin', 'web'));
        $owner->givePermissionTo(Permission::findOrCreate('payment-collection', 'web'));

        $clientId = 'xlink-pay-test-'.Str::lower(Str::random(12));
        $secret = Str::random(48);

        IntegrationApiClient::create([
            'user_id' => $owner->getKey(),
            'name' => 'X-Link Pay automated test',
            'client_id' => $clientId,
            'client_secret_hash' => hash('sha256', $secret),
            'scopes' => $scopes,
            'rate_limit_per_minute' => 60,
            'is_active' => true,
        ]);

        return $this->postJson('/api/v2/auth/token', [
            'client_id' => $clientId,
            'client_secret' => $secret,
            'device_name' => 'X-Link Pay tests',
        ])->assertOk()->json('access_token');
    }
}
