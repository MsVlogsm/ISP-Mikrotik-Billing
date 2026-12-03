<?php

namespace Tests\Feature;

use App\Filament\Pages\SupportTickets as PortalSupportTickets;
use App\Livewire\Admin\ManageTickets;
use App\Models\CustomersInfo;
use App\Models\PPPSecrets;
use App\Models\SupportTicket;
use App\Models\SupportTicketRating;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

class SupportTicketSatisfactionTest extends TestCase
{
    use RefreshDatabase;

    private function customerWithPortalUser(string $cid): array
    {
        $pppUser = PPPSecrets::create([
            'username' => 'portal-'.$cid,
            'service' => 'pppoe',
            'status' => 'active',
        ]);

        $customer = CustomersInfo::create([
            'customer_unique_id' => $cid,
            'customer_name' => 'Customer '.$cid,
            'ppp_user_id' => $pppUser->id,
            'status' => 'active',
        ]);

        return [$customer, $pppUser];
    }

    public function test_customer_can_rate_a_closed_ticket_once(): void
    {
        [$customer, $pppUser] = $this->customerWithPortalUser('CID-RATE-001');
        $ticket = SupportTicket::create([
            'ticket_no' => 'TKT-RATE001',
            'customer_unique_id' => $customer->customer_unique_id,
            'ppp_username' => $pppUser->username,
            'subject' => 'Resolved connection issue',
            'description' => 'The connection issue has been resolved.',
            'priority' => 'medium',
            'status' => 'closed',
        ]);

        Auth::guard('ppp')->login($pppUser);

        Livewire::test(PortalSupportTickets::class)
            ->call('openTicketRating', $ticket->id)
            ->set('ticketRating', 4)
            ->set('ticketFeedback', 'Support replied promptly.')
            ->call('submitTicketRating')
            ->assertHasNoErrors()
            ->assertDispatched('notify');

        $this->assertDatabaseHas('support_ticket_ratings', [
            'ticket_id' => $ticket->id,
            'customer_unique_id' => $customer->customer_unique_id,
            'rating' => 4,
            'feedback' => 'Support replied promptly.',
        ]);

        $component = Livewire::test(PortalSupportTickets::class)
            ->set('ratingTicketId', $ticket->id)
            ->set('ticketRating', 1)
            ->set('ticketFeedback', 'Duplicate attempt.')
            ->call('submitTicketRating');

        $component->assertHasNoErrors();
        $this->assertSame(1, SupportTicketRating::where('ticket_id', $ticket->id)->count());
        $this->assertDatabaseHas('support_ticket_ratings', [
            'ticket_id' => $ticket->id,
            'rating' => 4,
            'feedback' => 'Support replied promptly.',
        ]);
    }

    public function test_customer_cannot_rate_a_ticket_owned_by_another_customer(): void
    {
        [, $pppUser] = $this->customerWithPortalUser('CID-RATE-OWNER');
        [$otherCustomer] = $this->customerWithPortalUser('CID-RATE-OTHER');
        $ticket = SupportTicket::create([
            'ticket_no' => 'TKT-RATE002',
            'customer_unique_id' => $otherCustomer->customer_unique_id,
            'subject' => 'Other customer ticket',
            'description' => 'This ticket belongs to another customer.',
            'priority' => 'low',
            'status' => 'closed',
        ]);

        Auth::guard('ppp')->login($pppUser);

        Livewire::test(PortalSupportTickets::class)
            ->call('openTicketRating', $ticket->id)
            ->assertStatus(404);

        $this->assertDatabaseCount('support_ticket_ratings', 0);
    }

    public function test_admin_can_view_ticket_satisfaction_ratings(): void
    {
        $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole($role);

        [$customer, $pppUser] = $this->customerWithPortalUser('CID-RATE-ADMIN');
        $ticket = SupportTicket::create([
            'ticket_no' => 'TKT-RATE004',
            'customer_unique_id' => $customer->customer_unique_id,
            'ppp_username' => $pppUser->username,
            'subject' => 'Support ticket with rating',
            'description' => 'A closed support ticket with customer feedback.',
            'priority' => 'medium',
            'status' => 'closed',
        ]);
        SupportTicketRating::create([
            'ticket_id' => $ticket->id,
            'customer_unique_id' => $customer->customer_unique_id,
            'rating' => 4,
            'feedback' => 'Support replied promptly.',
            'rated_at' => now(),
        ]);

        Livewire::actingAs($admin)
            ->test(ManageTickets::class)
            ->assertSee('Ticket Satisfaction Rating')
            ->assertSee('4/5')
            ->call('showReplyModal', $ticket->id)
            ->assertSee('Support replied promptly.');
    }

    public function test_customer_cannot_rate_a_ticket_before_it_is_resolved_or_closed(): void
    {
        [$customer, $pppUser] = $this->customerWithPortalUser('CID-RATE-OPEN');
        $ticket = SupportTicket::create([
            'ticket_no' => 'TKT-RATE003',
            'customer_unique_id' => $customer->customer_unique_id,
            'ppp_username' => $pppUser->username,
            'subject' => 'Still open',
            'description' => 'This ticket is still open.',
            'priority' => 'low',
            'status' => 'open',
        ]);

        Auth::guard('ppp')->login($pppUser);

        Livewire::test(PortalSupportTickets::class)
            ->call('openTicketRating', $ticket->id)
            ->assertStatus(403);

        $this->assertDatabaseCount('support_ticket_ratings', 0);
    }
}
