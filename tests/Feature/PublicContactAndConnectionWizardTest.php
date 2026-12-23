<?php

namespace Tests\Feature;

use App\Livewire\CommentSubmit;
use App\Models\CommentList;
use App\Models\SalesQuery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PublicContactAndConnectionWizardTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_contact_hub_validates_contact_details_before_advancing(): void
    {
        Livewire::test(CommentSubmit::class)
            ->call('nextStep')
            ->assertSet('step', 1)
            ->assertHasErrors(['name', 'mobile', 'email']);
    }

    public function test_contact_hub_can_move_forward_and_back(): void
    {
        Livewire::test(CommentSubmit::class)
            ->set('name', 'Website Visitor')
            ->set('email', 'visitor@example.com')
            ->call('nextStep')
            ->assertHasNoErrors()
            ->assertSet('step', 2)
            ->call('previousStep')
            ->assertSet('step', 1);
    }

    public function test_contact_hub_saves_to_the_existing_contact_inquiry_table(): void
    {
        $component = Livewire::test(CommentSubmit::class)
            ->set('name', 'Website Visitor')
            ->set('mobile', '01700000000')
            ->call('nextStep');

        $captcha = (int) $component->instance()->num1 + (int) $component->instance()->num2;

        $component
            ->set('comment', 'Please contact me about your internet service.')
            ->set('captcha', $captcha)
            ->call('submitComment')
            ->assertHasNoErrors()
            ->assertSet('step', 1);

        $this->assertDatabaseHas('comment_lists', [
            'name' => 'Website Visitor',
            'phone' => '01700000000',
            'comment' => 'Please contact me about your internet service.',
            'status' => 'new',
        ]);
    }

    public function test_public_connection_request_is_saved_to_the_sales_query_crm(): void
    {
        $response = $this->post(route('connection-requests.store'), [
            'prospect_name' => 'Public Prospect',
            'mobile1' => '01700000000',
            'email' => 'prospect@example.com',
            'connection_type' => 'Home (PPPoE)',
            'district' => 'Dhaka',
            'thana' => 'Mirpur',
            'area_id' => 'North Zone',
            'area_text' => 'Main Road',
            'remarks' => 'Please check availability.',
        ]);

        $response->assertRedirect(route('welcome').'#connection-request');

        $this->assertDatabaseHas('sales_queries', [
            'prospect_name' => 'Public Prospect',
            'mobile1' => '01700000000',
            'lead_source' => 'Company Website',
            'priority' => 'medium',
            'status' => 'new',
            'remarks' => 'Please check availability.',
        ]);
        $this->assertGuest();
    }

    public function test_public_connection_request_validates_required_fields(): void
    {
        $response = $this->from(route('welcome'))->post(route('connection-requests.store'), []);

        $response->assertRedirect(route('welcome'));
        $response->assertSessionHasErrors(['prospect_name', 'mobile1', 'connection_type']);
    }

    public function test_super_admin_can_review_and_update_public_contact_inquiries(): void
    {
        $inquiry = CommentList::create([
            'name' => 'Public Visitor',
            'phone' => '01700000000',
            'email' => 'visitor@example.com',
            'comment' => 'Need a new broadband connection.',
            'ip_address' => '127.0.0.1',
        ]);

        $user = $this->superAdmin();

        $this->actingAs($user)
            ->get('/support-center/contact-inquiries')
            ->assertOk()
            ->assertSee('Public Visitor')
            ->assertSee('Need a new broadband connection.');

        $this->actingAs($user)
            ->put(route('support-center.contact-inquiries.update', $inquiry), [
                'status' => 'in_progress',
                'admin_notes' => 'Contacted the customer.',
            ])
            ->assertSessionHas('support_message');

        $this->assertDatabaseHas('comment_lists', [
            'id' => $inquiry->id,
            'status' => 'in_progress',
            'admin_notes' => 'Contacted the customer.',
        ]);
    }

    public function test_contact_inquiry_crm_requires_support_access(): void
    {
        $response = $this->get('/support-center/contact-inquiries');

        $response->assertStatus(302);
        $this->assertStringContainsString('/login', $response->headers->get('Location'));
    }
}
