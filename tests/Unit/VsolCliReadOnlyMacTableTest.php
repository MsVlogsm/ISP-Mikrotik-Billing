<?php

namespace Tests\Unit;

use App\Models\NetworkInventoryDevice;
use App\Services\Olt\VsolCliProvisioningService;
use RuntimeException;
use Tests\TestCase;

class VsolCliReadOnlyMacTableTest extends TestCase
{
    public function test_only_dynamic_mac_rows_for_exact_epon_pon_onu_interfaces_are_returned(): void
    {
        $output = <<<'CLI'
VLAN MAC Address Type Ports
10 0011:2233:4455 Dynamic EPON0/1:1
20 00:11:22:33:44:66 Dynamic EPON0/2:17
30 0011:2233:4455 Static EPON0/1:2
40 00:11:22:33:44:77 Dynamic GE0/1
CLI;

        $this->assertSame([
            ['vlan' => 10, 'mac' => '00:11:22:33:44:55', 'pon_port' => '1', 'onu_id' => '1'],
            ['vlan' => 20, 'mac' => '00:11:22:33:44:66', 'pon_port' => '2', 'onu_id' => '17'],
        ], VsolCliProvisioningService::parseDynamicMacTable($output));
    }

    public function test_empty_dynamic_mac_table_is_a_valid_empty_result(): void
    {
        $this->assertSame([], VsolCliProvisioningService::parseDynamicMacTable(
            "VLAN MAC Address Type Ports\nNo dynamic EPON entries"
        ));
    }

    public function test_malformed_dynamic_epon_rows_fail_closed(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('could not be parsed safely');

        VsolCliProvisioningService::parseDynamicMacTable(
            "VLAN MAC Address Type Ports\n10 001122334455 Dynamic EPON0/1:1"
        );
    }

    public function test_mac_table_command_rejects_non_vsol_devices_before_connecting(): void
    {
        $device = new NetworkInventoryDevice([
            'vendor' => 'BDCOM',
            'ip_address' => '192.0.2.10',
            'ssh_enabled' => false,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('only supported for VSOL');

        (new VsolCliProvisioningService)->readOnlyMacTable($device);
    }
}
