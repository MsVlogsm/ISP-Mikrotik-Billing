<?php

namespace Tests\Unit;

use App\Models\NetworkInventoryDevice;
use App\Services\Olt\Adapters\MultiVendorSnmpReadOnlyAdapter;
use Tests\TestCase;

class MultiVendorSnmpReadOnlyAdapterTest extends TestCase
{
    public function test_supported_vendor_profiles_are_selected(): void
    {
        $adapter = new MultiVendorSnmpReadOnlyAdapter;
        foreach (['BDCOM', 'Huawei', 'VSOL', 'HSGQ', 'PHOTON', 'PYHOME', 'C-DATA', 'ZTE', 'FiberHome', 'Nokia', 'Generic'] as $vendor) {
            $device = new NetworkInventoryDevice(['type' => 'olt', 'vendor' => $vendor]);
            $this->assertTrue($adapter->supports($device), $vendor.' profile is not registered');
        }
    }

    public function test_vsol_v1600d4_live_sysdescr_uses_verified_auth_info_table_columns(): void
    {
        $adapter = new MultiVendorSnmpReadOnlyAdapter;
        $device = new NetworkInventoryDevice(['type' => 'olt', 'vendor' => 'VSOL', 'model' => 'V1601E04-DP', 'firmware' => 'V1.0.2R']);
        $method = new \ReflectionMethod(MultiVendorSnmpReadOnlyAdapter::class, 'profile');
        $method->setAccessible(true);
        $profile = $method->invoke($adapter, $device, 'V1600D4');

        $this->assertSame('vsol_v1600d4_auth_info_table', $profile['key']);
        $this->assertSame('1.3.6.1.4.1.37950.1.1.5.12.1.12.1.3', $profile['onu_oids']['onu_id']);
        $this->assertArrayNotHasKey('tx_power', $profile['onu_oids']);
    }

    public function test_family_match_without_exact_model_keeps_private_oids_disabled(): void
    {
        $adapter = new MultiVendorSnmpReadOnlyAdapter;
        $method = new \ReflectionMethod(MultiVendorSnmpReadOnlyAdapter::class, 'profile');

        foreach (['Huawei', 'C-DATA', 'ZTE', 'FiberHome', 'Nokia', 'PYHOME'] as $vendor) {
            $device = new NetworkInventoryDevice([
                'type' => 'olt',
                'vendor' => $vendor,
                'model' => 'Unknown '.$vendor.' OLT',
            ]);
            $profile = $method->invoke($adapter, $device);

            $this->assertNotNull($profile, $vendor.' family profile should remain available for standard IF-MIB.');
            $this->assertSame([], $profile['onu_oids'], $vendor.' private ONU MIB must not be guessed from family alone.');
            $this->assertNull($profile['enterprise_oid']);
            $this->assertSame(['sysDescr', 'sysUpTime'], array_keys($profile['oids']));
        }
    }

    public function test_bdcom_p3608b_profile_is_gated_to_the_live_verified_model_and_firmware(): void
    {
        $adapter = new MultiVendorSnmpReadOnlyAdapter;
        $method = new \ReflectionMethod(MultiVendorSnmpReadOnlyAdapter::class, 'profile');

        $known = new NetworkInventoryDevice([
            'type' => 'olt',
            'vendor' => 'BDCOM',
            'model' => 'P3608B',
            'firmware' => '10.1.0F Build 144727',
        ]);
        $unknownFirmware = new NetworkInventoryDevice([
            'type' => 'olt',
            'vendor' => 'BDCOM',
            'model' => 'P3608B',
            'firmware' => '10.1.0F Build 81296',
        ]);

        $profile = $method->invoke($adapter, $known);
        $unknownProfile = $method->invoke($adapter, $unknownFirmware);

        $this->assertSame('bdcom_p3608b_10_1_0f_build_144727', $profile['key']);
        $this->assertSame('1.3.6.1.4.1.3320', $profile['enterprise_oid']);
        $this->assertSame('1.3.6.1.4.1.3320.101.11.4.1.5', $profile['onu_oids']['status_raw']);
        $this->assertSame('1.3.6.1.4.1.3320.101.10.5.1.6', $profile['opm_oids']['tx_power']);
        $this->assertSame('bdcom_family_standard_only', $unknownProfile['key']);
        $this->assertSame([], $unknownProfile['onu_oids']);
        $this->assertNull($unknownProfile['enterprise_oid']);
    }

    public function test_bdcom_epon_status_rows_join_to_quoted_ifdescr_and_scale_tx_power(): void
    {
        $adapter = new MultiVendorSnmpReadOnlyAdapter;
        $method = new \ReflectionMethod(MultiVendorSnmpReadOnlyAdapter::class, 'mapBdcomEponOnus');

        $onus = [
            ['snmp_index' => '76.17', 'status_raw' => '5', 'status' => 'unknown'],
            ['snmp_index' => '76.18', 'status_raw' => '2', 'status' => 'offline'],
            ['snmp_index' => '76.19', 'status_raw' => '1', 'status' => 'online'],
        ];
        $interfaces = [
            ['if_index' => 76, 'description' => '"EPON0/1"', 'oper_status' => 'up'],
            ['if_index' => 113, 'description' => '"EPON0/1:17"', 'oper_status' => 'up'],
            ['if_index' => 114, 'description' => '"EPON0/1:18"', 'oper_status' => 'down'],
        ];

        $result = $method->invoke($adapter, $onus, $interfaces, ['113' => 17, '114' => 18]);

        $this->assertSame('EPON0/1', $result[0]['pon_port']);
        $this->assertSame('17', $result[0]['onu_id']);
        $this->assertSame(113, $result[0]['onu_if_index']);
        $this->assertSame('auto_configured', $result[0]['bdcom_binding_status']);
        $this->assertSame('online', $result[0]['status']);
        $this->assertSame(1.7, $result[0]['tx_power']);

        $this->assertSame('offline', $result[1]['status']);
        $this->assertSame(1.8, $result[1]['tx_power']);
        $this->assertSame('online', $result[2]['status']);
        $this->assertNull($result[2]['tx_power']);
        $this->assertArrayNotHasKey('status_raw', $result[0]);
    }

    public function test_bdcom_interface_role_recognizes_epON_and_gigaethernet_names(): void
    {
        $adapter = new MultiVendorSnmpReadOnlyAdapter;
        $method = new \ReflectionMethod(MultiVendorSnmpReadOnlyAdapter::class, 'interfaceRole');

        $this->assertSame('pon', $method->invoke($adapter, 'EPON0/1'));
        $this->assertSame('onu', $method->invoke($adapter, 'EPON0/1:17'));
        $this->assertSame('uplink_ge', $method->invoke($adapter, 'GigaEthernet0/1'));
        $this->assertSame('uplink_sfp', $method->invoke($adapter, 'TGigaEthernet0/1'));
    }

    public function test_bdcom_private_mib_requires_the_exact_p3616_2te_model(): void
    {
        $adapter = new MultiVendorSnmpReadOnlyAdapter;
        $method = new \ReflectionMethod(MultiVendorSnmpReadOnlyAdapter::class, 'profile');

        $known = new NetworkInventoryDevice(['type' => 'olt', 'vendor' => 'BDCOM', 'model' => 'P3616-2TE']);
        $unknown = new NetworkInventoryDevice(['type' => 'olt', 'vendor' => 'BDCOM', 'model' => 'BDCOM EPON OLT']);

        $knownProfile = $method->invoke($adapter, $known);
        $unknownProfile = $method->invoke($adapter, $unknown);

        $this->assertArrayHasKey('rx_power', $knownProfile['onu_oids']);
        $this->assertSame([], $unknownProfile['onu_oids']);
        $this->assertNull($unknownProfile['enterprise_oid']);
    }

    public function test_vsol_private_mib_requires_the_verified_firmware(): void
    {
        $adapter = new MultiVendorSnmpReadOnlyAdapter;
        $method = new \ReflectionMethod(MultiVendorSnmpReadOnlyAdapter::class, 'profile');

        $device = new NetworkInventoryDevice([
            'type' => 'olt',
            'vendor' => 'VSOL',
            'model' => 'V1601E04-DP',
            'firmware' => 'UNKNOWN',
        ]);

        $profile = $method->invoke($adapter, $device);

        $this->assertSame([], $profile['onu_oids']);
        $this->assertNull($profile['enterprise_oid']);
    }

    public function test_pyhome_uses_standard_snmp_without_claiming_private_onu_mib_support(): void
    {
        $adapter = new MultiVendorSnmpReadOnlyAdapter;
        $device = new NetworkInventoryDevice([
            'type' => 'olt',
            'vendor' => 'PYHOME',
            'model' => 'Unknown PYHOME OLT',
        ]);
        $method = new \ReflectionMethod(MultiVendorSnmpReadOnlyAdapter::class, 'profile');
        $profile = $method->invoke($adapter, $device);

        $this->assertTrue($adapter->supports($device));
        $this->assertSame([], $profile['onu_oids']);
        $this->assertNull($profile['enterprise_oid']);
        $this->assertSame(['sysDescr', 'sysUpTime'], array_keys($profile['oids']));
    }

    public function test_non_olt_devices_are_not_supported(): void
    {
        $adapter = new MultiVendorSnmpReadOnlyAdapter;
        $this->assertFalse($adapter->supports(new NetworkInventoryDevice(['type' => 'router', 'vendor' => 'Huawei'])));
    }

    public function test_missing_host_or_community_is_reported_without_network_write(): void
    {
        $adapter = new MultiVendorSnmpReadOnlyAdapter;
        $device = new NetworkInventoryDevice(['id' => 99, 'type' => 'olt', 'vendor' => 'Huawei']);
        $result = $adapter->read($device);
        $this->assertFalse($result['ok']);
        $this->assertTrue($result['meta']['read_only']);
        $this->assertFalse($result['meta']['writes_performed']);
    }
}