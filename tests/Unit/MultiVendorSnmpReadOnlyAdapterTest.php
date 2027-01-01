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

    public function test_huawei_ma5800_x7_profile_requires_exact_model_and_firmware_and_maps_live_verified_tables(): void
    {
        $adapter = new MultiVendorSnmpReadOnlyAdapter;
        $method = new \ReflectionMethod(MultiVendorSnmpReadOnlyAdapter::class, 'profile');
        $device = new NetworkInventoryDevice([
            'type' => 'olt',
            'vendor' => 'Huawei',
            'model' => 'MA5800-X7',
            'firmware' => 'MA5800V100R019C11 SPH303',
        ]);

        $profile = $method->invoke($adapter, $device);

        $this->assertSame('huawei_ma5800_x7_v100r019c11_sph303', $profile['key']);
        $this->assertSame('1.3.6.1.4.1.2011', $profile['enterprise_oid']);
        $this->assertSame('1.3.6.1.4.1.2011.6.128.1.1.2.51.1.1', $profile['onu_oids']['temperature_c']);
        $this->assertSame('1.3.6.1.4.1.2011.6.128.1.1.2.51.1.3', $profile['onu_oids']['tx_power']);
        $this->assertSame('1.3.6.1.4.1.2011.6.128.1.1.2.51.1.4', $profile['onu_oids']['rx_power']);
        $this->assertSame('1.3.6.1.4.1.2011.6.128.1.1.2.51.1.6', $profile['onu_oids']['olt_rx_power_raw']);
        $this->assertSame(['tx_power' => 100, 'rx_power' => 100], $profile['onu_power_divisors']);
        $this->assertSame('1.3.6.1.4.1.2011.2.6.7.1.1.2.1.5', $profile['board_metrics_oids']['cpu_percent']);
        $this->assertSame('1.3.6.1.4.1.2011.2.6.7.1.1.1.1.11.0', $profile['frame_power_oid']);
    }

    public function test_huawei_ma5800_x7_unknown_firmware_keeps_private_oids_disabled(): void
    {
        $adapter = new MultiVendorSnmpReadOnlyAdapter;
        $method = new \ReflectionMethod(MultiVendorSnmpReadOnlyAdapter::class, 'profile');
        $device = new NetworkInventoryDevice([
            'type' => 'olt',
            'vendor' => 'Huawei',
            'model' => 'MA5800-X7',
            'firmware' => 'UNKNOWN',
        ]);

        $profile = $method->invoke($adapter, $device);

        $this->assertSame('huawei_family_standard_only', $profile['key']);
        $this->assertNull($profile['enterprise_oid']);
        $this->assertSame([], $profile['onu_oids']);
        $this->assertArrayNotHasKey('board_metrics_oids', $profile);
        $this->assertArrayNotHasKey('frame_power_oid', $profile);
    }

    public function test_verified_huawei_profile_divisors_override_stale_device_config(): void
    {
        $adapter = new MultiVendorSnmpReadOnlyAdapter;
        $profileMethod = new \ReflectionMethod(MultiVendorSnmpReadOnlyAdapter::class, 'profile');
        $device = new NetworkInventoryDevice([
            'type' => 'olt',
            'vendor' => 'Huawei',
            'model' => 'MA5800-X7',
            'firmware' => 'MA5800V100R019C11 SPH303',
        ]);
        $profile = $profileMethod->invoke($adapter, $device);
        $resolveMethod = new \ReflectionMethod(MultiVendorSnmpReadOnlyAdapter::class, 'resolveOnuPowerDivisors');

        $divisors = $resolveMethod->invoke($adapter, $profile, [
            'onu_power_divisors' => ['rx_power' => 1, 'tx_power' => 1],
        ]);

        $this->assertSame(['tx_power' => 100, 'rx_power' => 100], $divisors);

        $normalizeMethod = new \ReflectionMethod(MultiVendorSnmpReadOnlyAdapter::class, 'normalizeOpticalPower');
        $this->assertSame(-18.99, $normalizeMethod->invoke($adapter, '-1899', $divisors['rx_power']));
        $this->assertSame(2.27, $normalizeMethod->invoke($adapter, '227', $divisors['tx_power']));

        $otherVendorDivisors = $resolveMethod->invoke($adapter, ['key' => 'bdcom'], [
            'onu_power_divisors' => ['rx_power' => 10, 'tx_power' => 10],
        ]);
        $this->assertSame(['rx_power' => 10, 'tx_power' => 10], $otherVendorDivisors);
    }

    public function test_huawei_ont_telemetry_converts_units_and_keeps_invalid_sentinels_null(): void
    {
        $adapter = new MultiVendorSnmpReadOnlyAdapter;
        $method = new \ReflectionMethod(MultiVendorSnmpReadOnlyAdapter::class, 'normalizeHuaweiOntTelemetry');

        $valid = $method->invoke($adapter, [
            'temperature_c' => '41',
            'bias_current_ma' => '12',
            'tx_power' => '227',
            'rx_power' => '-1899',
            'voltage_mv' => '3240',
            'olt_rx_power_raw' => '7204',
        ]);

        $this->assertSame(41.0, $valid['temperature_c']);
        $this->assertSame(12.0, $valid['bias_current_ma']);
        $this->assertSame(3.24, $valid['supply_voltage_v']);
        $this->assertSame(-27.96, $valid['olt_rx_power_dbm']);
        $this->assertArrayNotHasKey('voltage_mv', $valid);
        $this->assertArrayNotHasKey('olt_rx_power_raw', $valid);

        $invalid = $method->invoke($adapter, [
            'temperature_c' => '2147483647',
            'bias_current_ma' => '2147483647',
            'voltage_mv' => '2147483647',
            'olt_rx_power_raw' => '2147483647',
        ]);

        $this->assertNull($invalid['temperature_c']);
        $this->assertNull($invalid['bias_current_ma']);
        $this->assertNull($invalid['supply_voltage_v']);
        $this->assertNull($invalid['olt_rx_power_dbm']);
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
        $this->assertSame('1.3.6.1.4.1.3320.101.10.5.1.5', $profile['opm_oids']['rx_power']);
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

        $result = $method->invoke($adapter, $onus, $interfaces, ['113' => 17, '114' => 18], ['113' => -226, '114' => -1]);

        $this->assertSame('EPON0/1', $result[0]['pon_port']);
        $this->assertSame('17', $result[0]['onu_id']);
        $this->assertSame(113, $result[0]['onu_if_index']);
        $this->assertSame('auto_configured', $result[0]['bdcom_binding_status']);
        $this->assertSame('online', $result[0]['status']);
        $this->assertSame(1.7, $result[0]['tx_power']);
        $this->assertSame(-22.6, $result[0]['rx_power']);
        $this->assertSame('bdcom-snmp-opmodule-optical-power', $result[0]['opm_source']);

        $this->assertSame('offline', $result[1]['status']);
        $this->assertSame(1.8, $result[1]['tx_power']);
        $this->assertNull($result[1]['rx_power'], 'BDCOM -1 RX sentinel must not be exposed as -0.1 dBm.');
        $this->assertSame('online', $result[2]['status']);
        $this->assertNull($result[2]['tx_power']);
        $this->assertNull($result[2]['rx_power']);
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