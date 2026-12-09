<?php

namespace Tests\Feature;

use App\Livewire\EmployeeTaskBoard;
use App\Livewire\NetworkAutomationPolicySettings;
use App\Livewire\SupportChatWorkspace;
use App\Models\EmployeeTask;
use App\Models\CustomersInfo;
use App\Models\SupportTicketMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\NetworkAutomationPolicy;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OperationsSupportParityTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    public function test_manager_can_assign_task_and_record_status_history(): void
    {
        $manager = $this->userWithRole('Super Admin');
        $employee = $this->userWithRole('Employee');
        $this->actingAs($manager);

        Livewire::test(EmployeeTaskBoard::class)
            ->set('title', 'Inspect customer fibre link')
            ->set('description', 'Check optical power at the customer premises.')
            ->set('assignedTo', (string) $employee->id)
            ->set('priority', 'high')
            ->set('scheduledAt', '')
            ->call('createTask')
            ->assertHasNoErrors();

        $task = EmployeeTask::query()->firstOrFail();

        $this->assertSame('Inspect customer fibre link', $task->title);
        $this->assertSame($employee->id, (int) $task->assigned_to);
        $this->assertSame('assigned', $task->status);
        $this->assertDatabaseHas('employee_task_updates', [
            'employee_task_id' => $task->id,
            'status' => 'assigned',
        ]);

        Livewire::test(EmployeeTaskBoard::class)
            ->call('updateStatus', $task->id, 'working')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('employee_tasks', [
            'id' => $task->id,
            'status' => 'working',
        ]);
        $this->assertDatabaseHas('employee_task_updates', [
            'employee_task_id' => $task->id,
            'status' => 'working',
        ]);
    }

    public function test_assigned_employee_cannot_skip_the_task_status_lifecycle(): void
    {
        $manager = $this->userWithRole('Super Admin');
        $employee = $this->userWithRole('Employee');
        $task = EmployeeTask::query()->create([
            'title' => 'Customer router inspection',
            'assigned_to' => $employee->id,
            'created_by' => $manager->id,
            'priority' => 'normal',
            'status' => 'assigned',
        ]);

        $this->actingAs($employee);

        Livewire::test(EmployeeTaskBoard::class)
            ->call('updateStatus', $task->id, 'reached')
            ->assertForbidden();

        $this->assertDatabaseHas('employee_tasks', [
            'id' => $task->id,
            'status' => 'assigned',
        ]);

        Livewire::test(EmployeeTaskBoard::class)
            ->call('updateStatus', $task->id, 'on_the_way')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('employee_tasks', [
            'id' => $task->id,
            'status' => 'on_the_way',
        ]);
    }

    public function test_support_staff_can_reply_inside_existing_customer_ticket_thread(): void
    {
        $staff = $this->userWithRole('Super Admin');
        $ticket = SupportTicket::query()->create([
            'ticket_no' => 'TKT-CHAT-001',
            'customer_unique_id' => 'CUS-CHAT-001',
            'subject' => 'Internet connection problem',
            'description' => 'The customer reports intermittent internet connectivity.',
            'priority' => 'medium',
            'status' => 'new',
            'ticket_type' => 'complain',
        ]);
        $this->actingAs($staff);

        Livewire::test(SupportChatWorkspace::class)
            ->assertSee('Original Customer Complaint')
            ->assertSee('The customer reports intermittent internet connectivity.')
            ->set('activeTicketId', $ticket->id)
            ->set('reply', 'We have received your report and are checking the connection.')
            ->call('sendReply')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->id,
            'sender_type' => 'staff',
            'sender_id' => $staff->id,
            'message' => 'We have received your report and are checking the connection.',
        ]);
        $this->assertDatabaseHas('support_tickets', [
            'id' => $ticket->id,
            'status' => 'in_progress',
        ]);
    }

    public function test_support_ticket_can_assign_a_field_job_and_link_it_to_the_ticket(): void
    {
        $staff = $this->userWithRole('Super Admin');
        $employee = $this->userWithRole('Employee');
        $ticket = SupportTicket::query()->create([
            'ticket_no' => 'TKT-FIELD-001',
            'customer_unique_id' => 'CUS-FIELD-001',
            'subject' => 'ONU optical power is low',
            'description' => 'Customer reports frequent disconnections.',
            'priority' => 'high',
            'status' => 'open',
            'ticket_type' => 'complain',
        ]);
        $this->actingAs($staff);

        Livewire::test(SupportChatWorkspace::class)
            ->set('activeTicketId', $ticket->id)
            ->set('fieldEmployeeId', (string) $employee->id)
            ->set('fieldPriority', 'urgent')
            ->set('fieldNotes', 'Check ONU RX power and inspect the customer drop cable.')
            ->set('fieldScheduledAt', '')
            ->call('assignFieldJob')
            ->assertHasNoErrors();

        $task = EmployeeTask::query()->where('support_ticket_id', $ticket->id)->firstOrFail();

        $this->assertSame($employee->id, (int) $task->assigned_to);
        $this->assertSame('urgent', $task->priority);
        $this->assertSame('assigned', $task->status);
        $this->assertStringContainsString('TKT-FIELD-001', $task->description);
        $this->assertDatabaseHas('support_tickets', [
            'id' => $ticket->id,
            'assigned_to' => $employee->id,
        ]);
        $this->assertDatabaseHas('employee_task_updates', [
            'employee_task_id' => $task->id,
            'status' => 'assigned',
        ]);
    }

    public function test_new_support_ticket_can_store_multiple_private_attachments(): void
    {
        $admin = $this->userWithRole('Super Admin');
        $customer = CustomersInfo::create([
            'customer_unique_id' => 'CUS-UPLOAD-001',
            'customer_name' => 'Attachment Customer',
            'status' => 'active',
        ]);
        Storage::fake('local');
        $this->actingAs($admin);

        $this->get('/support-center/tickets/create')
            ->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('name="attachments[]"', false)
            ->assertSee('multiple', false);

        $this->post('/support-center/tickets', [
            'customer_unique_id' => $customer->customer_unique_id,
            'ticket_type' => 'complain',
            'priority' => 'high',
            'subject' => 'ONU optical signal problem',
            'description' => 'Customer provided optical readings and a short recording.',
            'attachments' => [
                UploadedFile::fake()->create('optical-report.pdf', 120, 'application/pdf'),
                UploadedFile::fake()->create('customer-recording.mp3', 240, 'audio/mpeg'),
            ],
        ])->assertRedirect(route('support-center.tickets'));

        $ticket = SupportTicket::query()
            ->where('customer_unique_id', $customer->customer_unique_id)
            ->firstOrFail();
        $messages = SupportTicketMessage::query()
            ->where('support_ticket_id', $ticket->id)
            ->get();

        $this->assertCount(2, $messages);
        foreach ($messages as $message) {
            $this->assertNotNull($message->attachment_path);
            Storage::disk('local')->assertExists($message->attachment_path);
        }
    }

    public function test_auto_suspend_policy_defaults_match_the_existing_expiry_day_behavior(): void
    {
        $policy = NetworkAutomationPolicy::current();

        $this->assertTrue($policy['enabled']);
        $this->assertTrue($policy['reminders_enabled']);
        $this->assertTrue($policy['reminder_sms']);
        $this->assertSame(2, $policy['reminder_days_before']);
        $this->assertSame('exact_expiry', $policy['suspension_timing']);

        $this->assertFalse(NetworkAutomationPolicy::isSuspensionDue(
            '2026-12-09',
            $policy,
            Carbon::parse('2026-12-08 23:59:00', 'Asia/Dhaka'),
            'Asia/Dhaka'
        ));
        $this->assertTrue(NetworkAutomationPolicy::isSuspensionDue(
            '2026-12-09',
            $policy,
            Carbon::parse('2026-12-09 00:00:00', 'Asia/Dhaka'),
            'Asia/Dhaka'
        ));
    }

    public function test_fixed_hour_suspension_waits_until_the_configured_time(): void
    {
        $policy = array_replace(NetworkAutomationPolicy::defaults(), [
            'suspension_timing' => 'fixed_hour',
            'fixed_suspend_time' => '20:00',
        ]);

        $this->assertFalse(NetworkAutomationPolicy::isSuspensionDue(
            '2026-12-09',
            $policy,
            Carbon::parse('2026-12-09 19:59:59', 'Asia/Dhaka'),
            'Asia/Dhaka'
        ));
        $this->assertTrue(NetworkAutomationPolicy::isSuspensionDue(
            '2026-12-09',
            $policy,
            Carbon::parse('2026-12-09 20:00:00', 'Asia/Dhaka'),
            'Asia/Dhaka'
        ));
    }

    public function test_admin_can_save_global_auto_suspend_policy(): void
    {
        $admin = $this->userWithRole('Super Admin');
        $this->actingAs($admin);

        Livewire::test(NetworkAutomationPolicySettings::class)
            ->set('enabled', false)
            ->set('reminders_enabled', true)
            ->set('reminder_sms', false)
            ->set('reminder_days_before', 4)
            ->set('suspension_timing', 'fixed_hour')
            ->set('fixed_suspend_time', '21:30')
            ->call('save')
            ->assertHasNoErrors();

        $saved = NetworkAutomationPolicy::current();

        $this->assertFalse($saved['enabled']);
        $this->assertTrue($saved['reminders_enabled']);
        $this->assertFalse($saved['reminder_sms']);
        $this->assertSame(4, $saved['reminder_days_before']);
        $this->assertSame('fixed_hour', $saved['suspension_timing']);
        $this->assertSame('21:30', $saved['fixed_suspend_time']);
        $this->assertDatabaseHas('main_site_data', [
            'type' => NetworkAutomationPolicy::SETTING_KEY,
        ]);
    }

    public function test_auto_suspend_policy_rejects_unauthorized_staff(): void
    {
        $support = $this->userWithRole('Support');
        $this->actingAs($support);

        Livewire::test(NetworkAutomationPolicySettings::class)
            ->assertForbidden();
    }
}
