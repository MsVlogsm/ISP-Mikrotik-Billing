<?php

namespace Tests\Unit;

use App\Models\NetworkInventoryDevice;
use App\Services\Olt\Adapters\MultiVendorSnmpReadOnlyAdapter;
use App\Services\Olt\SnmpReadOnlyClient;
use Tests\TestCase;

class GenericSnmpAdapterTest extends TestCase
{
    private const IF_DESCR = '1.3.6.1.2.1.2.2.1.2';

    private const IF_STATUS = '1.3.6.1.2.1.2.2.1.8';

    private const IF_IN_OCTETS = '1.3.6.1.2.1.2.2.1.10';

    private const IF_OUT_OCTETS = '1.3.6.1.2.1.2.2.1.16';

    private const IF_IN_HC = '1.3.6.1.2.1.31.1.1.1.6';

    private const IF_OUT_HC = '1.3.6.1.2.1.31.1.1.1.10';

    public function test_generic_adapter_uses_the_selected_snmp_version_and_one_read_session_for_if_mib(): void
    {
        foreach (['1', '2C'] as $version) {
            $captured = [];
            $adapter = $this->adapter($captured, [
                self::IF_DESCR => [self::IF_DESCR.'.7' => 'STRING: GigabitEthernet1/1'],
                self::IF_STATUS => [self::IF_STATUS.'.7' => 'INTEGER: 1'],
                self::IF_IN_OCTETS => [self::IF_IN_OCTETS.'.7' => 'Counter32: 1234'],
                self::IF_OUT_OCTETS => [self::IF_OUT_OCTETS.'.7' => 'Counter32: 4321'],
            ]);
            $device = $this->genericDevice([], $version);

            $result = $adapter->read($device);

            $this->assertTrue($result['ok']);
            $this->assertSame($version, $captured['factory'][0]);
            $this->assertSame('readonly-community', $captured['factory'][2]);
            $this->assertSame('up', $result['interfaces'][0]['oper_status']);
            $this->assertSame(1234, $result['interfaces'][0]['in_octets']);
            $this->assertSame(4321, $result['interfaces'][0]['out_octets']);
            $this->assertSame(true, $result['meta']['read_only']);
            $this->assertSame(false, $result['meta']['writes_performed']);
        }
    }

    public function test_generic_adapter_configures_snmp_v3_using_saved_security_settings(): void
    {
        $captured = [];
        $adapter = $this->adapter($captured, []);
        $device = $this->genericDevice([], '3');
        $device->setAttribute('snmp_v3_security_name', 'olt-reader');
        $device->setAttribute('snmp_v3_security_level', 'authPriv');
        $device->setAttribute('snmp_v3_auth_protocol', 'SHA256');
        $device->setAttribute('snmp_v3_auth_passphrase', 'auth-secret');
        $device->setAttribute('snmp_v3_privacy_protocol', 'AES');
        $device->setAttribute('snmp_v3_privacy_passphrase', 'privacy-secret');
        $device->setAttribute('snmp_v3_context_name', 'xlink');

        $result = $adapter->read($device);

        $this->assertTrue($result['ok']);
        $this->assertSame('3', $captured['factory'][0]);
        $this->assertSame('olt-reader', $captured['factory'][2]);
        $expectedSecurity = [
            'authPriv', 'SHA256', 'auth-secret', 'AES', 'privacy-secret', 'xlink',
        ];
        $this->assertNotEmpty($captured['security']);
        foreach ($captured['security'] as $securitySettings) {
            $this->assertSame($expectedSecurity, $securitySettings);
        }
        $this->assertArrayNotHasKey('auth-secret', $result['device']);
        $this->assertArrayNotHasKey('privacy-secret', $result['device']);
    }

    public function test_if_mib_uses_32_bit_octet_counters_when_high_capacity_counters_are_unavailable(): void
    {
        $captured = [];
        $adapter = $this->adapter($captured, [
            self::IF_DESCR => [self::IF_DESCR.'.2' => 'STRING: eth0'],
            self::IF_IN_OCTETS => [self::IF_IN_OCTETS.'.2' => 'Counter32: 9876'],
            self::IF_OUT_OCTETS => [self::IF_OUT_OCTETS.'.2' => 'Counter32: 6789'],
        ]);

        $result = $adapter->read($this->genericDevice());

        $this->assertSame(9876, $result['interfaces'][0]['in_octets']);
        $this->assertSame(6789, $result['interfaces'][0]['out_octets']);
    }

    public function test_generic_custom_oid_values_must_be_numeric_oids(): void
    {
        $captured = [];
        $adapter = $this->adapter($captured, []);
        $device = $this->genericDevice([
            'oids' => ['sysName' => 'not-an-oid'],
        ]);

        $result = $adapter->read($device);

        $this->assertArrayNotHasKey('sysName', $result['device']);
        $this->assertSame(2, $result['meta']['oid_count']);
    }

    public function test_generic_onu_discovery_uses_explicit_matching_onu_id_and_pon_port_indexes(): void
    {
        $onuId = '1.3.6.1.4.1.99999.1.1';
        $ponPort = '1.3.6.1.4.1.99999.1.2';
        $rxPower = '1.3.6.1.4.1.99999.1.3';
        $txPower = '1.3.6.1.4.1.99999.1.4';
        $captured = [];
        $adapter = $this->adapter($captured, [
            $onuId => [$onuId.'.5' => 'INTEGER: 12'],
            $ponPort => [$ponPort.'.5' => 'INTEGER: 3'],
            $rxPower => [$rxPower.'.5' => 'INTEGER: -235'],
            $txPower => [$txPower.'.5' => 'STRING: (2.1 dBm)'],
        ]);
        $device = $this->genericDevice([
            'onu_oids' => [
                'onu_id' => $onuId,
                'pon_port' => $ponPort,
                'rx_power' => $rxPower,
                'tx_power' => $txPower,
            ],
            'onu_power_divisors' => ['rx_power' => 10, 'tx_power' => 10],
        ]);

        $result = $adapter->read($device);

        $this->assertCount(1, $result['onus']);
        $this->assertSame('12', (string) $result['onus'][0]['onu_id']);
        $this->assertSame('3', (string) $result['onus'][0]['pon_port']);
        $this->assertSame(-23.5, $result['onus'][0]['rx_power']);
        $this->assertSame(2.1, $result['onus'][0]['tx_power']);
    }

    public function test_generic_onu_discovery_does_not_invent_identity_from_an_index_or_unmatched_columns(): void
    {
        $onuId = '1.3.6.1.4.1.99999.2.1';
        $ponPort = '1.3.6.1.4.1.99999.2.2';
        $captured = [];
        $adapter = $this->adapter($captured, [
            $onuId => [$onuId.'.5' => 'INTEGER: 12'],
            $ponPort => [$ponPort.'.6' => 'INTEGER: 3'],
        ]);
        $device = $this->genericDevice([
            'onu_oids' => ['onu_id' => $onuId, 'pon_port' => $ponPort],
        ]);

        $result = $adapter->read($device);

        $this->assertSame([], $result['onus']);
        $this->assertSame(0, $result['meta']['onu_count']);
    }

    private function genericDevice(array $config = [], string $version = '2C'): NetworkInventoryDevice
    {
        $config = array_merge([
            'community' => 'readonly-community',
            'oids' => [
                'sysDescr' => '1.3.6.1.2.1.1.1.0',
                'sysUpTime' => '1.3.6.1.2.1.1.3.0',
            ],
        ], $config);

        return new NetworkInventoryDevice([
            'type' => 'olt',
            'vendor' => 'Generic',
            'model' => 'Generic SNMP OLT',
            'ip_address' => '192.0.2.10',
            'snmp_version' => $version,
            'adapter_config' => json_encode($config, JSON_THROW_ON_ERROR),
        ]);
    }

    private function adapter(array &$captured, array $walks): MultiVendorSnmpReadOnlyAdapter
    {
        $session = new class($captured, $walks)
        {
            public function __construct(private array &$captured, private array $walks) {}

            public function get(string $oid): string|false
            {
                return 'STRING: Generic SNMP OLT';
            }

            public function walk(string $oid): array|false
            {
                return $this->walks[$oid] ?? [];
            }

            public function setSecurity(...$arguments): bool
            {
                $this->captured['security'][] = $arguments;

                return true;
            }

            public function close(): void {}
        };

        $client = new SnmpReadOnlyClient(function (...$arguments) use (&$captured, $session) {
            $captured['factory'] = $arguments;

            return $session;
        });

        return new MultiVendorSnmpReadOnlyAdapter($client);
    }
}
