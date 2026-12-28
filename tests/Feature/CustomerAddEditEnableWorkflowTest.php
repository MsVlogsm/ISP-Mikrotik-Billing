<?php

namespace Tests\Feature;

use App\Livewire\CustomerList;
use App\Livewire\EditCustomer;
use App\Livewire\NewCustomer;
use App\Http\Controllers\MikrotikController;
use App\Jobs\ReconcileMikrotikPendingAction;
use App\Models\AddressField;
use App\Models\BillingInfo;
use App\Models\CustomersAddress;
use App\Models\CustomersInfo;
use App\Models\OfficialInfo;
use App\Models\PPPSecrets;
use App\Models\RouterList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerAddEditEnableWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['email_verified_at' => now()]);
        $this->superAdmin->assignRole(Role::findOrCreate('Super Admin', 'web'));
        $this->actingAs($this->superAdmin);
    }

    private function createCustomer(string $id, string $status = 'disable', ?int $pppUserId = null): CustomersInfo
    {
        $customer = CustomersInfo::create([
            'customer_unique_id' => $id,
            'customer_name' => 'Workflow '.$id,
            'mobile' => null,
            'identification_no' => 'N'.$id,
            'status' => $status,
            'disable_count' => 3,
            'ppp_user_id' => $pppUserId,
        ]);

        BillingInfo::create([
            'customer_bill_unique_id' => $id,
            'billing_type' => 'prepaid',
            'monthly_rent' => 500,
            'total_amount' => 500,
            'due_amount' => 500,
            'paid_amount' => 0,
        ]);

        return $customer;
    }

    private function disconnectedRouter(string $name): RouterList
    {
        return RouterList::create([
            'router_name' => $name,
            'ip_address' => '127.0.0.1',
            'username' => 'workflow-user',
            'password' => 'workflow-password',
            'action' => 'disconnected',
        ]);
    }

    public function test_add_customer_excludes_permanent_address_and_network_location_dropdown_but_saves_map_coordinates(): void
    {
        AddressField::updateOrCreate(
            ['label' => 'Permanent Address'],
            ['input_type' => 'textarea', 'dropdown_list' => null, 'required' => false, 'print_preview' => false, 'complain_preview' => false, 'order' => 15]
        );
        AddressField::updateOrCreate(
            ['label' => 'Network Location'],
            ['input_type' => 'dropdown', 'dropdown_list' => json_encode(['OLT A', 'OLT B']), 'required' => false, 'print_preview' => false, 'complain_preview' => false, 'order' => 16]
        );

        Livewire::test(NewCustomer::class)
            ->assertDontSee('wire:model="address.Permanent Address"', false)
            ->assertDontSee('wire:model="address.Network Location"', false)
            ->assertSee('new-customer-network-map', false)
            ->set('customer_name', 'Manual ID Customer')
            ->set('customer_unique_id', 'MANUAL-CID-101')
            ->set('mobile', '')
            ->set('identification_no', 'NID7')
            ->set('contact_person', 'Emergency contact')
            ->set('parents_name', 'Parent or guardian')
            ->set('spouse_name', 'Spouse example')
            ->set('address.Permanent Address', 'House 12, Road 4, Dhaka')
            ->set('address.Network Location', 'OLT A')
            ->set('latitude', '23.8103')
            ->set('longitude', '90.4125')
            ->set('monthly_rent', 500)
            ->set('total_amount', 500)
            ->call('save')
            ->assertRedirect('/customers');

        $this->assertDatabaseHas('customers_infos', [
            'customer_unique_id' => 'MANUAL-CID-101',
            'customer_name' => 'Manual ID Customer',
            'mobile' => null,
            'identification_no' => 'NID7',
            'contact_person' => 'Emergency contact',
            'parents_name' => 'Parent or guardian',
            'spouse_name' => 'Spouse example',
        ]);
        $this->assertDatabaseMissing('customers_addresses', [
            'customer_address_unique_id' => 'MANUAL-CID-101',
            'label_name' => 'Permanent Address',
        ]);
        $this->assertDatabaseHas('customers_addresses', [
            'customer_address_unique_id' => 'MANUAL-CID-101',
            'label_name' => 'Network Location',
            'latitude' => 23.8103,
            'longitude' => 90.4125,
        ]);
        $this->assertDatabaseMissing('customers_addresses', [
            'customer_address_unique_id' => 'MANUAL-CID-101',
            'label_name' => 'Network Location',
            'input_type_dropdown' => 'OLT A',
        ]);
        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => 'MANUAL-CID-101',
            'monthly_rent' => 500,
            'billing_type' => 'prepaid',
        ]);
        $this->assertDatabaseHas('official_infos', [
            'customer_office_unique_id' => 'MANUAL-CID-101',
            'billing_type' => 'prepaid',
            'connection_type' => 'fiber',
        ]);
    }

    public function test_edit_customer_excludes_optional_address_fields_and_preserves_map_location(): void
    {
        AddressField::updateOrCreate(
            ['label' => 'Permanent Address'],
            ['input_type' => 'textarea', 'dropdown_list' => null, 'required' => false, 'print_preview' => false, 'complain_preview' => false, 'order' => 15]
        );
        AddressField::updateOrCreate(
            ['label' => 'Network Location'],
            ['input_type' => 'dropdown', 'dropdown_list' => json_encode(['OLT A', 'OLT B']), 'required' => false, 'print_preview' => false, 'complain_preview' => false, 'order' => 16]
        );

        $customer = $this->createCustomer('EDIT-ADDRESS-MAP-001', 'active');
        BillingInfo::where('customer_bill_unique_id', $customer->customer_unique_id)
            ->update(['auto_disable_date' => '2027-01-31', 'auto_disable' => true]);

        CustomersAddress::create([
            'customer_address_unique_id' => $customer->customer_unique_id,
            'label_name' => 'Permanent Address',
            'input_type_textarea' => 'Existing permanent address',
        ]);
        CustomersAddress::create([
            'customer_address_unique_id' => $customer->customer_unique_id,
            'label_name' => 'Network Location',
            'input_type_dropdown' => 'Existing dropdown value',
        ]);

        Livewire::test(EditCustomer::class, ['customerId' => encrypt($customer->customer_unique_id)])
            ->assertDontSee('wire:model="fields.customerAddress.Permanent Address"', false)
            ->assertDontSee('wire:model="fields.customerAddress.Network Location"', false)
            ->assertSee('customer-network-map', false)
            ->assertSee('network-location-lat', false)
            ->set('fields.customerAddress.Permanent Address', 'Forged permanent address')
            ->set('fields.customerAddress.Network Location', 'Forged dropdown value')
            ->set('fields.customer.latitude', '23.7500')
            ->set('fields.customer.longitude', '90.3600')
            ->call('saveEditForm')
            ->assertRedirect('/customers');

        $this->assertDatabaseHas('customers_addresses', [
            'customer_address_unique_id' => $customer->customer_unique_id,
            'label_name' => 'Permanent Address',
            'input_type_textarea' => 'Existing permanent address',
        ]);
        $networkLocation = CustomersAddress::where('customer_address_unique_id', $customer->customer_unique_id)
            ->where('label_name', 'Network Location')
            ->firstOrFail();

        $this->assertSame('Existing dropdown value', $networkLocation->input_type_dropdown);
        $this->assertEquals(23.7500, (float) $networkLocation->latitude);
        $this->assertEquals(90.3600, (float) $networkLocation->longitude);
        $this->assertDatabaseMissing('customers_addresses', [
            'customer_address_unique_id' => $customer->customer_unique_id,
            'label_name' => 'Network Location',
            'input_type_dropdown' => 'Forged dropdown value',
        ]);
    }

    public function test_customer_unique_id_shows_live_availability_without_generating_an_id(): void
    {
        $this->createCustomer('CID-ALREADY-USED', 'active');

        Livewire::test(NewCustomer::class)
            ->assertSee('Use My Location')
            ->assertSee('Static IP Address')
            ->assertSee('Subnet / Prefix')
            ->assertSee('Gateway')
            ->set('customer_unique_id', 'CID-ALREADY-USED')
            ->assertSet('customerUniqueIdAvailability', 'taken')
            ->assertSee('This CID is already in use')
            ->set('customer_unique_id', 'CID-AVAILABLE-2026')
            ->assertSet('customerUniqueIdAvailability', 'available')
            ->assertSee('CID is available');

        $this->assertDatabaseMissing('customers_infos', ['customer_unique_id' => 'CID-AVAILABLE-2026']);
    }

    public function test_editing_prepaid_customer_requires_an_expiry_date(): void
    {
        $customer = $this->createCustomer('EDIT-PREPAID-EXPIRY-REQUIRED', 'active');
        BillingInfo::where('customer_bill_unique_id', $customer->customer_unique_id)
            ->update(['auto_disable_date' => '2026-12-31']);

        Livewire::test(EditCustomer::class, ['customerId' => encrypt($customer->customer_unique_id)])
            ->assertSee('wire:model="fields.pppUser.auto_disable_date"', false)
            ->assertSee('value="2026-12-31"', false)
            ->assertSee('value="500"', false)
            ->set('fields.pppUser.auto_disable_date', '')
            ->call('saveEditForm')
            ->assertHasErrors(['fields.pppUser.auto_disable_date' => 'required']);

        $this->assertSame(
            '2026-12-31',
            \Carbon\Carbon::parse(
                BillingInfo::where('customer_bill_unique_id', $customer->customer_unique_id)->value('auto_disable_date')
            )->toDateString()
        );
    }

    public function test_edit_form_cannot_change_prepaid_customer_to_postpaid_to_bypass_expiry(): void
    {
        $customer = $this->createCustomer('EDIT-PREPAID-TYPE-BYPASS', 'active');
        $expiry = now()->addDays(15)->toDateString();
        BillingInfo::where('customer_bill_unique_id', $customer->customer_unique_id)
            ->update(['auto_disable_date' => $expiry]);
        OfficialInfo::create([
            'customer_office_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
            'connection_type' => 'fiber',
            'connectivity_type' => 'shared',
            'client_type' => 'home',
            'connected_by' => $this->superAdmin->id,
        ]);

        Livewire::test(EditCustomer::class, ['customerId' => encrypt($customer->customer_unique_id)])
            ->set('fields.billing.billing_type', 'postpaid')
            ->set('fields.pppUser.auto_disable_date', '')
            ->call('saveEditForm')
            ->assertHasErrors(['billing_type']);

        $billing = BillingInfo::where('customer_bill_unique_id', $customer->customer_unique_id)->firstOrFail();
        $this->assertSame('prepaid', $billing->billing_type);
        $this->assertSame($expiry, \Carbon\Carbon::parse($billing->auto_disable_date)->toDateString());
    }

    public function test_inline_edit_cannot_change_existing_prepaid_billing_type(): void
    {
        $customer = $this->createCustomer('EDIT-PREPAID-INLINE-TYPE-BYPASS', 'active');
        OfficialInfo::create([
            'customer_office_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
            'connection_type' => 'fiber',
            'connectivity_type' => 'shared',
            'client_type' => 'home',
            'connected_by' => $this->superAdmin->id,
        ]);

        Livewire::test(EditCustomer::class, ['customerId' => encrypt($customer->customer_unique_id)])
            ->call('updateCustomer', 'official.billing_type', 'postpaid')
            ->assertHasErrors(['billing_type']);

        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
        ]);
    }

    public function test_customer_type_dropdown_includes_free_for_new_and_existing_customers(): void
    {
        Livewire::test(NewCustomer::class)
            ->assertSee('value="free"', false);

        $customer = $this->createCustomer('CUSTOMER-TYPE-FREE', 'active');
        OfficialInfo::create([
            'customer_office_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
            'connection_type' => 'fiber',
            'connectivity_type' => 'shared',
            'client_type' => 'home',
            'connected_by' => $this->superAdmin->id,
        ]);

        Livewire::test(EditCustomer::class, ['customerId' => encrypt($customer->customer_unique_id)])
            ->assertSee('value="free"', false);
    }

    public function test_free_customer_type_sets_free_status_and_zero_rent_when_saved(): void
    {
        Livewire::test(NewCustomer::class)
            ->set('customer_name', 'Free Type Customer')
            ->set('customer_unique_id', 'FREE-TYPE-CID-001')
            ->set('monthly_rent', 600)
            ->set('client_type', 'free')
            ->assertSet('monthly_rent', 0)
            ->call('save')
            ->assertRedirect('/customers');

        $this->assertDatabaseHas('customers_infos', [
            'customer_unique_id' => 'FREE-TYPE-CID-001',
            'status' => 'free',
        ]);
        $this->assertDatabaseHas('official_infos', [
            'customer_office_unique_id' => 'FREE-TYPE-CID-001',
            'client_type' => 'free',
        ]);
        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => 'FREE-TYPE-CID-001',
            'monthly_rent' => 0,
        ]);
    }

    public function test_editing_customer_type_to_free_sets_free_customer_status(): void
    {
        $customer = $this->createCustomer('EDIT-FREE-TYPE-CID-001', 'active');
        BillingInfo::where('customer_bill_unique_id', $customer->customer_unique_id)
            ->update(['auto_disable_date' => '2026-12-31']);
        OfficialInfo::create([
            'customer_office_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
            'connection_type' => 'fiber',
            'connectivity_type' => 'shared',
            'client_type' => 'home',
            'connected_by' => $this->superAdmin->id,
        ]);

        Livewire::test(EditCustomer::class, ['customerId' => encrypt($customer->customer_unique_id)])
            ->set('fields.official.client_type', 'free')
            ->call('saveEditForm')
            ->assertRedirect(route('customers.index'));

        $this->assertDatabaseHas('customers_infos', [
            'id' => $customer->id,
            'status' => 'free',
        ]);
        $this->assertDatabaseHas('official_infos', [
            'customer_office_unique_id' => 'EDIT-FREE-TYPE-CID-001',
            'client_type' => 'free',
        ]);
    }

    public function test_static_network_fields_are_saved_and_available_to_customer_edit(): void
    {
        $router = RouterList::create([
            'router_name' => 'static-network-fields-router',
            'ip_address' => '127.0.0.1',
            'username' => 'static-user',
            'password' => 'static-password',
            'action' => 'connected',
        ]);

        $permission = \Spatie\Permission\Models\Permission::findOrCreate('mikrotik-user-create', 'web');
        $this->superAdmin->givePermissionTo($permission);

        $this->partialMock(MikrotikController::class, function ($mock): void {
            $mock->shouldReceive('singleWrite')->once()->andReturn('OK');
        });

        Livewire::test(NewCustomer::class)
            ->set('customer_name', 'Static Network Customer')
            ->set('customer_unique_id', 'STATIC-NETWORK-CID-001')
            ->set('router_name', $router->router_name)
            ->set('service', 'static')
            ->assertSet('service', 'static')
            ->set('interface', 'ether1')
            ->set('queue_name', 'static-cid-001')
            ->set('ip_address', '192.0.2.10')
            ->set('subnet_prefix', '24')
            ->set('gateway', '192.0.2.1')
            ->set('caller_id', '00:11:22:33:44:55')
            ->set('bandwidth', '10M/10M')
            ->set('package_name', 'Free Customer')
            ->call('save')
            ->assertRedirect('/customers');

        $customer = CustomersInfo::where('customer_unique_id', 'STATIC-NETWORK-CID-001')->firstOrFail();
        $this->assertNotNull($customer->pppUser);
        $this->assertDatabaseHas('p_p_p_secrets', [
            'id' => $customer->pppUser->id,
            'service' => 'static',
            'interface' => 'ether1',
            'ip_address' => '192.0.2.10',
            'subnet_prefix' => '24',
            'gateway' => '192.0.2.1',
            'caller_id' => '00:11:22:33:44:55',
        ]);
        $this->assertSame('-', $customer->pppUser->fresh()->password);

        Livewire::test(EditCustomer::class, ['customerId' => encrypt($customer->customer_unique_id)])
            ->assertSet('fields.pppUser.interface', 'ether1')
            ->assertSet('fields.pppUser.ip_address', '192.0.2.10')
            ->assertSet('fields.pppUser.subnet_prefix', '24')
            ->assertSet('fields.pppUser.gateway', '192.0.2.1');
    }

    public function test_edit_customer_saves_customer_and_billing_fields_without_changing_the_manual_id(): void
    {
        $customer = $this->createCustomer('MANUAL-CID-EDIT', 'active');
        BillingInfo::where('customer_bill_unique_id', $customer->customer_unique_id)
            ->update(['auto_disable_date' => '2026-12-31']);
        OfficialInfo::create([
            'customer_office_unique_id' => $customer->customer_unique_id,
            'billing_type' => 'prepaid',
            'connection_type' => 'fiber',
            'connectivity_type' => 'shared',
            'connected_by' => $this->superAdmin->id,
        ]);

        Livewire::test(EditCustomer::class, ['customerId' => encrypt($customer->customer_unique_id)])
            ->set('fields.customer.customer_name', 'Edited workflow customer')
            ->set('fields.customer.mobile', '')
            ->set('fields.customer.identification_no', 'ID-2')
            ->set('fields.customer.contact_person', 'Updated emergency contact')
            ->set('fields.customer.parents_name', 'Updated parent')
            ->set('fields.customer.spouse_name', 'Updated spouse')
            ->set('fields.billing.monthly_rent', 750)
            ->set('fields.billing.total_amount', 750)
            ->set('fields.billing.due_amount', 750)
            ->call('saveEditForm')
            ->assertRedirect(route('customers.index'));

        $this->assertDatabaseHas('customers_infos', [
            'id' => $customer->id,
            'customer_unique_id' => 'MANUAL-CID-EDIT',
            'customer_name' => 'Edited workflow customer',
            'mobile' => null,
            'identification_no' => 'ID-2',
            'contact_person' => 'Updated emergency contact',
            'parents_name' => 'Updated parent',
            'spouse_name' => 'Updated spouse',
        ]);
        $this->assertDatabaseHas('billing_infos', [
            'customer_bill_unique_id' => 'MANUAL-CID-EDIT',
            'monthly_rent' => 750,
        ]);
    }

    public function test_http_enable_activates_customer_and_queues_router_work_when_router_is_disconnected(): void
    {
        $router = $this->disconnectedRouter('enable-workflow-router');
        $ppp = PPPSecrets::create([
            'router_name' => $router->router_name,
            'username' => 'enable-workflow-user',
            'password' => 'test-secret',
            'profile' => 'Home-20M',
            'service' => 'pppoe',
            'status' => 'disable',
        ]);
        $customer = $this->createCustomer('ENABLE-WORKFLOW-CID', 'disable', $ppp->id);

        $this->post(route('customers.enable', encrypt($customer->customer_unique_id)))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('router_sync_pending', true);

        $this->assertDatabaseHas('customers_infos', ['id' => $customer->id, 'status' => 'active', 'disable_count' => 0]);
        $this->assertDatabaseHas('p_p_p_secrets', ['id' => $ppp->id, 'status' => 'active']);
        $this->assertDatabaseHas('payment_summaries', [
            'customer_payment_unique_id' => $customer->customer_unique_id,
        ]);
        $this->assertDatabaseHas('mikrotik_pending_actions', [
            'customer_unique_id' => $customer->customer_unique_id,
            'router_name' => $router->router_name,
            'username' => $ppp->username,
            'action' => 'enable',
            'status' => 'pending',
        ]);
    }

    public function test_pending_enable_action_reconciles_profile_and_marks_the_queue_item_completed(): void
    {
        $router = RouterList::create([
            'router_name' => 'queue-enable-router',
            'ip_address' => '127.0.0.1',
            'username' => 'queue-user',
            'password' => 'queue-password',
            'action' => 'connected',
        ]);
        $ppp = PPPSecrets::create([
            'router_name' => $router->router_name,
            'username' => 'queue-enable-user',
            'password' => 'test-secret',
            'profile' => 'Home-20M',
            'service' => 'pppoe',
            'status' => 'active',
        ]);
        $customer = $this->createCustomer('QUEUE-ENABLE-CID', 'active', $ppp->id);
        $pendingId = \DB::table('mikrotik_pending_actions')->insertGetId([
            'customer_unique_id' => $customer->customer_unique_id,
            'router_name' => $router->router_name,
            'username' => $ppp->username,
            'action' => 'enable',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $mikrotik = \Mockery::mock(MikrotikController::class);
        $mikrotik->shouldReceive('enablePPPSecret')->once()
            ->with($customer->customer_unique_id, $router->router_name, $ppp->username);
        $mikrotik->shouldReceive('updatePPPSecret')->once()
            ->with($router->router_name, $ppp->username, 'profile', 'Home-20M');
        $mikrotik->shouldReceive('mtQuote')->once()
            ->with($ppp->username)->andReturn('"queue-enable-user"');
        $mikrotik->shouldReceive('singleWrite')->once()
            ->with($router->router_name, '/ppp active remove [find name="queue-enable-user"]')
            ->andReturn('OK');

        (new ReconcileMikrotikPendingAction($pendingId))->handle($mikrotik);

        $this->assertDatabaseHas('mikrotik_pending_actions', [
            'id' => $pendingId,
            'status' => 'completed',
            'attempts' => 1,
            'last_error' => null,
        ]);
        $this->assertDatabaseHas('p_p_p_secrets', ['id' => $ppp->id, 'status' => 'active']);
    }

    public function test_superseded_pending_action_is_not_executed_by_an_already_queued_job(): void
    {
        $pendingId = \DB::table('mikrotik_pending_actions')->insertGetId([
            'customer_unique_id' => 'STALE-WORKFLOW-CID',
            'router_name' => 'router-from-old-action',
            'username' => 'stale-username',
            'action' => 'disable',
            'status' => 'superseded',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $mikrotik = \Mockery::mock(MikrotikController::class);
        (new ReconcileMikrotikPendingAction($pendingId))->handle($mikrotik);

        $this->assertDatabaseHas('mikrotik_pending_actions', [
            'id' => $pendingId,
            'status' => 'superseded',
        ]);
    }

    public function test_livewire_enable_and_disable_cycle_queues_both_router_actions_when_disconnected(): void
    {
        $router = $this->disconnectedRouter('cycle-workflow-router');
        $ppp = PPPSecrets::create([
            'router_name' => $router->router_name,
            'username' => 'cycle-workflow-user',
            'password' => 'test-secret',
            'profile' => 'Home-10M',
            'service' => 'pppoe',
            'status' => 'active',
        ]);
        $customer = $this->createCustomer('CYCLE-WORKFLOW-CID', 'active', $ppp->id);

        Livewire::test(CustomerList::class)
            ->call('disableCustomer', encrypt($customer->customer_unique_id));

        $this->assertDatabaseHas('customers_infos', ['id' => $customer->id, 'status' => 'disable']);
        $this->assertDatabaseHas('mikrotik_pending_actions', [
            'customer_unique_id' => $customer->customer_unique_id,
            'action' => 'disable',
            'status' => 'pending',
        ]);

        Livewire::test(CustomerList::class)
            ->call('enableCustomer', encrypt($customer->customer_unique_id));

        $this->assertDatabaseHas('mikrotik_pending_actions', [
            'customer_unique_id' => $customer->customer_unique_id,
            'action' => 'disable',
            'status' => 'superseded',
        ]);
        $this->assertDatabaseHas('customers_infos', ['id' => $customer->id, 'status' => 'active']);
        $this->assertDatabaseHas('p_p_p_secrets', ['id' => $ppp->id, 'status' => 'active']);
        $this->assertDatabaseHas('mikrotik_pending_actions', [
            'customer_unique_id' => $customer->customer_unique_id,
            'action' => 'enable',
            'status' => 'pending',
        ]);
    }

    public function test_livewire_enable_keeps_expired_prepaid_expiry_when_extra_grace_is_active(): void
    {
        $customer = $this->createCustomer('LIVEWIRE-PREPAID-GRACE-ENABLE', 'disable');
        $expiry = today()->subDay()->toDateString();
        $extraDate = now()->addDays(5)->toDateTimeString();

        BillingInfo::where('customer_bill_unique_id', $customer->customer_unique_id)
            ->update([
                'auto_disable_date' => $expiry,
                'extra_date' => $extraDate,
            ]);

        Livewire::test(CustomerList::class)
            ->call('enableCustomer', encrypt($customer->customer_unique_id))
            ->assertDispatched('customer-action-done');

        $this->assertDatabaseHas('customers_infos', [
            'id' => $customer->id,
            'status' => 'active',
        ]);
        $this->assertSame(
            $expiry,
            (string) BillingInfo::where('customer_bill_unique_id', $customer->customer_unique_id)->value('auto_disable_date')
        );
        $this->assertSame(
            $extraDate,
            (string) BillingInfo::where('customer_bill_unique_id', $customer->customer_unique_id)->value('extra_date')
        );
    }

    public function test_livewire_enable_blocks_expired_prepaid_customer_without_active_extra_grace(): void
    {
        $customer = $this->createCustomer('LIVEWIRE-PREPAID-EXPIRED-ENABLE', 'disable');
        $expiry = today()->subDay()->toDateString();

        BillingInfo::where('customer_bill_unique_id', $customer->customer_unique_id)
            ->update(['auto_disable_date' => $expiry, 'extra_date' => null]);

        Livewire::test(CustomerList::class)
            ->call('enableCustomer', encrypt($customer->customer_unique_id))
            ->assertDispatched('customer-action-done');

        $this->assertDatabaseHas('customers_infos', [
            'id' => $customer->id,
            'status' => 'disable',
        ]);
        $this->assertSame(
            $expiry,
            (string) BillingInfo::where('customer_bill_unique_id', $customer->customer_unique_id)->value('auto_disable_date')
        );
    }

    public function test_add_customer_profile_dropdown_refreshes_options_for_the_selected_router(): void
    {
        $router = RouterList::create([
            'router_name' => 'add-profile-dropdown-router',
            'ip_address' => '127.0.0.1',
            'username' => 'profile-user',
            'password' => 'profile-password',
            'action' => 'connected',
        ]);

        $this->superAdmin->givePermissionTo(
            \Spatie\Permission\Models\Permission::findOrCreate('mikrotik-user-create', 'web')
        );

        $this->partialMock(MikrotikController::class, function ($mock): void {
            $mock->shouldReceive('singleRead')->once()->andReturn([
                ['name' => 'add-home-10m'],
                ['name' => 'add-office-20m'],
            ]);
        });

        Livewire::test(NewCustomer::class)
            ->set('router_name', $router->router_name)
            ->set('service', 'pppoe')
            ->call('getInterface', 'service')
            ->assertSet('profileNames', ['add-home-10m', 'add-office-20m'])
            ->assertSee('wire:key="new-customer-profile-', false)
            ->assertSee('name="profile"', false)
            ->assertSee('value="add-home-10m"', false);
    }

    public function test_edit_customer_profile_dropdown_reloads_when_the_router_changes(): void
    {
        $router = RouterList::create([
            'router_name' => 'edit-profile-dropdown-router-a',
            'ip_address' => '127.0.0.1',
            'username' => 'profile-user',
            'password' => 'profile-password',
            'action' => 'connected',
        ]);
        $newRouter = RouterList::create([
            'router_name' => 'edit-profile-dropdown-router-b',
            'ip_address' => '127.0.0.1',
            'username' => 'profile-user',
            'password' => 'profile-password',
            'action' => 'connected',
        ]);
        $ppp = PPPSecrets::create([
            'router_name' => $router->router_name,
            'username' => 'edit-profile-dropdown-user',
            'password' => 'profile-secret',
            'profile' => 'current-profile',
            'service' => 'pppoe',
            'status' => 'active',
        ]);
        $customer = $this->createCustomer('EDIT-PROFILE-DROPDOWN', 'active', $ppp->id);

        $this->partialMock(MikrotikController::class, function ($mock): void {
            $mock->shouldReceive('singleRead')->twice()->andReturn(
                [
                    ['name' => 'current-profile'],
                    ['name' => 'previous-router-profile'],
                ],
                [
                    ['name' => 'new-router-profile'],
                ]
            );
        });

        Livewire::test(EditCustomer::class, ['customerId' => encrypt($customer->customer_unique_id)])
            ->assertSet('fields.pppUser.profile', 'current-profile')
            ->assertSee('wire:model="fields.pppUser.profile"', false)
            ->assertSee('value="previous-router-profile"', false)
            ->set('fields.pppUser.router_name', $newRouter->router_name)
            ->assertSet('fields.pppUser.profile', '')
            ->assertSee('value="new-router-profile"', false)
            ->assertDontSee('value="previous-router-profile"', false);
    }

}
