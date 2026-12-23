<?php

namespace Tests\Feature;

use App\Livewire\EmployeeTaskBoard;
use App\Livewire\NetworkAutomationPolicySettings;
use App\Livewire\SupportChatWorkspace;
use App\Models\EmployeeTask;
use App\Models\BillingInfo;
use App\Models\NetworkReminderLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Client\Request as HttpRequest;
use App\Models\PushNotificationToken;
use App\Models\CustomersInfo;
use App\Models\PPPSecrets;
use App\Models\SupportTicketMessage;
use App\Models\SupportTicket;
use App\Models\SupportChatAutomation;
use App\Models\User;
use App\Services\NetworkAutomationPolicy;
use App\Services\NetworkReminderService;
use App\Services\FcmPushService;
use App\Services\SupportChatAutomationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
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
            ->set('reminder_email', true)
            ->set('reminder_push', true)
            ->set('reminder_voice', true)
            ->set('reminder_days_before', 4)
            ->set('secondary_reminder_enabled', true)
            ->set('secondary_reminder_days_before', 1)
            ->set('include_payment_link', true)
            ->set('payment_link_hours', 72)
            ->set('suspension_timing', 'fixed_hour')
            ->set('fixed_suspend_time', '21:30')
            ->call('save')
            ->assertHasNoErrors();

        $saved = NetworkAutomationPolicy::current();

        $this->assertFalse($saved['enabled']);
        $this->assertTrue($saved['reminders_enabled']);
        $this->assertFalse($saved['reminder_sms']);
        $this->assertTrue($saved['reminder_email']);
        $this->assertTrue($saved['reminder_push']);
        $this->assertTrue($saved['reminder_voice']);
        $this->assertSame(4, $saved['reminder_days_before']);
        $this->assertTrue($saved['secondary_reminder_enabled']);
        $this->assertSame(1, $saved['secondary_reminder_days_before']);
        $this->assertTrue($saved['include_payment_link']);
        $this->assertSame(72, $saved['payment_link_hours']);
        $this->assertSame('fixed_hour', $saved['suspension_timing']);
        $this->assertSame('21:30', $saved['fixed_suspend_time']);
        $this->assertDatabaseHas('main_site_data', [
            'type' => NetworkAutomationPolicy::SETTING_KEY,
        ]);
    }

    public function test_ticket_created_automation_is_sent_once_per_ticket(): void
    {
        $ticket = SupportTicket::query()->create([
            'ticket_no' => 'TKT-AUTO-001',
            'customer_unique_id' => 'CUS-AUTO-001',
            'subject' => 'No internet',
            'description' => 'Customer reports no internet.',
            'priority' => 'normal',
            'status' => 'new',
            'ticket_type' => 'complain',
        ]);
        SupportChatAutomation::query()->create([
            'name' => 'Ticket acknowledgement',
            'trigger_type' => 'ticket_created',
            'response_text' => 'We received your complaint and support will review it.',
            'priority' => 10,
            'active' => true,
        ]);

        $service = app(SupportChatAutomationService::class);

        $this->assertSame(1, $service->ticketCreated($ticket));
        $this->assertSame(0, $service->ticketCreated($ticket));
        $this->assertDatabaseCount('support_chat_automation_runs', 1);
        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->id,
            'sender_type' => 'system',
            'message' => 'We received your complaint and support will review it.',
        ]);
    }

    public function test_first_customer_message_and_keyword_automations_are_idempotent(): void
    {
        $ticket = SupportTicket::query()->create([
            'ticket_no' => 'TKT-AUTO-002',
            'customer_unique_id' => 'CUS-AUTO-002',
            'subject' => 'Payment issue',
            'description' => 'Customer asks about payment.',
            'priority' => 'normal',
            'status' => 'open',
            'ticket_type' => 'complain',
        ]);
        SupportChatAutomation::query()->create([
            'name' => 'First message acknowledgement',
            'trigger_type' => 'first_customer_message',
            'response_text' => 'Thanks for contacting X-Link Support.',
            'priority' => 10,
            'active' => true,
        ]);
        SupportChatAutomation::query()->create([
            'name' => 'Payment keyword help',
            'trigger_type' => 'keyword',
            'keyword' => 'payment',
            'response_text' => 'You can review your payment history in the customer portal.',
            'priority' => 20,
            'active' => true,
        ]);
        $message = SupportTicketMessage::query()->create([
            'support_ticket_id' => $ticket->id,
            'sender_type' => 'customer',
            'sender_id' => 77,
            'message' => 'I need help with my payment.',
        ]);

        $service = app(SupportChatAutomationService::class);

        $this->assertSame(2, $service->customerMessage($ticket, $message));
        $this->assertSame(0, $service->customerMessage($ticket, $message));
        $this->assertSame(2, SupportTicketMessage::query()->where('support_ticket_id', $ticket->id)->where('sender_type', 'system')->count());
        $this->assertDatabaseCount('support_chat_automation_runs', 2);
    }

    public function test_support_chat_typing_state_is_saved_and_cleared(): void
    {
        $staff = $this->userWithRole('Super Admin');
        $ticket = SupportTicket::query()->create([
            'ticket_no' => 'TKT-TYPE-001',
            'customer_unique_id' => 'CUS-TYPE-001',
            'subject' => 'Typing indicator test',
            'description' => 'Typing state.',
            'priority' => 'normal',
            'status' => 'open',
            'ticket_type' => 'complain',
        ]);
        $this->actingAs($staff);

        Livewire::test(SupportChatWorkspace::class)
            ->call('selectTicket', $ticket->id)
            ->assertDispatched('support-ticket-selected', ticketId: $ticket->id)
            ->call('setTyping', true)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('support_chat_typing_states', [
            'support_ticket_id' => $ticket->id,
            'user_type' => 'staff',
            'user_id' => $staff->id,
            'is_typing' => true,
        ]);

        Livewire::test(SupportChatWorkspace::class)
            ->call('selectTicket', $ticket->id)
            ->call('setTyping', false)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('support_chat_typing_states', [
            'support_ticket_id' => $ticket->id,
            'user_type' => 'staff',
            'user_id' => $staff->id,
            'is_typing' => false,
        ]);
    }

    public function test_fcm_sends_to_encrypted_registered_device_token(): void
    {
        $recipient = PPPSecrets::query()->create([
            'username' => 'fcm-encrypted-token-customer',
            'password' => 'portal-password',
        ]);
        $deviceToken = str_repeat('fcm-device-token-', 4);
        PushNotificationToken::query()->create([
            'tokenable_type' => $recipient->getMorphClass(),
            'tokenable_id' => $recipient->getKey(),
            'token' => Crypt::encryptString($deviceToken),
            'token_hash' => hash('sha256', $deviceToken),
            'platform' => 'android',
            'active' => true,
            'last_seen_at' => now(),
        ]);

        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $this->assertNotFalse($key);
        $privateKey = '';
        $this->assertTrue(openssl_pkey_export($key, $privateKey));

        config()->set('services.firebase.project_id', 'xlink-test-project');
        config()->set('services.firebase.client_email', 'xlink-fcm-test@example.iam.gserviceaccount.com');
        config()->set('services.firebase.private_key', $privateKey);
        Cache::flush();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'xlink-fcm-test-access-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ], 200),
            'https://fcm.googleapis.com/v1/projects/xlink-test-project/messages:send' => Http::response([
                'name' => 'projects/xlink-test-project/messages/123',
            ], 200),
        ]);

        $result = app(FcmPushService::class)->sendTo(
            $recipient,
            'X-Link Billing Reminder',
            'Your internet bill is due.',
            ['type' => 'payment_reminder']
        );

        $this->assertTrue($result['ok']);
        $this->assertSame('sent', $result['status']);
        Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/messages:send')
            && data_get($request->data(), 'message.token') === $deviceToken
            && $request->header('Authorization') === ['Bearer xlink-fcm-test-access-token']);
        $this->assertDatabaseHas('push_notification_tokens', [
            'token_hash' => hash('sha256', $deviceToken),
            'active' => true,
        ]);
    }

    public function test_fcm_push_reports_not_configured_without_firebase_credentials(): void
    {
        config()->set('services.firebase.project_id', null);
        config()->set('services.firebase.client_email', null);
        config()->set('services.firebase.private_key', null);

        $result = app(FcmPushService::class)->sendTo(new User(), 'Reminder', 'A bill is due.');

        $this->assertFalse($result['ok']);
        $this->assertSame('not_configured', $result['status']);
    }

    public function test_auto_suspend_second_reminder_must_be_closer_to_expiry(): void
    {
        $admin = $this->userWithRole('Super Admin');
        $this->actingAs($admin);

        Livewire::test(NetworkAutomationPolicySettings::class)
            ->set('reminder_days_before', 1)
            ->set('secondary_reminder_enabled', true)
            ->set('secondary_reminder_days_before', 2)
            ->call('save')
            ->assertHasErrors(['secondary_reminder_days_before']);
    }

    public function test_primary_and_second_email_reminders_send_once_with_signed_payment_link(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09 10:00:00', 'Asia/Dhaka'));
        $pppUser = PPPSecrets::query()->create([
            'username' => 'reminder-email-customer',
            'password' => 'portal-password',
        ]);
        $customer = CustomersInfo::query()->create([
            'customer_unique_id' => 'REMINDER-EMAIL-001',
            'customer_name' => 'Reminder Email Customer',
            'email' => 'reminder-customer@example.com',
            'mobile' => '01812345678',
            'status' => 'active',
            'ppp_user_id' => $pppUser->id,
            'disable_count' => 0,
        ]);
        BillingInfo::query()->create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'postpaid',
            'monthly_rent' => 100,
            'additional_charge' => 0,
            'vat' => 0,
            'total_amount' => 250,
            'due_amount' => 250,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => now()->addDays(2)->toDateString(),
            'auto_disable_month' => 1,
        ]);

        NetworkAutomationPolicy::save([
            ...NetworkAutomationPolicy::defaults(),
            'reminders_enabled' => true,
            'reminder_sms' => false,
            'reminder_email' => true,
            'reminder_push' => false,
            'reminder_voice' => false,
            'reminder_days_before' => 2,
            'secondary_reminder_enabled' => true,
            'secondary_reminder_days_before' => 1,
            'include_payment_link' => true,
            'payment_link_hours' => 24,
        ]);

        $messages = [];
        Mail::shouldReceive('raw')
            ->twice()
            ->withArgs(function (string $message, $callback) use (&$messages): bool {
                $messages[] = $message;
                return true;
            })
            ->andReturnNull();

        $service = app(NetworkReminderService::class);
        $firstRun = $service->run();
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00', 'Asia/Dhaka'));
        $secondRun = $service->run();
        $thirdRun = $service->run();

        $this->assertSame(1, $firstRun['processed']);
        $this->assertSame(1, $secondRun['processed']);
        $this->assertSame(1, $thirdRun['processed']);
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('/billing/reminder-payment/'.$customer->id, $messages[0]);
        $this->assertStringContainsString('signature=', $messages[0].$messages[1]);
        $this->assertDatabaseCount('network_reminder_logs', 2);
        $this->assertDatabaseHas('network_reminder_logs', [
            'customer_code' => $customer->customer_unique_id,
            'reminder_stage' => 'primary',
            'channel' => 'email',
            'status' => 'sent',
        ]);
        $this->assertDatabaseHas('network_reminder_logs', [
            'customer_code' => $customer->customer_unique_id,
            'reminder_stage' => 'secondary',
            'channel' => 'email',
            'status' => 'sent',
        ]);
    }

    public function test_unconfigured_push_and_voice_reminders_are_logged_as_skipped_not_sent(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09 10:00:00', 'Asia/Dhaka'));
        $pppUser = PPPSecrets::query()->create([
            'username' => 'reminder-push-customer',
            'password' => 'portal-password',
        ]);
        $customer = CustomersInfo::query()->create([
            'customer_unique_id' => 'REMINDER-PUSH-001',
            'customer_name' => 'Reminder Push Customer',
            'email' => 'push-customer@example.com',
            'mobile' => '01812345678',
            'status' => 'active',
            'ppp_user_id' => $pppUser->id,
            'disable_count' => 0,
        ]);
        BillingInfo::query()->create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'postpaid',
            'monthly_rent' => 100,
            'additional_charge' => 0,
            'vat' => 0,
            'total_amount' => 250,
            'due_amount' => 250,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => now()->addDays(2)->toDateString(),
            'auto_disable_month' => 1,
        ]);

        NetworkAutomationPolicy::save([
            ...NetworkAutomationPolicy::defaults(),
            'reminders_enabled' => true,
            'reminder_sms' => false,
            'reminder_email' => false,
            'reminder_push' => true,
            'reminder_voice' => true,
            'reminder_days_before' => 2,
        ]);

        config()->set('services.firebase.project_id', null);
        config()->set('services.firebase.client_email', null);
        config()->set('services.firebase.private_key', null);
        \App\Models\MainSiteData::setValue('due_call_enabled', '0');

        app(NetworkReminderService::class)->run();

        $this->assertDatabaseHas('network_reminder_logs', [
            'customer_code' => $customer->customer_unique_id,
            'channel' => 'push',
            'status' => 'skipped',
            'error_message' => 'Firebase service-account settings are not configured.',
        ]);
        $this->assertDatabaseHas('network_reminder_logs', [
            'customer_code' => $customer->customer_unique_id,
            'channel' => 'voice',
            'status' => 'skipped',
            'error_message' => 'Voice reminder provider is disabled.',
        ]);
        $this->assertSame(0, NetworkReminderLog::query()
            ->where('customer_code', $customer->customer_unique_id)
            ->whereIn('status', ['sent', 'submitted'])
            ->count());
    }

    public function test_signed_payment_reminder_link_displays_balance_without_exposing_admin_shell(): void
    {
        $customer = CustomersInfo::query()->create([
            'customer_unique_id' => 'REMINDER-LINK-001',
            'customer_name' => 'Signed Link Customer',
            'status' => 'active',
            'disable_count' => 0,
        ]);
        BillingInfo::query()->create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'postpaid',
            'monthly_rent' => 500,
            'total_amount' => 750,
            'due_amount' => 750,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => now()->addDays(2)->toDateString(),
            'auto_disable_month' => 1,
        ]);

        $url = URL::temporarySignedRoute(
            'billing.reminder-payment',
            now()->addHour(),
            ['customer' => $customer->id]
        );

        $this->get($url)
            ->assertOk()
            ->assertSee('Signed Link Customer')
            ->assertSee('750.00')
            ->assertSee('Sign in to pay securely')
            ->assertDontSee('navbar-vertical');
    }

    public function test_expired_signed_payment_reminder_link_is_rejected(): void
    {
        $customer = CustomersInfo::query()->create([
            'customer_unique_id' => 'REMINDER-LINK-002',
            'customer_name' => 'Expired Link Customer',
            'status' => 'active',
            'disable_count' => 0,
        ]);
        BillingInfo::query()->create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'postpaid',
            'monthly_rent' => 500,
            'total_amount' => 750,
            'due_amount' => 750,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => now()->addDays(2)->toDateString(),
            'auto_disable_month' => 1,
        ]);

        $url = URL::temporarySignedRoute(
            'billing.reminder-payment',
            now()->subMinute(),
            ['customer' => $customer->id]
        );

        $this->get($url)->assertForbidden();
    }

    public function test_auto_suspend_policy_rejects_unauthorized_staff(): void
    {
        $support = $this->userWithRole('Support');
        $this->actingAs($support);

        Livewire::test(NetworkAutomationPolicySettings::class)
            ->assertForbidden();
    }
}
