<?php

namespace Tests\Feature;

use App\Models\CustomersInfo;
use App\Models\PPPSecrets;
use App\Models\SupportCall;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MobileSupportApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_open_a_complaint_and_exchange_chat_messages_with_support(): void
    {
        [$customerAccount, $customer] = $this->createCustomer('mobile-support-client', 'SUPPORT-CID-001');
        $customerToken = $customerAccount->createToken('mobile-support-client', ['customer:portal'])->plainTextToken;

        $created = $this->withToken($customerToken)
            ->postJson('/api/mobile/v1/support/tickets', [
                'subject' => 'Internet connection problem',
                'category' => 'Connection',
                'message' => 'My internet connection is unstable.',
            ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.customer_id', $customer->customer_unique_id);

        $ticketId = $created->json('data.id');

        $this->withToken($customerToken)
            ->getJson('/api/mobile/v1/support/tickets')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ticketId);

        $staff = User::factory()->create([
            'email' => 'mobile-support@example.test',
            'password' => bcrypt('support-password'),
        ]);
        $staff->assignRole(Role::findOrCreate('Support', 'web'));
        $staffToken = $staff->createToken('mobile-support-staff', ['api:customers:read', 'support:manage'])->plainTextToken;

        $this->withToken($staffToken)
            ->postJson('/api/mobile/v1/support/tickets/'.$ticketId.'/messages', [
                'message' => 'Support has received your complaint.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.sender_type', 'staff');

        $this->withToken($customerToken)
            ->postJson('/api/mobile/v1/support/tickets/'.$ticketId.'/messages', [
                'message' => 'Thank you. The issue is still happening.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.sender_type', 'customer');

        $this->withToken($customerToken)
            ->getJson('/api/mobile/v1/support/tickets/'.$ticketId.'/messages')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.1.message', 'Support has received your complaint.');
    }

    public function test_customer_cannot_read_another_customers_support_ticket(): void
    {
        [$firstAccount] = $this->createCustomer('mobile-support-owner', 'SUPPORT-CID-OWNER');
        [$secondAccount] = $this->createCustomer('mobile-support-other', 'SUPPORT-CID-OTHER');
        $ownerToken = $firstAccount->createToken('support-owner', ['customer:portal'])->plainTextToken;
        $otherToken = $secondAccount->createToken('support-other', ['customer:portal'])->plainTextToken;

        $ticket = $this->withToken($ownerToken)
            ->postJson('/api/mobile/v1/support/tickets', [
                'subject' => 'Private customer complaint',
                'message' => 'This is visible only to the account owner and support staff.',
            ])
            ->assertCreated()
            ->json('data');

        $this->withToken($otherToken)
            ->getJson('/api/mobile/v1/support/tickets/'.$ticket['id'].'/messages')
            ->assertNotFound();
    }

    public function test_noc_role_can_use_the_unified_mobile_staff_login(): void
    {
        $staff = User::factory()->create([
            'email' => 'mobile-noc@example.test',
            'password' => bcrypt('noc-password'),
        ]);
        $staff->assignRole(Role::findOrCreate('NOC', 'web'));

        $this->postJson('/api/mobile/v1/auth/login', [
            'login' => $staff->email,
            'password' => 'noc-password',
            'device_name' => 'X-Link Android NOC',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('account_type', 'admin')
            ->assertJsonPath('user.email', $staff->email);
    }

    public function test_customer_can_start_a_support_call_and_staff_can_accept_it(): void
    {
        [$customerAccount] = $this->createCustomer('mobile-call-client', 'SUPPORT-CALL-CID');
        $customerToken = $customerAccount->createToken('mobile-call-client', ['customer:portal'])->plainTextToken;

        $ticket = $this->withToken($customerToken)
            ->postJson('/api/mobile/v1/support/tickets', [
                'subject' => 'Call request',
                'message' => 'Please call me about this connection issue.',
            ])
            ->assertCreated()
            ->json('data');

        $call = $this->withToken($customerToken)
            ->postJson('/api/mobile/v1/support/calls', ['ticket_id' => $ticket['id']])
            ->assertCreated()
            ->assertJsonPath('data.status', 'ringing')
            ->json('data');

        $staff = User::factory()->create();
        $staff->assignRole(Role::findOrCreate('NOC', 'web'));
        $staffToken = $staff->createToken('mobile-call-noc', ['support:manage'])->plainTextToken;

        $this->withToken($staffToken)
            ->getJson('/api/mobile/v1/support/calls/incoming')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $call['id']);

        $this->withToken($staffToken)
            ->patchJson('/api/mobile/v1/support/calls/'.$call['id'], ['action' => 'accept'])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $this->withToken($customerToken)
            ->getJson('/api/mobile/v1/support/calls/'.$call['id'])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $this->assertDatabaseHas('support_calls', [
            'id' => $call['id'],
            'accepted_by_type' => 'staff',
            'accepted_by_id' => $staff->id,
        ]);
    }

    public function test_support_calls_cannot_be_accessed_by_unrelated_accounts(): void
    {
        [$customerAccount] = $this->createCustomer('mobile-call-owner', 'SUPPORT-CALL-OWNER');
        [$otherAccount] = $this->createCustomer('mobile-call-visitor', 'SUPPORT-CALL-VISITOR');
        $ownerToken = $customerAccount->createToken('call-owner', ['customer:portal'])->plainTextToken;
        $otherToken = $otherAccount->createToken('call-other', ['customer:portal'])->plainTextToken;

        $ticket = $this->withToken($ownerToken)
            ->postJson('/api/mobile/v1/support/tickets', [
                'subject' => 'Private call',
                'message' => 'Support only.',
            ])->json('data');

        $call = $this->withToken($ownerToken)
            ->postJson('/api/mobile/v1/support/calls', ['ticket_id' => $ticket['id']])
            ->assertCreated()
            ->json('data');

        $this->withToken($otherToken)
            ->getJson('/api/mobile/v1/support/calls/'.$call['id'])
            ->assertNotFound();
    }

    private function createCustomer(string $username, string $customerId): array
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
}