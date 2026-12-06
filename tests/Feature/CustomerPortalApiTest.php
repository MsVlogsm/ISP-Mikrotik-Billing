<?php

namespace Tests\Feature;

use App\Models\CollectionSummary;
use App\Models\CustomersInfo;
use App\Models\PPPSecrets;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class CustomerPortalApiTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_staff_api_token_cannot_access_customer_portal_endpoints(): void
    {
        $staff = User::factory()->create();
        $token = $staff->createToken('staff-api-token')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/portal/v1/dashboard')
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
