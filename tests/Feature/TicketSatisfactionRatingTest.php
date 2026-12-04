<?php

namespace Tests\Feature;

use App\Filament\Pages\SupportTickets;
use App\Models\CustomersInfo;
use App\Models\PPPSecrets;
use App\Models\SupportTicket;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

class TicketSatisfactionRatingTest extends TestCase
{
    use RefreshDatabase;

    private function authenticateCustomer(string $customerId): PPPSecrets
    {
        $pppUser = PPPSecrets::create([
            'username' => 'ppp-'.$customerId,
            'password' => 'test-password',
        ]);

        CustomersInfo::create([
            'customer_unique_id' => $customerId,
            'customer_name' => 'Rating Customer',
            'status' => 'active',
            'ppp_user_id' => $pppUser->id,
        ]);

        Filament::setCurrentPanel('portal');
        Auth::guard('ppp')->setUser($pppUser);

        return $pppUser;
    }

    private function createTicket(string $customerId, string $status = 'closed'): SupportTicket
    {
        return SupportTicket::create([
            'ticket_no' => 'TKT-'.strtoupper(substr(md5($customerId.$status), 0, 10)),
            'customer_unique_id' => $customerId,
            'subject' => 'Support ticket rating test',
            'description' => 'Ticket created for satisfaction rating tests.',
            'priority' => 'medium',
            'status' => $status,
        ]);
    }

    public function test_customer_can_rate_their_closed_ticket_once(): void
    {
        $this->authenticateCustomer('CUS-RATING-001');
        $ticket = $this->createTicket('CUS-RATING-001');

        Livewire::test(SupportTickets::class)
            ->call('viewTicket', $ticket->id)
            ->assertSee('Ticket Satisfaction Rating')
            ->set('satisfactionRating', 4)
            ->call('submitSatisfactionRating', $ticket->id)
            ->assertHasNoErrors()
            ->assertSee('4/5');

        $this->assertDatabaseHas('support_tickets', [
            'id' => $ticket->id,
            'satisfaction_rating' => 4,
        ]);
        $this->assertNotNull($ticket->fresh()->satisfaction_rated_at);
    }

    public function test_customer_cannot_rate_another_customers_ticket(): void
    {
        $this->authenticateCustomer('CUS-RATING-OWNER');
        $ticket = $this->createTicket('CUS-RATING-OTHER');

        Livewire::test(SupportTickets::class)
            ->set('satisfactionRating', 5)
            ->call('submitSatisfactionRating', $ticket->id)
            ->assertStatus(403);

        $this->assertNull($ticket->fresh()->satisfaction_rating);
    }

    public function test_customer_cannot_rate_a_ticket_before_it_is_closed(): void
    {
        $this->authenticateCustomer('CUS-RATING-OPEN');
        $ticket = $this->createTicket('CUS-RATING-OPEN', 'open');

        Livewire::test(SupportTickets::class)
            ->set('satisfactionRating', 5)
            ->call('submitSatisfactionRating', $ticket->id)
            ->assertStatus(403);

        $this->assertNull($ticket->fresh()->satisfaction_rating);
    }

    public function test_ticket_rating_must_be_between_one_and_five(): void
    {
        $this->authenticateCustomer('CUS-RATING-RANGE');
        $ticket = $this->createTicket('CUS-RATING-RANGE');

        Livewire::test(SupportTickets::class)
            ->set('satisfactionRating', 6)
            ->call('submitSatisfactionRating', $ticket->id)
            ->assertHasErrors(['satisfactionRating']);

        $this->assertNull($ticket->fresh()->satisfaction_rating);
    }

    public function test_customer_cannot_change_a_submitted_ticket_rating(): void
    {
        $this->authenticateCustomer('CUS-RATING-ONCE');
        $ticket = $this->createTicket('CUS-RATING-ONCE');

        $component = Livewire::test(SupportTickets::class)
            ->set('satisfactionRating', 5)
            ->call('submitSatisfactionRating', $ticket->id)
            ->set('satisfactionRating', 1)
            ->call('submitSatisfactionRating', $ticket->id);

        $this->assertDatabaseHas('support_tickets', [
            'id' => $ticket->id,
            'satisfaction_rating' => 5,
        ]);
    }
}
