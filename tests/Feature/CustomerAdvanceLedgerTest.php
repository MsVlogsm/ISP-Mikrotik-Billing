<?php

namespace Tests\Feature;

use App\Livewire\PaymentCollection;
use App\Models\BillingInfo;
use App\Models\CollectionSummary;
use App\Models\CustomersInfo;
use App\Models\PaymentSummary;
use App\Models\User;
use App\Services\CustomerAdvanceLedgerService;
use App\Services\PaymentService;
use App\Http\Controllers\ScheduledTasksController;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerAdvanceLedgerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->travelTo(Carbon::parse('2026-11-30 10:00:00', 'Asia/Dhaka'));
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole(Role::findOrCreate('Super Admin', 'web'));
        $this->actingAs($admin);
        Event::fake();
    }

    public function test_existing_wallet_ledger_table_is_preserved_when_its_schema_does_not_match(): void
    {
        Schema::create('customer_advance_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('wallet_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('customer_unique_id', 255);
            $table->string('entry_type', 32);
            $table->string('direction', 8);
            $table->decimal('amount', 14, 2);
            $table->decimal('balance_after', 14, 2);
            $table->timestamps();
        });

        DB::table('customer_advance_transactions')->insert([
            'id' => 7,
            'wallet_id' => 1,
            'customer_id' => 42,
            'customer_unique_id' => 'LEGACY-ADVANCE-001',
            'entry_type' => 'credit',
            'direction' => 'credit',
            'amount' => 250,
            'balance_after' => 250,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_01_000001_create_customer_advance_ledger_entries_table.php');
        $migration->up();

        $this->assertDatabaseHas('customer_advance_transactions', [
            'id' => 7,
            'customer_unique_id' => 'LEGACY-ADVANCE-001',
            'amount' => 250,
        ]);
        $this->assertDatabaseCount('customer_advance_ledger_entries', 0);
    }

    public function test_previous_advance_ledger_schema_is_copied_idempotently_without_removing_source(): void
    {
        Schema::create('customer_advance_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('customer_unique_id', 255)->index();
            $table->enum('direction', ['credit', 'debit']);
            $table->string('transaction_type', 40);
            $table->decimal('amount', 11, 2)->unsigned();
            $table->unsignedBigInteger('related_transaction_id')->nullable()->index();
            $table->string('reference_type', 50)->nullable();
            $table->string('reference_id', 100)->nullable();
            $table->string('idempotency_key', 64)->unique();
            $table->date('bill_month')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        DB::table('customer_advance_transactions')->insert([
            'id' => 45,
            'customer_unique_id' => 'PREVIOUS-ADVANCE-001',
            'direction' => 'credit',
            'transaction_type' => 'overpayment',
            'amount' => 175,
            'reference_type' => 'collection_summary',
            'reference_id' => '9001',
            'idempotency_key' => str_repeat('a', 64),
            'bill_month' => '2026-11-01',
            'notes' => 'Existing advance transaction.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_01_000001_create_customer_advance_ledger_entries_table.php');
        $migration->up();
        $migration->up();

        $this->assertDatabaseHas('customer_advance_ledger_entries', [
            'id' => 45,
            'customer_unique_id' => 'PREVIOUS-ADVANCE-001',
            'transaction_type' => 'overpayment',
            'amount' => 175,
        ]);
        $this->assertDatabaseCount('customer_advance_ledger_entries', 1);
        $this->assertDatabaseHas('customer_advance_transactions', [
            'id' => 45,
            'customer_unique_id' => 'PREVIOUS-ADVANCE-001',
        ]);
    }

    private function customerWithBill(string $uniqueId, float $due = 500): CustomersInfo
    {
        $customer = CustomersInfo::create([
            'customer_unique_id' => $uniqueId,
            'customer_name' => 'Advance Ledger '.$uniqueId,
            'connection_date' => '2026-10-03',
            'status' => 'active',
            'disable_count' => 0,
        ]);

        BillingInfo::create([
            'customer_bill_unique_id' => $uniqueId,
            'billing_type' => 'postpaid',
            'monthly_rent' => 500,
            'total_amount' => $due,
            'due_amount' => $due,
            'paid_amount' => 0,
            'previous_due' => 0,
            'advance' => 0,
            'auto_disable' => true,
            'auto_disable_date' => '2026-11-30',
            'auto_disable_month' => 0,
        ]);

        return $customer;
    }

    public function test_manual_payment_overpayment_is_recorded_as_available_advance(): void
    {
        $customer = $this->customerWithBill('ADVANCE-MANUAL-001');

        Livewire::test(PaymentCollection::class)
            ->call('selectCustomer', encrypt($customer->customer_unique_id))
            ->set('paid_amount', 1100)
            ->set('collection_date', now()->format('Y-m-d\\TH:i'))
            ->set('send_sms', false)
            ->call('savePayment')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'due_amount' => 0,
            'auto_disable_date' => '2027-01-30',
        ]);
        $this->assertDatabaseHas('customer_advance_ledger_entries', [
            'customer_unique_id' => $customer->customer_unique_id,
            'direction' => 'credit',
            'transaction_type' => 'overpayment',
            'amount' => 600,
        ]);
        $this->assertSame(600.0, app(CustomerAdvanceLedgerService::class)->balance($customer->customer_unique_id));
    }

    public function test_online_payment_overpayment_is_recorded_as_available_advance(): void
    {
        $customer = $this->customerWithBill('ADVANCE-ONLINE-001');

        $this->assertTrue(
            app(PaymentService::class)->processSuccessPayment(
                $customer,
                1100,
                'bkash',
                'ADVANCE-ONLINE-TRX-001'
            )
        );

        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'paid_amount' => 1100,
            'due_amount' => 0,
        ]);
        $this->assertDatabaseHas('collection_summaries', [
            'customer_collection_unique_id' => $customer->customer_unique_id,
            'collection_amount' => 1100,
            'transaction_id' => 'ADVANCE-ONLINE-TRX-001',
            'payment_status' => 'paid',
        ]);
        $this->assertDatabaseHas('customer_advance_ledger_entries', [
            'customer_unique_id' => $customer->customer_unique_id,
            'direction' => 'credit',
            'transaction_type' => 'overpayment',
            'amount' => 600,
        ]);
        $this->assertSame(600.0, app(CustomerAdvanceLedgerService::class)->balance($customer->customer_unique_id));
    }

    public function test_monthly_bill_applies_available_advance_once(): void
    {
        $customer = $this->customerWithBill('ADVANCE-MONTHLY-001');
        $billing = $customer->billing;
        $collection = CollectionSummary::create([
            'customer_collection_unique_id' => $customer->customer_unique_id,
            'collection_date' => now(),
            'collection_amount' => 600,
            'invoice_no' => CollectionSummary::nextInvoiceNumber(),
            'collected_by' => 'test@example.com',
            'payment_type' => 'cash',
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
        $billing->paid_amount = 600;
        $billing->due_amount = 0;
        $billing->save();
        app(CustomerAdvanceLedgerService::class)->recordCollectionOverpayment($collection, $billing, 500, 600);

        app(ScheduledTasksController::class)->createMonthlyBill();

        $this->assertDatabaseHas('payment_summaries', [
            'customer_payment_unique_id' => $customer->customer_unique_id,
            'previous_due' => 0,
            'advance' => 100,
        ]);
        $this->assertDatabaseCount('payment_summaries', 1);
        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'total_amount' => 400,
            'due_amount' => 400,
            'advance' => 100,
        ]);
        $this->assertSame(0.0, app(CustomerAdvanceLedgerService::class)->balance($customer->customer_unique_id));
        $this->assertDatabaseHas('customer_advance_ledger_entries', [
            'customer_unique_id' => $customer->customer_unique_id,
            'direction' => 'debit',
            'transaction_type' => 'bill_adjustment',
            'amount' => 100,
        ]);

        app(ScheduledTasksController::class)->createMonthlyBill();

        $this->assertSame(1, PaymentSummary::where('customer_payment_unique_id', $customer->customer_unique_id)->count());
        $this->assertSame(2, \App\Models\CustomerAdvanceTransaction::where('customer_unique_id', $customer->customer_unique_id)->count());
    }

    public function test_prepaid_expiry_consumption_is_not_reclassified_as_an_untracked_payment(): void
    {
        $customer = $this->customerWithBill('ADVANCE-PREPAID-001');
        $billing = $customer->billing;
        $billing->billing_type = 'prepaid';
        $billing->save();
        $collection = CollectionSummary::create([
            'customer_collection_unique_id' => $customer->customer_unique_id,
            'collection_date' => now(),
            'collection_amount' => 1000,
            'invoice_no' => CollectionSummary::nextInvoiceNumber(),
            'collected_by' => 'test@example.com',
            'payment_type' => 'cash',
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        app(CustomerAdvanceLedgerService::class)->recordCollectionOverpayment($collection, $billing, 500, 1000);

        $this->assertSame(0.0, app(CustomerAdvanceLedgerService::class)->balance($customer->customer_unique_id));
        $this->assertSame(
            500.0,
            app(CustomerAdvanceLedgerService::class)->overpaymentForMonth($customer->customer_unique_id, Carbon::now()->startOfMonth())
        );
        $this->assertDatabaseHas('customer_advance_ledger_entries', [
            'customer_unique_id' => $customer->customer_unique_id,
            'direction' => 'debit',
            'transaction_type' => 'prepaid_expiry_extension',
            'amount' => 500,
        ]);
    }

    public function test_postpaid_monthly_recharge_consumes_its_credit_for_expiry_extension(): void
    {
        $customer = $this->customerWithBill('ADVANCE-RECHARGE-001');
        $billing = $customer->billing;
        $collection = CollectionSummary::create([
            'customer_collection_unique_id' => $customer->customer_unique_id,
            'collection_date' => now(),
            'collection_amount' => 1500,
            'invoice_no' => CollectionSummary::nextInvoiceNumber(),
            'collected_by' => 'test@example.com',
            'payment_type' => 'monthly_recharge',
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        app(CustomerAdvanceLedgerService::class)->recordCollectionOverpayment(
            $collection,
            $billing,
            500,
            1500,
            null,
            'recharge_expiry_extension'
        );

        $this->assertSame(0.0, app(CustomerAdvanceLedgerService::class)->balance($customer->customer_unique_id));
        $this->assertSame(
            1000.0,
            app(CustomerAdvanceLedgerService::class)->overpaymentForMonth($customer->customer_unique_id, Carbon::now()->startOfMonth())
        );
        $this->assertDatabaseHas('customer_advance_ledger_entries', [
            'customer_unique_id' => $customer->customer_unique_id,
            'direction' => 'debit',
            'transaction_type' => 'recharge_expiry_extension',
            'amount' => 1000,
        ]);
    }

    public function test_advance_refund_decreases_available_credit_without_changing_bill_due(): void
    {
        $customer = $this->customerWithBill('ADVANCE-REFUND-001', 0);
        $billing = $customer->billing;
        $collection = CollectionSummary::create([
            'customer_collection_unique_id' => $customer->customer_unique_id,
            'collection_date' => now(),
            'collection_amount' => 600,
            'invoice_no' => CollectionSummary::nextInvoiceNumber(),
            'collected_by' => 'test@example.com',
            'payment_type' => 'cash',
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
        $billing->total_amount = 500;
        $billing->paid_amount = 600;
        $billing->due_amount = 0;
        $billing->save();
        app(CustomerAdvanceLedgerService::class)->recordCollectionOverpayment($collection, $billing, 500, 600);

        $refundAttemptKey = '550e8400-e29b-41d4-a716-446655440000';
        $refundPayload = [
            'amount' => 40,
            'payment_attempt_key' => $refundAttemptKey,
            'payment_method' => 'cash',
            'details' => 'Customer requested an advance refund.',
        ];
        $response = $this->post(route('customer.advance.refund', encrypt($customer->customer_unique_id)), $refundPayload);

        $response->assertRedirect();
        $this->assertStringContainsString('/paid-ledger', (string) $response->headers->get('Location'));
        $this->assertDatabaseHas('collection_summaries', [
            'customer_collection_unique_id' => $customer->customer_unique_id,
            'collection_amount' => -40,
            'payment_type' => 'advance_refund',
            'payment_status' => 'paid',
        ]);
        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'due_amount' => 0,
            'paid_amount' => 560,
        ]);
        $this->assertSame(60.0, app(CustomerAdvanceLedgerService::class)->balance($customer->customer_unique_id));

        $duplicateRefund = $this->post(route('customer.advance.refund', encrypt($customer->customer_unique_id)), $refundPayload);
        $duplicateRefund->assertRedirect();
        $this->assertDatabaseCount('collection_summaries', 2);
        $this->assertSame(60.0, app(CustomerAdvanceLedgerService::class)->balance($customer->customer_unique_id));

        app(ScheduledTasksController::class)->createMonthlyBill();

        $this->assertDatabaseHas('payment_summaries', [
            'customer_payment_unique_id' => $customer->customer_unique_id,
            'previous_due' => 0,
            'advance' => 60,
        ]);
        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'total_amount' => 440,
            'due_amount' => 440,
        ]);
        $this->assertSame(0.0, app(CustomerAdvanceLedgerService::class)->balance($customer->customer_unique_id));
    }

    public function test_advance_refund_cannot_exceed_available_balance(): void
    {
        $customer = $this->customerWithBill('ADVANCE-REFUND-LIMIT-001');
        $billing = $customer->billing;
        $collection = CollectionSummary::create([
            'customer_collection_unique_id' => $customer->customer_unique_id,
            'collection_date' => now(),
            'collection_amount' => 600,
            'invoice_no' => CollectionSummary::nextInvoiceNumber(),
            'collected_by' => 'test@example.com',
            'payment_type' => 'cash',
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
        app(CustomerAdvanceLedgerService::class)->recordCollectionOverpayment($collection, $billing, 500, 600);

        $response = $this->from(route('customer.paid-ledger', encrypt($customer->customer_unique_id)))
            ->post(route('customer.advance.refund', encrypt($customer->customer_unique_id)), [
                'amount' => 101,
                'payment_attempt_key' => '550e8400-e29b-41d4-a716-446655440001',
                'payment_method' => 'cash',
            ]);

        $response->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('collection_summaries', 1);
        $this->assertSame(100.0, app(CustomerAdvanceLedgerService::class)->balance($customer->customer_unique_id));
    }

    public function test_paid_ledger_shows_actual_dates_for_positive_paid_collections(): void
    {
        $customer = $this->customerWithBill('PAID-LEDGER-DATES-001');

        foreach ([
            ['date' => '2026-11-05 09:15:00', 'amount' => 250, 'status' => 'paid'],
            ['date' => '2026-11-05 16:30:00', 'amount' => 100, 'status' => 'paid'],
            ['date' => '2026-11-15 12:00:00', 'amount' => 250, 'status' => 'paid'],
            ['date' => '2026-11-20 10:00:00', 'amount' => -20, 'status' => 'paid'],
            ['date' => '2026-11-28 10:00:00', 'amount' => 100, 'status' => 'pending'],
        ] as $payment) {
            CollectionSummary::create([
                'customer_collection_unique_id' => $customer->customer_unique_id,
                'collection_date' => Carbon::parse($payment['date'], 'Asia/Dhaka'),
                'collection_amount' => $payment['amount'],
                'invoice_no' => CollectionSummary::nextInvoiceNumber(),
                'collected_by' => 'test@example.com',
                'payment_type' => 'cash',
                'payment_method' => 'cash',
                'payment_status' => $payment['status'],
            ]);
        }

        $response = $this->get(route('customer.paid-ledger', encrypt($customer->customer_unique_id)));

        $response->assertOk()
            ->assertSee('Payment Date(s)')
            ->assertSee('05 Nov 2026')
            ->assertSee('(350.00 ৳)')
            ->assertSee('15 Nov 2026')
            ->assertSee('(250.00 ৳)')
            ->assertDontSee('20 Nov 2026')
            ->assertDontSee('28 Nov 2026');
    }
}
