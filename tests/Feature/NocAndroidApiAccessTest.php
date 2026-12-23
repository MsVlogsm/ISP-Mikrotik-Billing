<?php

namespace Tests\Feature;

use App\Models\CustomerPackageChangeRequest;
use App\Models\CustomersInfo;
use App\Models\PackageList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NocAndroidApiAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_noc_can_login_use_auth_me_and_read_scoped_queues(): void
    {
        $noc = Role::findOrCreate('NOC', 'web');
        $staff = User::factory()->create([
            'email' => 'android.noc@example.test',
            'password' => Hash::make('noc-password'),
        ]);
        $staff->assignRole($noc);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $staff->email,
            'password' => 'noc-password',
        ])->assertOk()
            ->assertJsonPath('success', true);

        $abilities = $login->json('abilities');
        $this->assertContains('api:customers:read', $abilities);
        $this->assertContains('network:read', $abilities);
        $this->assertContains('customer:package-requests:read', $abilities);
        $this->assertNotContains('customer:package-requests:manage', $abilities);
        $this->assertContains('payments:read', $abilities);
        $this->assertNotContains('payments:collect', $abilities);

        $token = $login->json('access_token');
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
        $this->withToken($token)->getJson('/api/v1/network/routers')->assertOk();
        $this->withToken($token)->getJson('/api/v1/customer-package-change-requests')->assertOk();
    }

    public function test_noc_mobile_app_login_issues_read_only_network_and_queue_abilities(): void
    {
        $noc = Role::findOrCreate('NOC', 'web');
        $staff = User::factory()->create([
            'email' => 'android.mobile.noc@example.test',
            'password' => Hash::make('noc-password'),
        ]);
        $staff->assignRole($noc);

        $login = $this->postJson('/api/mobile/v1/auth/login', [
            'login' => $staff->email,
            'password' => 'noc-password',
            'device_name' => 'NOC QA',
        ])->assertOk()
            ->assertJsonPath('account_type', 'admin');

        $abilities = $login->json('abilities');
        $this->assertContains('network:read', $abilities);
        $this->assertContains('customer:package-requests:read', $abilities);
        $this->assertNotContains('customer:package-requests:manage', $abilities);
        $this->assertContains('payments:read', $abilities);
        $this->assertNotContains('payments:collect', $abilities);
    }

    public function test_noc_can_read_payment_history_but_cannot_post_a_collection(): void
    {
        $noc = Role::findOrCreate('NOC', 'web');
        $staff = User::factory()->create([
            'email' => 'android.noc.payments@example.test',
            'password' => Hash::make('noc-password'),
        ]);
        $staff->assignRole($noc);

        $customer = CustomersInfo::create([
            'customer_unique_id' => 'NOC-PAYMENT-READ-001',
            'customer_name' => 'NOC Payment Read Customer',
            'mobile' => '01700000004',
            'status' => 'active',
            'disable_count' => 0,
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $staff->email,
            'password' => 'noc-password',
        ])->assertOk();

        $abilities = $login->json('abilities');
        $this->assertContains('payments:read', $abilities);
        $this->assertNotContains('payments:collect', $abilities);
        $token = $login->json('access_token');

        $this->withToken($token)
            ->getJson('/api/v1/collections?customer_id='.$customer->customer_unique_id)
            ->assertOk();

        $this->withToken($token)
            ->postJson('/api/v1/collections', [])
            ->assertForbidden();

        $this->assertDatabaseCount('collection_summaries', 0);
    }

    public function test_staff_with_manage_permission_keeps_package_request_update_access(): void
    {
        $manage = Permission::findOrCreate('manage-purchase-requests', 'web');
        $role = Role::findOrCreate('Manager', 'web');
        $role->givePermissionTo($manage);
        $staff = User::factory()->create([
            'email' => 'android.package.manager@example.test',
            'password' => Hash::make('manager-password'),
        ]);
        $staff->assignRole($role);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $staff->email,
            'password' => 'manager-password',
        ])->assertOk();
        $abilities = $login->json('abilities');
        $this->assertContains('customer:package-requests:read', $abilities);
        $this->assertContains('customer:package-requests:manage', $abilities);

        $customer = CustomersInfo::create([
            'customer_unique_id' => 'NOC-MANAGER-CUSTOMER-001',
            'customer_name' => 'Package Manager Customer',
            'mobile' => '01700000003',
            'status' => 'active',
            'disable_count' => 0,
        ]);
        $package = PackageList::create([
            'package' => 'NOC-MANAGER-PACKAGE-001',
            'price' => 600,
            'show_on_site' => true,
        ]);
        $request = CustomerPackageChangeRequest::create([
            'customer_id' => $customer->id,
            'requested_package_id' => $package->id,
            'requested_package_name' => $package->package,
            'requested_monthly_price' => $package->price,
            'status' => 'pending',
        ]);

        $this->withToken($login->json('access_token'))
            ->getJson('/api/v1/customer-package-change-requests')
            ->assertOk();

        $this->withToken($login->json('access_token'))
            ->patchJson('/api/v1/customer-package-change-requests/'.$request->id, [
                'status' => 'reviewing',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'reviewing');
    }

    public function test_noc_can_read_package_queue_but_cannot_update_requests(): void
    {
        $noc = Role::findOrCreate('NOC', 'web');
        $staff = User::factory()->create([
            'email' => 'android.noc.readonly@example.test',
            'password' => Hash::make('noc-password'),
        ]);
        $staff->assignRole($noc);
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $staff->email,
            'password' => 'noc-password',
        ])->assertOk();
        $token = $login->json('access_token');

        $customer = CustomersInfo::create([
            'customer_unique_id' => 'NOC-READONLY-CUSTOMER-001',
            'customer_name' => 'NOC Readonly Customer',
            'mobile' => '01700000002',
            'status' => 'active',
            'disable_count' => 0,
        ]);
        $package = PackageList::create([
            'package' => 'NOC-READONLY-PACKAGE-001',
            'price' => 500,
            'show_on_site' => true,
        ]);
        $request = CustomerPackageChangeRequest::create([
            'customer_id' => $customer->id,
            'requested_package_id' => $package->id,
            'requested_package_name' => $package->package,
            'requested_monthly_price' => $package->price,
            'status' => 'pending',
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/customer-package-change-requests')
            ->assertOk();

        $this->withToken($token)
            ->patchJson('/api/v1/customer-package-change-requests/'.$request->id, [
                'status' => 'reviewing',
            ])
            ->assertForbidden();
    }
}
