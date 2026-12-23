<?php

namespace Tests\Feature;

use App\Models\BillingInfo;
use App\Models\CollectionSummary;
use App\Models\CustomerPaymentSubmission;
use App\Models\CustomersInfo;
use App\Models\User;
use App\Models\PPPSecrets;
use App\Filament\Pages\ManualPaymentSubmissions;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ManualPaymentSubmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_submission_stays_pending_without_paid_ledger_or_balance_change(): void
    {
        $pppUser = PPPSecrets::create([
            'username' => 'manual-submission-customer',
            'password' => 'test-password',
        ]);
        $customer = CustomersInfo::create([
            'customer_unique_id' => 'MANUAL-PENDING-001',
            'customer_name' => 'Manual Pending Customer',
            'status' => 'active',
            'ppp_user_id' => $pppUser->id,
            'disable_count' => 0,
        ]);
        BillingInfo::create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'postpaid',
            'monthly_rent' => 500,
            'total_amount' => 500,
            'due_amount' => 500,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => now()->addMonth()->toDateString(),
            'auto_disable_month' => 0,
        ]);

        Filament::setCurrentPanel('portal');
        Auth::guard('ppp')->setUser($pppUser);

        Livewire::test(ManualPaymentSubmissions::class)
            ->set('amount', '500')
            ->set('paymentMethod', 'bank')
            ->set('transactionReference', 'BANK-MANUAL-PENDING-001')
            ->set('paidAt', now()->format('Y-m-d\TH:i'))
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('customer_payment_submissions', [
            'customer_id' => $customer->id,
            'status' => 'pending',
            'transaction_reference' => 'BANK-MANUAL-PENDING-001',
        ]);
        $this->assertDatabaseCount('collection_summaries', 0);
        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'paid_amount' => 0,
            'due_amount' => 500,
        ]);
    }

    public function test_admin_approval_posts_once_and_updates_billing_balance(): void
    {
        $customer = CustomersInfo::create([
            'customer_unique_id' => 'MANUAL-APPROVE-001',
            'customer_name' => 'Manual Approval Customer',
            'status' => 'active',
            'disable_count' => 0,
        ]);
        BillingInfo::create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'postpaid',
            'monthly_rent' => 500,
            'total_amount' => 500,
            'due_amount' => 500,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => now()->addMonth()->toDateString(),
            'auto_disable_month' => 0,
        ]);
        $submission = CustomerPaymentSubmission::create([
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'amount' => 500,
            'transaction_reference' => 'MANUAL-APPROVAL-001',
            'reference_hash' => CustomerPaymentSubmission::referenceHash('cash', 'MANUAL-APPROVAL-001'),
            'paid_at' => now(),
            'status' => 'pending',
        ]);
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole(Role::findOrCreate('Super Admin', 'web'));

        $this->actingAs($admin)
            ->post(route('payment-submissions.approve', $submission), ['review_note' => 'Verified deposit'])
            ->assertSessionHas('payment_submission_message');

        $this->assertDatabaseHas('customer_payment_submissions', ['id' => $submission->id, 'status' => 'approved']);
        $this->assertDatabaseCount('collection_summaries', 1);
        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'paid_amount' => 500,
            'due_amount' => 0,
        ]);

        $this->actingAs($admin)
            ->post(route('payment-submissions.approve', $submission), ['review_note' => 'Retry'])
            ->assertStatus(409);
        $this->assertDatabaseCount('collection_summaries', 1);
    }

    public function test_rejected_submission_does_not_create_an_accounting_collection(): void
    {
        $customer = CustomersInfo::create([
            'customer_unique_id' => 'MANUAL-REJECT-001',
            'customer_name' => 'Manual Reject Customer',
            'status' => 'active',
            'disable_count' => 0,
        ]);
        $submission = CustomerPaymentSubmission::create([
            'customer_id' => $customer->id,
            'payment_method' => 'bank',
            'amount' => 750,
            'paid_at' => now(),
            'status' => 'pending',
        ]);
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole(Role::findOrCreate('Super Admin', 'web'));

        $this->actingAs($admin)
            ->post(route('payment-submissions.reject', $submission), ['review_note' => 'Proof unreadable'])
            ->assertSessionHas('payment_submission_message');

        $this->assertDatabaseHas('customer_payment_submissions', ['id' => $submission->id, 'status' => 'rejected']);
        $this->assertDatabaseCount('collection_summaries', 0);
    }
}
