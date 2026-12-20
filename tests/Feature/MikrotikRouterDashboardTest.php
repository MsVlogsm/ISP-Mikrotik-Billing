<?php

namespace Tests\Feature;

use App\Models\RouterList;
use App\Models\User;
use App\Http\Controllers\MikrotikController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MikrotikRouterDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function router(string $action = 'connected'): RouterList
    {
        return RouterList::create([
            'router_name' => 'QA-Router-Dashboard',
            'ip_address' => '192.0.2.10',
            'username' => 'readonly',
            'password' => 'test-password',
            'api_port' => 8729,
            'api_ssl' => true,
            'action' => $action,
        ]);
    }

    private function authorizedUser(): User
    {
        $user = User::factory()->create();
        $permission = Permission::findOrCreate('network-inventory', 'web');
        $user->givePermissionTo($permission);

        return $user;
    }

    private function mockRouterReads(): void
    {
        $this->mock(MikrotikController::class, function ($mock): void {
            $mock->shouldReceive('mtQuote')->andReturnUsing(fn (string $value): string => '"'.$value.'"');
            $mock->shouldReceive('checkConnection')->andReturnUsing(function (...$args): array {
                return match ($args[5] ?? '') {
                    '/system/resource/print' => [
                        'status' => true,
                        'type' => 'API',
                        'data' => [[
                            'cpu-load' => '23',
                            'cpu-count' => '2',
                            'cpu-frequency' => '1000MHz',
                            'total-memory' => '1073741824',
                            'free-memory' => '536870912',
                            'total-hdd-space' => '4294967296',
                            'free-hdd-space' => '2147483648',
                            'version' => '7.16.2 (stable)',
                            'board-name' => 'CHR',
                            'architecture-name' => 'x86_64',
                            'uptime' => '1d02:03:04',
                        ]],
                    ],
                    '/system/identity/print' => ['status' => true, 'type' => 'API', 'data' => [['name' => 'QA-CHR']]],
                    '/interface/print' => ['status' => true, 'type' => 'API', 'data' => [[
                        'name' => 'ether1', 'type' => 'ether', 'running' => 'true', 'disabled' => 'false',
                        'mac-address' => '02:00:00:00:00:01', 'rx-byte' => '1200', 'tx-byte' => '2300',
                    ]]],
                    '/ppp/active/print' => ['status' => true, 'type' => 'API', 'data' => [[
                        'name' => 'qa-user', 'address' => '10.0.0.2', 'service' => 'pppoe',
                        'uptime' => '00:01:00', 'caller-id' => '02:00:00:00:00:02',
                    ]]],
                    '/interface/bridge/print' => ['status' => true, 'type' => 'API', 'data' => [['name' => 'bridge1']]],
                    '/interface/vlan/print' => ['status' => true, 'type' => 'API', 'data' => [['name' => 'vlan100', 'vlan-id' => '100', 'interface' => 'ether1']]],
                    '/interface/wifi/registration-table/print',
                    '/interface/wireless/registration-table/print' => ['status' => true, 'type' => 'API', 'data' => []],
                    '/interface/monitor-traffic' => ['status' => true, 'type' => 'API', 'data' => [[
                        'rx-bits-per-second' => '1000000',
                        'tx-bits-per-second' => '200000',
                    ]]],
                    default => ['status' => false, 'type' => null, 'data' => []],
                };
            });
        });
    }

    public function test_router_dashboard_renders_read_only_device_and_subscriber_telemetry(): void
    {
        $router = $this->router();
        $this->actingAs($this->authorizedUser());
        $this->mockRouterReads();

        $response = $this->get(route('network-inventory.mikrotik.dashboard', $router));

        $response->assertOk()
            ->assertSee('Router Command Center')
            ->assertSee('QA-Router-Dashboard')
            ->assertSee('Connected')
            ->assertSee('23.0%')
            ->assertSee('QA-CHR')
            ->assertSee('Active PPPoE Sessions')
            ->assertSee('qa-user')
            ->assertSee('Real-Time Traffic')
            ->assertSee('VLANs / Bridges');
    }

    public function test_router_dashboard_does_not_poll_a_router_marked_disconnected(): void
    {
        $router = $this->router('disconnected');
        $this->actingAs($this->authorizedUser());

        $controller = $this->mock(MikrotikController::class);
        $controller->shouldNotReceive('checkConnection');

        $this->get(route('network-inventory.mikrotik.dashboard', $router))
            ->assertOk()
            ->assertSee('Monitoring Disabled');
    }

    public function test_live_telemetry_rejects_an_interface_not_returned_by_routeros(): void
    {
        $router = $this->router();
        $this->actingAs($this->authorizedUser());

        $this->mock(MikrotikController::class, function ($mock): void {
            $mock->shouldReceive('checkConnection')->andReturnUsing(function (...$args): array {
                return match ($args[5] ?? '') {
                    '/system/resource/print' => ['status' => true, 'data' => [['cpu-load' => '10']]],
                    '/interface/print' => ['status' => true, 'data' => [['name' => 'ether1', 'running' => 'true']]],
                    default => ['status' => true, 'data' => []],
                };
            });
        });

        $this->getJson(route('network-inventory.mikrotik.telemetry', [
            'router' => $router,
            'interface' => 'ether1"; /system/reboot',
        ]))->assertUnprocessable()
            ->assertJsonPath('status', 'invalid_interface');
    }

    public function test_network_overview_renders_unified_device_families(): void
    {
        $this->actingAs($this->authorizedUser());

        $this->get(route('network-inventory'))
            ->assertOk()
            ->assertSee('Network Command Center')
            ->assertSee('MikroTik Routers')
            ->assertSee('OLT Devices')
            ->assertSee('ONU Inventory')
            ->assertSee('Switches')
            ->assertSee('Access Points')
            ->assertSee('Network Operations');
    }

    public function test_live_telemetry_returns_real_read_only_rate_values_for_a_known_interface(): void
    {
        $router = $this->router();
        $this->actingAs($this->authorizedUser());

        $this->mock(MikrotikController::class, function ($mock): void {
            $mock->shouldReceive('mtQuote')->andReturn('"ether1"');
            $mock->shouldReceive('checkConnection')->andReturnUsing(function (...$args): array {
                return match ($args[5] ?? '') {
                    '/system/resource/print' => ['status' => true, 'data' => [[
                        'cpu-load' => '20', 'total-memory' => '1000', 'free-memory' => '500',
                        'total-hdd-space' => '1000', 'free-hdd-space' => '500',
                    ]]],
                    '/interface/print' => ['status' => true, 'data' => [['name' => 'ether1', 'running' => 'true']]],
                    '/interface/monitor-traffic' => ['status' => true, 'data' => [[
                        'rx-bits-per-second' => '2000000', 'tx-bits-per-second' => '500000',
                    ]]],
                    '/ppp/active/print' => ['status' => true, 'data' => [['name' => 'qa-user']]],
                    default => ['status' => true, 'data' => []],
                };
            });
        });

        $this->getJson(route('network-inventory.mikrotik.telemetry', [
            'router' => $router,
            'interface' => 'ether1',
        ]))->assertOk()
            ->assertJsonPath('status', 'online')
            ->assertJsonPath('traffic.rx_bps', 2000000)
            ->assertJsonPath('traffic.tx_bps', 500000)
            ->assertJsonPath('pppoe_sessions', 1);
    }
}