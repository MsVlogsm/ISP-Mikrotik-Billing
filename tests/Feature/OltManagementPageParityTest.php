<?php

namespace Tests\Feature;

use App\Models\NetworkInventoryDevice;
use App\Models\OltLiveMetricSnapshot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OltManagementPageParityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::findOrCreate('Super Admin', 'web');
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);
        $this->actingAs($user);
    }

    public function test_olt_list_matches_amexcess_column_order_and_retains_xlink_network_tools(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Parity Test OLT',
            'vendor' => 'VSOL',
            'model' => 'V1601E04-DP',
            'ip_address' => '192.0.2.60',
            'host' => '192.0.2.60',
            'status' => 'online',
            'health_status' => 'online',
            'pon_ports' => 4,
            'onu_total' => 123,
            'onu_online' => 114,
            'is_active' => true,
        ]);

        OltLiveMetricSnapshot::create([
            'olt_device_id' => $olt->id,
            'sampled_at' => now(),
            'uptime_seconds' => 683877,
            'cpu_percent' => 0,
            'memory_percent' => 32,
            'chassis_temp_c' => 39,
            'interface_count' => 8,
            'pon_up' => 4,
            'pon_down' => 0,
            'uplink_up' => 1,
            'uplink_down' => 0,
            'onu_total' => 123,
            'onu_online' => 114,
            'onu_offline' => 9,
            'onu_unknown' => 0,
            'mapped_customers' => 110,
            'capacity_total' => 512,
            'poll_duration_ms' => 120,
            'poll_status' => 'success',
            'metrics' => ['uptime_human' => '7d 21h 57m'],
        ]);

        $this->get(route('network-inventory.olt'))
            ->assertOk()
            ->assertSee('Manage your Optical Line Terminals')
            ->assertSee('<thead><tr><th class="sticky-col first-col">Name</th><th>IP Address</th><th>Model</th><th>Status</th><th>Temp</th><th>CPU</th><th>Uptime</th><th class="sticky-col last-col text-end">Actions</th></tr></thead>', false)
            ->assertSee('Total OLTs')
            ->assertSee('Online')
            ->assertSee('Offline')
            ->assertSee('39.00 °C')
            ->assertSee('0.00%')
            ->assertSee('7d 21h 57m')
            ->assertSee('ONU Total')
            ->assertSee('Online ONU')
            ->assertSee('Check Connection')
            ->assertSee(route('network-inventory.olt.dashboard', $olt))
            ->assertSee(route('network-inventory.olt.edit', $olt))
            ->assertSee(route('network-inventory.olt.diagnostic-check', $olt))
            ->assertSee(route('network-inventory.device.bridge-fdb', $olt))
            ->assertSee(route('network-inventory.olt.diagnostics', $olt))
            ->assertSee(route('network-inventory.olt.customers', $olt))
            ->assertSee(route('network-inventory.olt.provisioning', $olt))
            ->assertSee(route('network-inventory.devices.destroy', ['olt', $olt->id]));
    }
}
