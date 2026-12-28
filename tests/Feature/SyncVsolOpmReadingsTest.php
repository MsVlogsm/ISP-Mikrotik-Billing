<?php

namespace Tests\Feature;

use App\Models\CustomersInfo;
use App\Models\NetworkInventoryDevice;
use App\Models\OltOnuCustomerMapping;
use App\Models\PPPSecrets;
use App\Models\RouterList;
use App\Services\Olt\OltReadOnlyAdapterManager;
use App\Services\Olt\VsolSshOpmCollector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class SyncVsolOpmReadingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_updates_only_fresh_optical_fields_on_an_exact_existing_pon_scoped_mapping(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'VSOL OPM test',
            'vendor' => 'VSOL',
            'model' => 'V1601E04-DP',
            'firmware' => 'V1.0.2R_261019164011',
            'status' => 'online',
            'health_status' => 'online',
            'is_active' => true,
        ]);

        RouterList::create([
            'router_name' => 'OPMTestRouter',
            'ip_address' => '192.0.2.10',
            'username' => 'test-user',
            'password' => 'test-password',
            'action' => 'disconnected',
        ]);

        $ppp = PPPSecrets::create([
            'router_name' => 'OPMTestRouter',
            'username' => 'opm.customer',
            'password' => 'test-secret',
            'service' => 'pppoe',
            'profile' => 'Home',
            'status' => 'active',
            'caller_id' => '',
            'last_caller_id' => '00:11:22:33:44:55',
        ]);

        $customer = CustomersInfo::create([
            'customer_unique_id' => 'OPM0001',
            'customer_name' => 'OPM Customer',
            'status' => 'active',
            'ppp_user_id' => $ppp->id,
        ]);

        $oldSample = now()->subHours(2);
        $mapping = OltOnuCustomerMapping::create([
            'olt_device_id' => $olt->id,
            'customer_id' => $customer->id,
            'ppp_user_id' => $ppp->id,
            'onu_id' => '25',
            'pon_port' => '1',
            'onu_mac' => '00:11:22:33:44:55',
            'status' => 'online',
            'rx_power' => -26.40,
            'tx_power' => 1.70,
            'opm_source' => 'old-source',
            'opm_last_seen_at' => $oldSample,
            'notes' => 'Keep operator note.',
        ]);

        $baseOnus = [
            ['pon_port' => '1', 'onu_id' => '25', 'status' => 'online'],
        ];

        $manager = Mockery::mock(OltReadOnlyAdapterManager::class);
        $manager->shouldReceive('read')->once()->with(Mockery::on(
            fn ($device) => $device instanceof NetworkInventoryDevice && $device->id === $olt->id
        ))->andReturn([
            'ok' => true,
            'status' => 'ok',
            'meta' => ['read_only' => true, 'writes_performed' => false],
            'onus' => $baseOnus,
        ]);
        $this->app->instance(OltReadOnlyAdapterManager::class, $manager);

        $collector = Mockery::mock(VsolSshOpmCollector::class);
        $collector->shouldReceive('collect')->once()->with(Mockery::on(
            fn ($device) => $device instanceof NetworkInventoryDevice && $device->id === $olt->id
        ), $baseOnus)->andReturn([
            'ok' => true,
            'status' => 'ok',
            'message' => 'read-only OPM test',
            'onus' => [
                [
                    'pon_port' => '1',
                    'onu_id' => '25',
                    'rx_power' => -18.25,
                    'tx_power' => 2.15,
                    'opm_source' => 'vsol-cli-ssh',
                ],
                [
                    'pon_port' => '2',
                    'onu_id' => '77',
                    'rx_power' => -17.10,
                    'tx_power' => 2.05,
                    'opm_source' => 'vsol-cli-ssh',
                ],
            ],
            'meta' => ['read_only' => true, 'writes_performed' => false],
        ]);
        $this->app->instance(VsolSshOpmCollector::class, $collector);

        $this->artisan('olt:sync-opm-readings', ['--device' => $olt->id])
            ->assertExitCode(0)
            ->expectsOutputToContain('refreshed 1 existing ONU OPM mappings');

        $mapping->refresh();

        $this->assertEquals(-18.25, (float) $mapping->rx_power);
        $this->assertEquals(2.15, (float) $mapping->tx_power);
        $this->assertSame('vsol-cli-ssh', $mapping->opm_source);
        $this->assertTrue($mapping->opm_last_seen_at->greaterThan($oldSample));
        $this->assertSame($customer->id, $mapping->customer_id);
        $this->assertSame($ppp->id, $mapping->ppp_user_id);
        $this->assertSame('online', $mapping->status);
        $this->assertSame('Keep operator note.', $mapping->notes);

        $customer->refresh()->load('latestPrimaryOnuOpticalMapping.olt');
        $this->assertSame($mapping->id, $customer->latestPrimaryOnuOpticalMapping->id);
        $this->assertSame('VSOL OPM test', $customer->latestPrimaryOnuOpticalMapping->olt->name);

        $this->assertDatabaseCount('olt_onu_customer_mappings', 1);
        $this->assertDatabaseMissing('olt_onu_customer_mappings', [
            'olt_device_id' => $olt->id,
            'pon_port' => '2',
            'onu_id' => '77',
        ]);
    }

    public function test_it_does_not_write_when_snmp_inventory_is_not_verified_read_only(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'VSOL OPM unsafe test',
            'vendor' => 'VSOL',
            'model' => 'V1601E04-DP',
            'status' => 'online',
            'health_status' => 'online',
            'is_active' => true,
        ]);

        $manager = Mockery::mock(OltReadOnlyAdapterManager::class);
        $manager->shouldReceive('read')->once()->andReturn([
            'ok' => true,
            'status' => 'ok',
            'meta' => ['read_only' => false, 'writes_performed' => false],
            'onus' => [['pon_port' => '1', 'onu_id' => '25', 'status' => 'online']],
        ]);
        $this->app->instance(OltReadOnlyAdapterManager::class, $manager);

        $collector = Mockery::mock(VsolSshOpmCollector::class);
        $collector->shouldNotReceive('collect');
        $this->app->instance(VsolSshOpmCollector::class, $collector);

        $this->artisan('olt:sync-opm-readings', ['--device' => $olt->id])
            ->assertExitCode(1);

        $this->assertDatabaseCount('olt_onu_customer_mappings', 0);
    }
}
