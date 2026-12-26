<?php

namespace Tests\Feature;

use App\Http\Controllers\MikrotikController;
use App\Livewire\Admin\ExpenseManager;
use App\Livewire\CustomerSummary;
use App\Livewire\PaymentCollection;
use App\Models\CollectionSummary;
use App\Models\CustomersInfo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Mockery\MockInterface;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FinanceDashboardAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['role_permission_matrix' => require base_path('config/role_permission_matrix.php')]);
        $this->withoutVite();
    }

    public function test_noc_dashboard_contains_operational_metrics_but_no_global_finance_values(): void
    {
        $noc = $this->userWithRole('NOC');
        $this->mock(MikrotikController::class, function (MockInterface $mock): void {
            $mock->shouldReceive('systemOverview')->once()->andReturn([]);
            $mock->shouldReceive('getLivePppTelemetry')->once()->andReturn([
                'status' => 'unavailable',
                'total' => null,
                'successful_routers' => 0,
                'router_count' => 0,
                'routers' => [],
            ]);
        });

        $response = $this->actingAs($noc)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('Total Customers')
            ->assertSee('Live PPPoE by Router')
            ->assertDontSee('Yesterday Collection')
            ->assertDontSee('Weekly Collection')
            ->assertDontSee('Reseller Due')
            ->assertDontSee('Bandwidth Reseller Due')
            ->assertDontSee('Bandwidth Reseller Monthly Bill')
            ->assertDontSee('MFS Pending')
            ->assertDontSee('This Month Collection')
            ->assertDontSee('Running Due')
            ->assertDontSee('Today Collection')
            ->assertDontSee('MFS Collection')
            ->assertDontSee('Billing Forecast')
            ->assertDontSee('Monthly Collection Analysis')
            ->assertDontSee('Recent Transactions');

        $this->assertStringNotContainsString('৳', $response->getContent());
    }

    public function test_noc_cannot_open_global_finance_routes_even_with_direct_user_permissions(): void
    {
        $noc = $this->userWithRole('NOC');
        $this->grantDirectPermissions($noc, [
            'payment-collection-report',
            'manage-expenses',
            'view-profit-summary',
            'reseller-cashflow',
            'reseller-ledger',
            'partner-network',
            'payment-collection',
            'payment-collection-edit',
            'payment-collection-invoice',
            'payment-delete',
            'manage-resellers',
            'payment-submissions',
            'update-bill',
            'site-setup',
            'mikrotik-setup',
            'bandwidth-reseller',
            'bandwidth-services',
        ]);

        $this->actingAs($noc);

        foreach ([
            '/billing-finance',
            '/income-summary',
            '/ledger-summary',
            '/extra-charges',
            '/collection-report',
            '/admin/expenses',
            '/admin/profit-summary',
            '/broadband/due-customers',
            '/due-customers',
            '/reseller-cashflow',
            '/reseller-ledger',
            '/payment-submissions',
            '/company-settings/billing-operations',
            '/bandwidth-reseller',
            '/bandwidth-invoices',
            '/mikrotik-setup/hotspot-dashboard',
        ] as $path) {
            $response = $this->get($path);
            $this->assertSame(403, $response->status(), 'Unexpected response for NOC finance route: '.$path);
        }

        $this->post('/monthly-bill-form', [])->assertForbidden();
        $this->post('/company-settings/billing-operations', [])->assertForbidden();
    }

    public function test_noc_can_open_customer_payment_collection_with_explicit_permission(): void
    {
        $noc = $this->userWithRole('NOC');
        $noc->givePermissionTo(Permission::findOrCreate('payment-collection', 'web'));

        $this->actingAs($noc)
            ->get('/payment-collection')
            ->assertOk();
    }

    public function test_noc_without_customer_payment_collection_permission_cannot_open_collection_screen(): void
    {
        $noc = $this->userWithRole('NOC');

        $this->actingAs($noc)
            ->get('/payment-collection')
            ->assertForbidden();
    }

    public function test_noc_cannot_mount_global_finance_livewire_components_with_direct_permissions(): void
    {
        $noc = $this->userWithRole('NOC');
        $this->grantDirectPermissions($noc, [
            'payment-collection-report',
            'manage-expenses',
            'payment-collection',
            'payment-collection-edit',
            'payment-collection-invoice',
            'payment-delete',
        ]);
        $this->actingAs($noc);

        Livewire::test(CustomerSummary::class)->assertForbidden();
        Livewire::test(ExpenseManager::class)->assertForbidden();
    }

    public function test_finance_permission_keeps_finance_dashboard_and_finance_hub_available(): void
    {
        $finance = $this->userWithRole('Finance QA');
        $finance->givePermissionTo(Permission::findOrCreate('payment-collection-report', 'web'));
        $finance->givePermissionTo(Permission::findOrCreate('payment-collection-invoice', 'web'));

        $this->mock(MikrotikController::class, function (MockInterface $mock): void {
            $mock->shouldReceive('systemOverview')->once()->andReturn([]);
            $mock->shouldReceive('getLivePppTelemetry')->once()->andReturn([
                'status' => 'unavailable',
                'total' => null,
                'successful_routers' => 0,
                'router_count' => 0,
                'routers' => [],
            ]);
        });

        $this->actingAs($finance)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Yesterday Collection')
            ->assertSee('data-card-key="reseller_due" href="'.route('admin.resellers.index').'"', false)
            ->assertSee('Monthly Collection Analysis')
            ->assertSee('aixReportsMenu')
            ->assertSee('aixPaymentsMenu')
            ->assertDontSee('aixCustomersMenu')
            ->assertDontSee('aixSupportMenu')
            ->assertDontSee('aixMikrotikMenu')
            ->assertDontSee('aixOltMenu')
            ->assertDontSee('aixSwitchesMenu')
            ->assertDontSee('aixSettingsMenu')
            ->assertDontSee('aixHomePageSettingsMenu');

        $this->get('/billing-finance')->assertOk();
    }

    public function test_sidebar_permission_filtering_is_shared_by_admin_manager_and_noc_roles(): void
    {
        $this->mock(MikrotikController::class, function (MockInterface $mock): void {
            $mock->shouldReceive('systemOverview')->zeroOrMoreTimes()->andReturn([]);
            $mock->shouldReceive('getLivePppTelemetry')->zeroOrMoreTimes()->andReturn([
                'status' => 'unavailable',
                'total' => null,
                'successful_routers' => 0,
                'router_count' => 0,
                'routers' => [],
            ]);
        });

        $admin = $this->userWithRole('Admin');
        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('aixCustomersMenu')
            ->assertSee('aixReportsMenu')
            ->assertSee('aixPaymentsMenu')
            ->assertSee('aixInventoryMenu')
            ->assertSee('aixHrStaffMenu');

        $manager = $this->userWithRole('Manager');
        $this->actingAs($manager)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('aixCustomersMenu')
            ->assertSee('aixReportsMenu')
            ->assertSee('aixPaymentsMenu')
            ->assertSee('aixInventoryMenu')
            ->assertDontSee('aixHrStaffMenu');

        $noc = $this->userWithRole('NOC');
        $this->actingAs($noc)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('aixCustomersMenu')
            ->assertSee('aixReportsMenu')
            ->assertDontSee('aixPaymentsMenu')
            ->assertDontSee('aixSettingsMenu')
            ->assertDontSee('aixMikrotikMenu');
    }

    public function test_noc_keeps_customer_payment_history_read_access_but_collection_requires_explicit_permission(): void
    {
        $noc = $this->userWithRole('NOC');
        $this->grantDirectPermissions($noc, ['view-payment-collections']);

        $customer = CustomersInfo::create([
            'customer_unique_id' => 'NOC-FINANCE-READ-001',
            'customer_name' => 'NOC Finance Read Customer',
            'mobile' => '01700000001',
            'status' => 'active',
            'disable_count' => 0,
        ]);

        CollectionSummary::create([
            'customer_collection_unique_id' => $customer->customer_unique_id,
            'collection_date' => now(),
            'collection_amount' => 100,
            'collected_by' => 'Synthetic NOC QA',
            'payment_type' => 'cash',
            'payment_method' => 'cash',
            'transaction_id' => 'NOC-FINANCE-READ-TXN-001',
            'payment_status' => 'paid',
            'invoice_no' => 990001,
        ]);

        $token = $noc->createToken('NOC finance boundary QA', [
            'payments:read',
            'payments:collect',
        ])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/collections?customer_id='.$customer->customer_unique_id)
            ->assertOk()
            ->assertJsonPath('data.0.amount', 100);

        $this->withToken($token)
            ->postJson('/api/v1/collections', [])
            ->assertForbidden();

        $this->withToken($token)
            ->postJson('/api/v1/payments', [])
            ->assertForbidden();
    }

    public function test_noc_cannot_change_customer_billing_or_financial_actions_without_explicit_permissions(): void
    {
        $noc = $this->userWithRole('NOC');
        $this->grantDirectPermissions($noc, []);

        $this->actingAs($noc);
        $customerId = rawurlencode(encrypt('NOC-FINANCE-WRITE-001'));

        $this->patch('/customers/'.$customerId.'/billing', [])->assertForbidden();
        $this->post('/customer/'.$customerId.'/actions/billing-date', [])->assertForbidden();
        $this->post('/customer/'.$customerId.'/actions/recharge', [])->assertForbidden();
        $this->post('/customer/'.$customerId.'/actions/grace', [])->assertForbidden();
        $this->post('/customer/'.$customerId.'/actions/cash-credit', [])->assertForbidden();
        $this->post('/customer/'.$customerId.'/advance-refund', [])->assertForbidden();
    }

    public function test_noc_login_issues_scoped_collection_ability_only_when_explicitly_permitted(): void
    {
        $noc = $this->userWithRole('NOC');
        $noc->forceFill(['password' => Hash::make('noc-qa-password')])->save();
        $this->grantDirectPermissions($noc, ['view-payment-collections', 'payment-collection']);

        $legacyLogin = $this->postJson('/api/v1/auth/login', [
            'email' => $noc->email,
            'password' => 'noc-qa-password',
        ])->assertOk();
        $this->assertContains('payments:read', $legacyLogin->json('abilities'));
        $this->assertContains('payments:collect', $legacyLogin->json('abilities'));

        $mobileLogin = $this->postJson('/api/mobile/v1/auth/login', [
            'login' => $noc->email,
            'password' => 'noc-qa-password',
            'device_name' => 'NOC permission QA',
        ])->assertOk();
        $this->assertContains('payments:read', $mobileLogin->json('abilities'));
        $this->assertContains('payments:collect', $mobileLogin->json('abilities'));
    }

    public function test_post_logout_ends_authenticated_session_and_protects_dashboard(): void
    {
        $finance = $this->userWithRole('Finance QA');

        $this->actingAs($finance)
            ->post('/logout')
            ->assertRedirect();

        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    private function userWithRole(string $roleName): User
    {
        $role = Role::findOrCreate($roleName, 'web');
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    private function grantDirectPermissions(User $user, array $names): void
    {
        foreach ($names as $name) {
            $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
    }
}