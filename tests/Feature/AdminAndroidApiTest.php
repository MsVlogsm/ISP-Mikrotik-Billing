<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\NetworkInventoryDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use App\Services\NetworkInventoryHealthProbe;
use App\Http\Controllers\MikrotikController;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminAndroidApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_with_network_permission_receives_read_only_network_scope(): void
    {
        $permission = Permission::findOrCreate('network-inventory', 'web');
        $role = Role::findOrCreate('Manager', 'web');
        $role->givePermissionTo($permission);
        $staff = User::factory()->create([
            'email' => 'network.manager@example.test',
            'password' => Hash::make('admin-password'),
        ]);
        $staff->assignRole($role);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $staff->email,
            'password' => 'admin-password',
            'device_name' => 'X-Link Android',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('abilities.0', 'api:customers:read')
            ->assertJsonPath('abilities.1', 'network:read');

        $token = $login->json('access_token');
        $this->withToken($token)
            ->getJson('/api/v1/network/olts')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->withToken($token)
            ->getJson('/api/v1/network/routers')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->withToken($token)
            ->getJson('/api/v1/network/onus')
            ->assertOk()
            ->assertJsonPath('success', true);

        $mikrotik = \Mockery::mock(MikrotikController::class);
        $mikrotik->shouldReceive('getLivePppTelemetry')->once()->andReturn([
            'status' => 'success',
            'total' => 12,
            'successful_routers' => 1,
            'router_count' => 1,
            'checked_at' => now()->toIso8601String(),
            'routers' => [
                'Router-Test' => [
                    'status' => 'connected',
                    'count' => 12,
                    'synced_at' => now()->toIso8601String(),
                ],
            ],
        ]);
        $this->app->instance(MikrotikController::class, $mikrotik);

        $this->withToken($token)
            ->getJson('/api/v1/network/traffic')
            ->assertOk()
            ->assertJsonPath('active_sessions', 12)
            ->assertJsonPath('routers.0.router_name', 'Router-Test');
    }


    public function test_staff_token_is_denied_after_its_staff_role_is_removed(): void
    {
        $role = Role::findOrCreate('Admin', 'web');
        $staff = User::factory()->create([
            'email' => 'revoked.staff@example.test',
            'password' => Hash::make('admin-password'),
        ]);
        $staff->assignRole($role);
        $token = $staff->createToken('x-link-android', ['api:customers:read'])->plainTextToken;

        $staff->removeRole($role);

        $this->withToken($token)
            ->getJson('/api/v1/customers')
            ->assertForbidden();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertForbidden();
    }


    public function test_admin_can_run_a_mocked_read_only_olt_snmp_diagnostic(): void
    {
        $permission = Permission::findOrCreate('network-inventory', 'web');
        $role = Role::findOrCreate('Manager', 'web');
        $role->givePermissionTo($permission);
        $staff = User::factory()->create([
            'email' => 'olt.diagnostic@example.test',
            'password' => Hash::make('admin-password'),
        ]);
        $staff->assignRole($role);
        $token = $staff->createToken('x-link-android', ['api:customers:read', 'network:read'])->plainTextToken;

        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'OLT Test',
            'ip_address' => '192.0.2.10',
            'snmp_community' => 'test-community',
        ]);

        $probe = \Mockery::mock(NetworkInventoryHealthProbe::class);
        $probe->shouldReceive('check')->once()->with(\Mockery::type(NetworkInventoryDevice::class))->andReturn([
            'ok' => true,
            'status' => 'online',
            'message' => 'SNMP sysUpTime responded.',
            'latency_ms' => 14,
            'protocol' => 'snmp',
            'port' => 161,
        ]);
        $this->app->instance(NetworkInventoryHealthProbe::class, $probe);

        $this->withToken($token)
            ->postJson('/api/v1/network/olts/'.$olt->id.'/diagnostics')
            ->assertOk()
            ->assertJsonPath('diagnostic.ok', true)
            ->assertJsonPath('diagnostic.protocol', 'snmp')
            ->assertJsonMissingPath('device.snmp_community');
    }

    public function test_staff_without_network_permission_cannot_read_network_inventory(): void
    {
        $role = Role::findOrCreate('Manager', 'web');
        $staff = User::factory()->create([
            'email' => 'billing.manager@example.test',
            'password' => Hash::make('admin-password'),
        ]);
        $staff->assignRole($role);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $staff->email,
            'password' => 'admin-password',
        ])->assertOk()
            ->assertJsonMissing(['network:read']);

        $token = $login->json('access_token');
        $this->withToken($token)
            ->getJson('/api/v1/network/olts')
            ->assertForbidden()
            ->assertJsonPath('success', false);
    }


    public function test_noc_with_network_permission_can_read_network_inventory_from_mobile_app(): void
    {
        $permission = Permission::findOrCreate('network-inventory', 'web');
        $role = Role::findOrCreate('NOC', 'web');
        $role->givePermissionTo($permission);
        $staff = User::factory()->create([
            'email' => 'noc.network@example.test',
            'password' => Hash::make('admin-password'),
        ]);
        $staff->assignRole($role);

        $login = $this->postJson('/api/mobile/v1/auth/login', [
            'login' => $staff->email,
            'password' => 'admin-password',
            'device_name' => 'X-Link Android',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('account_type', 'admin')
            ->assertJsonPath('abilities.1', 'network:read');

        $token = $login->json('access_token');
        $this->withToken($token)
            ->getJson('/api/v1/network/olts')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_noc_without_network_permission_cannot_read_network_inventory(): void
    {
        $networkPermissions = [
            Permission::findOrCreate('network-inventory', 'web'),
            Permission::findOrCreate('mikrotik-setup', 'web'),
            Permission::findOrCreate('view-noc-network', 'web'),
        ];
        $role = Role::findOrCreate('NOC', 'web');
        foreach ($networkPermissions as $permission) {
            $role->revokePermissionTo($permission);
        }
        $staff = User::factory()->create([
            'email' => 'noc.no-network@example.test',
            'password' => Hash::make('admin-password'),
        ]);
        $staff->assignRole($role);

        $login = $this->postJson('/api/mobile/v1/auth/login', [
            'login' => $staff->email,
            'password' => 'admin-password',
            'device_name' => 'X-Link Android',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('account_type', 'admin')
            ->assertJsonMissing(['network:read']);

        $token = $login->json('access_token');
        $this->withToken($token)
            ->getJson('/api/v1/network/olts')
            ->assertForbidden()
            ->assertJsonPath('success', false);
    }
}