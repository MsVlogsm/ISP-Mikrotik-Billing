<?php

namespace Tests\Feature;

use App\Livewire\PaymentCollection;
use App\Models\BillingInfo;
use App\Models\CustomersInfo;
use App\Models\Reseller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PaymentCollectionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-03 10:00:00', 'Asia/Dhaka'));
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole(Role::findOrCreate('Super Admin', 'web'));
        $this->actingAs($admin);
        Event::fake();
    }

    public function test_postpaid_new_expiry_tracks_the_selected_collection_datetime(): void
    {
        $customer = CustomersInfo::create([
            'customer_unique_id' => 'PAY-COLLECTION-DATE-001',
            'customer_name' => 'Collection Date Test',
            'connection_date' => '2026-10-03',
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
            'auto_disable_date' => '2026-11-03',
            'auto_disable_month' => 0,
        ]);

        Livewire::test(PaymentCollection::class)
            ->call('selectCustomer', encrypt($customer->customer_unique_id))
            ->set('paid_amount', 500)
            ->set('collection_date', '2026-11-23T14:30')
            ->assertSet('expire_date', '2026-12-23')
            ->set('collection_date', '2026-11-25T09:15')
            ->assertSet('expire_date', '2026-12-25');
    }

    public function test_prepaid_expiry_uses_collection_date_and_saves_manual_override(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30 10:00:00', 'Asia/Dhaka'));
        $customer = CustomersInfo::create([
            'customer_unique_id' => 'PAY-COLLECTION-PREPAID-DATE-001',
            'customer_name' => 'Prepaid Collection Date Test',
            'connection_date' => '2026-10-03',
            'status' => 'active',
            'disable_count' => 0,
        ]);

        BillingInfo::create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
            'monthly_rent' => 500,
            'total_amount' => 500,
            'due_amount' => 500,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => '2026-11-03',
            'auto_disable_month' => 0,
        ]);

        Livewire::test(PaymentCollection::class)
            ->call('selectCustomer', encrypt($customer->customer_unique_id))
            ->set('paid_amount', 500)
            ->set('collection_date', '2026-11-23T14:30')
            ->assertSet('expire_date', '2026-12-23')
            ->set('expire_date', '2026-12-30')
            ->set('payment_method', 'cash')
            ->set('send_sms', false)
            ->call('savePayment')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'paid_amount' => 500,
            'due_amount' => 0,
            'auto_disable_date' => '2026-12-30',
        ]);
    }

    public function test_prepaid_payment_does_not_add_a_second_cycle_when_it_clears_current_due(): void
    {
        $customer = CustomersInfo::create([
            'customer_unique_id' => 'PAY-COLLECTION-PREPAID-FUTURE-001',
            'customer_name' => 'Prepaid Future Expiry Test',
            'connection_date' => '2026-09-25',
            'status' => 'active',
            'disable_count' => 0,
        ]);

        BillingInfo::create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
            'monthly_rent' => 500,
            'total_amount' => 500,
            'due_amount' => 500,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => '2026-12-25',
            'auto_disable_month' => 0,
        ]);

        Livewire::test(PaymentCollection::class)
            ->call('selectCustomer', encrypt($customer->customer_unique_id))
            ->set('paid_amount', 500)
            ->set('collection_date', '2026-11-25T14:30')
            ->assertSet('expire_date', '2026-12-25');
    }

    public function test_prepaid_payment_uses_collection_date_when_connection_day_differs(): void
    {
        $customer = CustomersInfo::create([
            'customer_unique_id' => 'PAY-COLLECTION-PREPAID-ANCHOR-001',
            'customer_name' => 'Prepaid Connection Anchor Test',
            'connection_date' => '2026-09-23',
            'status' => 'active',
            'disable_count' => 0,
        ]);

        BillingInfo::create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
            'monthly_rent' => 500,
            'total_amount' => 500,
            'due_amount' => 500,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => '2026-11-23',
            'auto_disable_month' => 0,
        ]);

        Livewire::test(PaymentCollection::class)
            ->call('selectCustomer', encrypt($customer->customer_unique_id))
            ->set('paid_amount', 500)
            ->set('collection_date', '2026-11-25T14:30')
            ->assertSet('expire_date', '2026-12-25');
    }

    public function test_prepaid_fixed_30_day_mode_uses_exact_days_from_collection_date(): void
    {
        $this->travelTo(Carbon::parse('2027-01-01 10:00:00', 'Asia/Dhaka'));
        $customer = CustomersInfo::create([
            'customer_unique_id' => 'PAY-COLLECTION-PREPAID-FIXED-30-001',
            'customer_name' => 'Prepaid Fixed 30 Day Test',
            'connection_date' => '2026-09-03',
            'status' => 'active',
            'disable_count' => 0,
        ]);

        BillingInfo::create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
            'monthly_rent' => 500,
            'total_amount' => 500,
            'due_amount' => 500,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => '2026-10-03',
            'auto_disable_month' => 0,
        ]);

        Livewire::test(PaymentCollection::class)
            ->call('selectCustomer', encrypt($customer->customer_unique_id))
            ->set('paid_amount', 500)
            ->set('collection_date', '2026-12-31T09:30')
            ->set('expiry_mode', 'fixed_30_days')
            ->assertSet('expire_date', '2027-01-30')
            ->set('payment_method', 'cash')
            ->set('send_sms', false)
            ->call('savePayment')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'paid_amount' => 500,
            'due_amount' => 0,
            'auto_disable_date' => '2027-01-30',
        ]);
    }

    public function test_prepaid_manual_expiry_must_be_after_collection_date(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30 10:00:00', 'Asia/Dhaka'));
        $customer = CustomersInfo::create([
            'customer_unique_id' => 'PAY-COLLECTION-PREPAID-MANUAL-INVALID-001',
            'customer_name' => 'Prepaid Invalid Manual Expiry Test',
            'connection_date' => '2026-10-03',
            'status' => 'active',
            'disable_count' => 0,
        ]);

        BillingInfo::create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
            'monthly_rent' => 500,
            'total_amount' => 500,
            'due_amount' => 500,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => '2026-11-03',
            'auto_disable_month' => 0,
        ]);

        Livewire::test(PaymentCollection::class)
            ->call('selectCustomer', encrypt($customer->customer_unique_id))
            ->set('paid_amount', 500)
            ->set('collection_date', '2026-11-23T14:30')
            ->set('expiry_mode', 'manual')
            ->set('expire_date', '2026-11-23')
            ->set('payment_method', 'cash')
            ->set('send_sms', false)
            ->call('savePayment')
            ->assertHasErrors('expire_date');

        $this->assertDatabaseMissing('collection_summaries', [
            'customer_collection_unique_id' => $customer->customer_unique_id,
        ]);
    }

    public function test_prepaid_receipt_extends_expiry_and_same_day_retry_does_not_record_twice(): void
    {
        $customer = CustomersInfo::create([
            'customer_unique_id' => 'PAY-CYCLE-001',
            'customer_name' => 'Payment Cycle Test',
            'connection_date' => '2026-10-03',
            'status' => 'active',
            'disable_count' => 0,
        ]);

        BillingInfo::create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
            'monthly_rent' => 500,
            'total_amount' => 500,
            'due_amount' => 500,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => '2026-11-03',
            'auto_disable_month' => 0,
        ]);

        $component = Livewire::test(PaymentCollection::class)
            ->call('selectCustomer', encrypt($customer->customer_unique_id))
            ->set('paid_amount', 500)
            ->set('payment_method', 'cash')
            ->set('collection_date', now()->format('Y-m-d\\TH:i'))
            ->set('send_sms', false)
            ->call('calculatePayment')
            ->assertSet('expire_date', '2026-12-03')
            ->call('savePayment')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'paid_amount' => 500,
            'due_amount' => 0,
            'auto_disable_date' => '2026-12-03',
        ]);
        $this->assertDatabaseCount('collection_summaries', 1);

        $component
            ->call('selectCustomer', encrypt($customer->customer_unique_id))
            ->set('paid_amount', 500)
            ->set('payment_method', 'cash')
            ->set('collection_date', now()->format('Y-m-d\\TH:i'))
            ->set('send_sms', false)
            ->call('savePayment')
            ->assertHasErrors('payment_details');

        $this->assertDatabaseCount('collection_summaries', 1);
        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'paid_amount' => 500,
            'due_amount' => 0,
            'auto_disable_date' => '2026-12-03',
        ]);
    }

    public function test_mobile_collection_search_load_more_stops_after_last_result(): void
    {
        foreach (range(1, 12) as $number) {
            CustomersInfo::create([
                'customer_unique_id' => sprintf('MOBILE-COLLECTION-%02d', $number),
                'customer_name' => sprintf('Mobile Collection Customer %02d', $number),
                'connection_date' => '2026-11-03',
                'status' => 'active',
                'disable_count' => 0,
            ]);
        }

        $component = Livewire::test(PaymentCollection::class)
            ->set('customer_list', 'MOBILE-COLLECTION');

        $this->assertCount(10, $component->get('customers'));
        $this->assertTrue($component->get('hasMoreCustomers'));

        $component->call('loadMore');

        $this->assertCount(12, $component->get('customers'));
        $this->assertFalse($component->get('hasMoreCustomers'));

        $loadedLimit = $component->get('limit');
        $component->call('loadMore');

        $this->assertSame($loadedLimit, $component->get('limit'));
        $this->assertCount(12, $component->get('customers'));
    }

    public function test_prepaid_partial_payment_uses_prorated_days_from_collection_date(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30 10:00:00', 'Asia/Dhaka'));
        $customer = CustomersInfo::create([
            'customer_unique_id' => 'PAY-COLLECTION-PREPAID-PRORATA-001',
            'customer_name' => 'Prepaid Prorated Collection Test',
            'connection_date' => '2026-10-03',
            'status' => 'active',
            'disable_count' => 0,
        ]);

        BillingInfo::create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
            'monthly_rent' => 500,
            'total_amount' => 500,
            'due_amount' => 500,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => '2026-11-03',
            'auto_disable_month' => 0,
        ]);

        Livewire::test(PaymentCollection::class)
            ->call('selectCustomer', encrypt($customer->customer_unique_id))
            ->set('paid_amount', 250)
            ->set('collection_date', '2026-11-23T14:30')
            ->assertSet('due_amount', 250)
            ->assertSet('expire_date', '2026-12-08')
            ->set('payment_method', 'cash')
            ->set('send_sms', false)
            ->call('savePayment')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'paid_amount' => 250,
            'due_amount' => 250,
            'auto_disable_date' => '2026-12-08',
        ]);
    }

    public function test_prepaid_proration_extends_from_an_existing_future_expiry(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30 10:00:00', 'Asia/Dhaka'));
        $customer = CustomersInfo::create([
            'customer_unique_id' => 'PAY-COLLECTION-PREPAID-PRORATA-FUTURE-001',
            'customer_name' => 'Prepaid Future Proration Test',
            'connection_date' => '2026-10-03',
            'status' => 'active',
            'disable_count' => 0,
        ]);

        BillingInfo::create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
            'monthly_rent' => 500,
            'total_amount' => 500,
            'due_amount' => 500,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => '2026-12-03',
            'auto_disable_month' => 0,
        ]);

        Livewire::test(PaymentCollection::class)
            ->call('selectCustomer', encrypt($customer->customer_unique_id))
            ->set('paid_amount', 250)
            ->set('collection_date', '2026-11-23T14:30')
            ->assertSet('expire_date', '2026-12-18');
    }

    public function test_prepaid_partial_collection_is_recorded_when_reseller_proration_is_disabled(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30 10:00:00', 'Asia/Dhaka'));
        $reseller = Reseller::create([
            'user_id' => auth()->id(),
            'settings' => ['use_prorated_validity' => false],
        ]);
        $customer = CustomersInfo::create([
            'customer_unique_id' => 'PAY-COLLECTION-PREPAID-NO-PRORATA-001',
            'customer_name' => 'Prepaid Non-Prorated Collection Test',
            'connection_date' => '2026-10-03',
            'reseller_id' => $reseller->id,
            'status' => 'active',
            'disable_count' => 0,
        ]);

        BillingInfo::create([
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
            'monthly_rent' => 500,
            'total_amount' => 500,
            'due_amount' => 500,
            'paid_amount' => 0,
            'auto_disable' => true,
            'auto_disable_date' => '2026-11-03',
            'auto_disable_month' => 0,
        ]);

        Livewire::test(PaymentCollection::class)
            ->call('selectCustomer', encrypt($customer->customer_unique_id))
            ->set('paid_amount', 250)
            ->set('collection_date', '2026-11-23T14:30')
            ->assertSet('due_amount', 250)
            ->assertSet('expire_date', '2026-11-03')
            ->set('payment_method', 'cash')
            ->set('send_sms', false)
            ->call('savePayment')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'paid_amount' => 250,
            'due_amount' => 250,
            'auto_disable_date' => '2026-11-03',
        ]);
    }
}
