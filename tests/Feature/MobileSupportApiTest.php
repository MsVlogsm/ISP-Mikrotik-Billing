<?php

namespace Tests\Feature;

use App\Models\CustomersInfo;
use App\Models\PPPSecrets;
use App\Models\SupportCall;
use App\Models\SupportChatAutomation;
use App\Models\PushNotificationToken;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MobileSupportApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_open_a_complaint_and_exchange_chat_messages_with_support(): void
    {
        [$customerAccount, $customer] = $this->createCustomer('mobile-support-client', 'SUPPORT-CID-001');
        Sanctum::actingAs($customerAccount, ['customer:portal']);

        $created = $this
            ->postJson('/api/mobile/v1/support/tickets', [
                'subject' => 'Internet connection problem',
                'category' => 'Connection',
                'message' => 'My internet connection is unstable.',
            ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.customer_id', $customer->customer_unique_id);

        $ticketId = $created->json('data.id');

        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $this->getJson('/api/mobile/v1/support/tickets')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ticketId);

        $staff = User::factory()->create([
            'email' => 'mobile-support@example.test',
            'password' => bcrypt('support-password'),
        ]);
        $staff->assignRole(Role::findOrCreate('Support', 'web'));
        Sanctum::actingAs($staff, ['api:customers:read', 'support:manage']);
        $this
            ->postJson('/api/mobile/v1/support/tickets/'.$ticketId.'/messages', [
                'message' => 'Support has received your complaint.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.sender_type', 'staff');

        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $this->postJson('/api/mobile/v1/support/tickets/'.$ticketId.'/messages', [
                'message' => 'Thank you. The issue is still happening.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.sender_type', 'customer');

        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $this->getJson('/api/mobile/v1/support/tickets/'.$ticketId.'/messages')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.1.message', 'Support has received your complaint.');
    }

    public function test_mobile_ticket_creation_runs_first_message_and_keyword_automations(): void
    {
        [$customerAccount] = $this->createCustomer('mobile-chat-automation', 'SUPPORT-AUTO-CID');
        SupportChatAutomation::query()->create([
            'name' => 'First customer acknowledgement',
            'trigger_type' => 'first_customer_message',
            'response_text' => 'Thanks for contacting support.',
            'priority' => 10,
            'active' => true,
        ]);
        SupportChatAutomation::query()->create([
            'name' => 'Unstable connection guidance',
            'trigger_type' => 'keyword',
            'keyword' => 'unstable',
            'response_text' => 'We will run a line-quality check.',
            'priority' => 20,
            'active' => true,
        ]);

        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $ticket = $this->postJson('/api/mobile/v1/support/tickets', [
            'subject' => 'Internet connection problem',
            'message' => 'My internet connection is unstable.',
        ])->assertCreated()->json('data');

        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket['id'],
            'sender_type' => 'system',
            'message' => 'Thanks for contacting support.',
        ]);
        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket['id'],
            'sender_type' => 'system',
            'message' => 'We will run a line-quality check.',
        ]);
        $this->assertDatabaseCount('support_chat_automation_runs', 2);
    }

    public function test_customer_can_register_push_token_update_typing_and_authorize_private_ticket_channel(): void
    {
        [$customerAccount] = $this->createCustomer('mobile-realtime-client', 'SUPPORT-REALTIME-CID');
        Sanctum::actingAs($customerAccount, ['customer:portal']);

        $ticket = $this->postJson('/api/mobile/v1/support/tickets', [
            'subject' => 'Realtime support check',
            'message' => 'Please check my connection.',
        ])->assertCreated()->json('data');

        $token = str_repeat('fcm-test-token-', 4);
        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $this->postJson('/api/portal/v1/push-tokens', [
            'token' => $token,
            'platform' => 'android',
        ])->assertCreated()->assertJsonPath('data.registered', true);

        $this->assertDatabaseHas('push_notification_tokens', [
            'token_hash' => hash('sha256', $token),
            'tokenable_id' => $customerAccount->id,
            'tokenable_type' => $customerAccount->getMorphClass(),
            'active' => true,
        ]);

        $storedToken = PushNotificationToken::query()
            ->where('token_hash', hash('sha256', $token))
            ->value('token');
        $this->assertNotSame($token, $storedToken);
        $this->assertSame($token, Crypt::decryptString($storedToken));

        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $this->patchJson('/api/mobile/v1/support/tickets/'.$ticket['id'].'/typing', [
            'is_typing' => true,
        ])->assertOk()->assertJsonPath('data.is_typing', true);

        $this->assertDatabaseHas('support_chat_typing_states', [
            'support_ticket_id' => $ticket['id'],
            'user_type' => 'customer',
            'user_id' => $customerAccount->id,
            'is_typing' => true,
        ]);

        $this->assertInstanceOf(PPPSecrets::class, $customerAccount);
        $this->assertSame('SUPPORT-REALTIME-CID', $customerAccount->customer()->value('customer_unique_id'));
        $this->assertSame('SUPPORT-REALTIME-CID', SupportTicket::query()->findOrFail($ticket['id'])->customer_unique_id);

        config()->set('broadcasting.default', 'reverb');
        config()->set('broadcasting.connections.reverb.key', 'xlink-test-key');
        config()->set('broadcasting.connections.reverb.secret', 'xlink-test-secret');
        config()->set('broadcasting.connections.reverb.app_id', 'xlink-test-app');
        config()->set('broadcasting.connections.reverb.options.host', '127.0.0.1');
        config()->set('broadcasting.connections.reverb.options.port', 8080);
        config()->set('broadcasting.connections.reverb.options.scheme', 'http');
        config()->set('broadcasting.connections.reverb.options.useTLS', false);
        require base_path('routes/channels.php');

        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $broadcastAuth = $this->postJson('/api/mobile/v1/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-support-ticket.'.$ticket['id'],
        ]);
        $broadcastAuth->assertOk()->assertJsonStructure(['auth']);

        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $this->deleteJson('/api/portal/v1/push-tokens', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('data.unregistered', true);

        $this->assertDatabaseMissing('push_notification_tokens', [
            'token_hash' => hash('sha256', $token),
            'tokenable_id' => $customerAccount->id,
        ]);
    }

    public function test_customer_cannot_read_another_customers_support_ticket(): void
    {
        [$firstAccount] = $this->createCustomer('mobile-support-owner', 'SUPPORT-CID-OWNER');
        [$secondAccount] = $this->createCustomer('mobile-support-other', 'SUPPORT-CID-OTHER');
        Sanctum::actingAs($firstAccount, ['customer:portal']);
        $ticket = $this
            ->postJson('/api/mobile/v1/support/tickets', [
                'subject' => 'Private customer complaint',
                'message' => 'This is visible only to the account owner and support staff.',
            ])
            ->assertCreated()
            ->json('data');

        Sanctum::actingAs($secondAccount, ['customer:portal']);
        $this->getJson('/api/mobile/v1/support/tickets/'.$ticket['id'].'/messages')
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
        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $ticket = $this
            ->postJson('/api/mobile/v1/support/tickets', [
                'subject' => 'Call request',
                'message' => 'Please call me about this connection issue.',
            ])
            ->assertCreated()
            ->json('data');

        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $call = $this
            ->postJson('/api/mobile/v1/support/calls', ['ticket_id' => $ticket['id']])
            ->assertCreated()
            ->assertJsonPath('data.status', 'ringing')
            ->json('data');

        $staff = User::factory()->create();
        $staff->assignRole(Role::findOrCreate('NOC', 'web'));
        Sanctum::actingAs($staff, ['support:manage']);
        $this
            ->getJson('/api/mobile/v1/support/calls/incoming')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $call['id']);

        Sanctum::actingAs($staff, ['support:manage']);
        $this->patchJson('/api/mobile/v1/support/calls/'.$call['id'], ['action' => 'accept'])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $this->getJson('/api/mobile/v1/support/calls/'.$call['id'])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $this->assertDatabaseHas('support_calls', [
            'id' => $call['id'],
            'accepted_by_type' => 'staff',
            'accepted_by_id' => $staff->id,
        ]);
    }

    public function test_expired_ringing_support_call_does_not_block_a_new_customer_call(): void
    {
        [$customerAccount] = $this->createCustomer('mobile-call-expired-retry', 'SUPPORT-CALL-EXPIRED-RETRY');
        Sanctum::actingAs($customerAccount, ['customer:portal']);

        $ticket = $this->postJson('/api/mobile/v1/support/tickets', [
            'subject' => 'Retry after missed call',
            'message' => 'The previous call request expired.',
        ])->assertCreated()->json('data');

        $expiredCall = SupportCall::query()->create([
            'support_ticket_id' => $ticket['id'],
            'room_name' => 'xlink-support-expired-call-retry',
            'initiator_type' => 'customer',
            'initiator_id' => $customerAccount->getKey(),
            'recipient_type' => 'staff',
            'recipient_id' => null,
            'status' => 'ringing',
            'started_at' => now()->subMinutes(5),
            'expires_at' => now()->subMinutes(3),
        ]);

        $this->assertTrue($expiredCall->expires_at->isPast());

        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $this->postJson('/api/mobile/v1/support/calls', ['ticket_id' => $ticket['id']])
            ->assertCreated()
            ->assertJsonPath('data.status', 'ringing');

        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $this->postJson('/api/mobile/v1/support/calls', ['ticket_id' => $ticket['id']])
            ->assertStatus(409);

        $this->assertDatabaseHas('support_calls', [
            'id' => $expiredCall->id,
            'status' => 'ringing',
            'expires_at' => $expiredCall->expires_at,
        ]);
    }

    public function test_support_call_limit_is_independent_from_ticket_polling(): void
    {
        [$customerAccount] = $this->createCustomer('mobile-call-rate-limit', 'SUPPORT-CALL-RATE-LIMIT');
        Sanctum::actingAs($customerAccount, ['customer:portal']);

        $ticket = $this->postJson('/api/mobile/v1/support/tickets', [
            'subject' => 'Rate limit separation',
            'message' => 'Polling must not consume the support-call limit.',
        ])->assertCreated()->json('data');

        for ($i = 0; $i < 6; $i++) {
            Sanctum::actingAs($customerAccount, ['customer:portal']);
            $this->getJson('/api/mobile/v1/support/calls/incoming')->assertOk();
        }

        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $this->postJson('/api/mobile/v1/support/calls', ['ticket_id' => $ticket['id']])
            ->assertCreated()
            ->assertJsonPath('data.status', 'ringing');
    }

    public function test_support_calls_cannot_be_accessed_by_unrelated_accounts(): void
    {
        [$customerAccount] = $this->createCustomer('mobile-call-owner', 'SUPPORT-CALL-OWNER');
        [$otherAccount] = $this->createCustomer('mobile-call-visitor', 'SUPPORT-CALL-VISITOR');
        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $ticket = $this
            ->postJson('/api/mobile/v1/support/tickets', [
                'subject' => 'Private call',
                'message' => 'Support only.',
            ])->json('data');

        Sanctum::actingAs($customerAccount, ['customer:portal']);
        $call = $this
            ->postJson('/api/mobile/v1/support/calls', ['ticket_id' => $ticket['id']])
            ->assertCreated()
            ->json('data');

        Sanctum::actingAs($otherAccount, ['customer:portal']);
        $this->getJson('/api/mobile/v1/support/calls/'.$call['id'])
            ->assertNotFound();
    }

    public function test_support_staff_session_can_authorize_private_ticket_channel(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole(Role::findOrCreate('Support', 'web'));
        $ticket = SupportTicket::query()->create([
            'ticket_no' => 'TKT-STAFF-CHANNEL',
            'customer_unique_id' => 'SUPPORT-STAFF-CHANNEL-CID',
            'subject' => 'Private channel test',
            'description' => 'Support staff should receive ticket updates.',
            'priority' => 'normal',
            'status' => 'open',
            'ticket_type' => 'complain',
        ]);

        config()->set('broadcasting.default', 'reverb');
        config()->set('broadcasting.connections.reverb.key', 'xlink-test-key');
        config()->set('broadcasting.connections.reverb.secret', 'xlink-test-secret');
        config()->set('broadcasting.connections.reverb.app_id', 'xlink-test-app');
        config()->set('broadcasting.connections.reverb.options.host', '127.0.0.1');
        config()->set('broadcasting.connections.reverb.options.port', 8080);
        config()->set('broadcasting.connections.reverb.options.scheme', 'http');
        config()->set('broadcasting.connections.reverb.options.useTLS', false);
        require base_path('routes/channels.php');

        $response = $this->actingAs($staff, 'web')
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-support-ticket.'.$ticket->id,
            ]);
        $response->assertOk()
            ->assertJsonStructure(['auth']);
    }

    public function test_customer_cannot_authorize_private_channel_for_another_customer_ticket(): void
    {
        [$ownerAccount] = $this->createCustomer('mobile-private-channel-owner', 'PRIVATE-CHANNEL-OWNER');
        [$otherAccount] = $this->createCustomer('mobile-private-channel-other', 'PRIVATE-CHANNEL-OTHER');
        $ticket = SupportTicket::query()->create([
            'ticket_no' => 'TKT-PRIVATE-CHANNEL-OWNER',
            'customer_unique_id' => 'PRIVATE-CHANNEL-OWNER',
            'subject' => 'Owner-only support ticket',
            'description' => 'Only the owner should receive realtime updates.',
            'priority' => 'normal',
            'status' => 'open',
            'ticket_type' => 'complain',
        ]);

        config()->set('broadcasting.default', 'reverb');
        config()->set('broadcasting.connections.reverb.key', 'xlink-test-key');
        config()->set('broadcasting.connections.reverb.secret', 'xlink-test-secret');
        config()->set('broadcasting.connections.reverb.app_id', 'xlink-test-app');
        config()->set('broadcasting.connections.reverb.options.host', '127.0.0.1');
        config()->set('broadcasting.connections.reverb.options.port', 8080);
        config()->set('broadcasting.connections.reverb.options.scheme', 'http');
        config()->set('broadcasting.connections.reverb.options.useTLS', false);
        require base_path('routes/channels.php');

        Sanctum::actingAs($otherAccount, ['customer:portal']);
        $this->postJson('/api/mobile/v1/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-support-ticket.'.$ticket->id,
        ])->assertForbidden();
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
