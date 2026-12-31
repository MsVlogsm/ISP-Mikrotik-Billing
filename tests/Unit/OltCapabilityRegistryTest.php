<?php

namespace Tests\Unit;

use App\Models\NetworkBridgeFdbSnapshot;
use App\Models\NetworkInventoryDevice;
use App\Models\OltLiveMetricSnapshot;
use App\Models\OltMonitoringSnapshot;
use App\Services\Olt\OltCapabilityRegistry;
use Tests\TestCase;

class OltCapabilityRegistryTest extends TestCase
{
    public function test_it_marks_only_the_exact_vsol_model_and_firmware_profile_as_verified(): void
    {
        $device = $this->device([
            'vendor' => 'VSOL',
            'model' => 'V1601E04-DP',
            'firmware' => 'V1.0.2R',
        ]);

        $matrix = (new OltCapabilityRegistry)->forDevice($device);

        $this->assertSame('verified', $this->capability($matrix, 'model_profile')['status']);
        $this->assertSame('verified', $this->capability($matrix, 'onu_identity')['status']);
        $this->assertSame('not_configured', $this->capability($matrix, 'sfp_ddm')['status']);
        $this->assertSame('disabled', $this->capability($matrix, 'telnet')['status']);
    }

    public function test_a_family_match_without_the_verified_firmware_does_not_claim_verified_onu_support(): void
    {
        $device = $this->device([
            'vendor' => 'VSOL',
            'model' => 'V1601E04-DP',
            'firmware' => 'V1.0.3',
        ]);

        $matrix = (new OltCapabilityRegistry)->forDevice($device);

        $this->assertSame('profile_available', $matrix['profile_status']);
        $this->assertSame('requires_model_mib', $this->capability($matrix, 'onu_identity')['status']);
    }

    public function test_it_uses_live_snapshots_and_explicit_device_oids_for_capabilities(): void
    {
        $device = $this->device([
            'vendor' => 'VSOL',
            'model' => 'V1601E04-DP',
            'firmware' => 'V1.0.2R',
            'adapter_config' => json_encode([
                'sfp_ddm_oids' => [
                    'tx_power_dbm' => ['oid' => '1.3.6.1.4.1.99999.1.1', 'divisor' => 100],
                ],
                'hardware_oids' => [
                    'cpu_percent' => '1.3.6.1.4.1.99999.2.1',
                ],
            ], JSON_THROW_ON_ERROR),
        ]);

        $fdb = new NetworkBridgeFdbSnapshot;
        $fdb->forceFill([
            'status' => 'ok',
            'source' => 'dot1q',
            'entry_count' => 108,
            'learned_count' => 108,
        ]);

        $metrics = new OltLiveMetricSnapshot;
        $metrics->forceFill([
            'interface_count' => 16,
            'cpu_percent' => null,
            'memory_percent' => null,
            'chassis_temp_c' => null,
        ]);

        $monitoring = new OltMonitoringSnapshot;
        $monitoring->forceFill(['rx_sample_count' => 12]);

        $matrix = (new OltCapabilityRegistry)->forDevice($device, $fdb, $metrics, $monitoring, 2);

        $this->assertSame('verified', $this->capability($matrix, 'bridge_fdb')['status']);
        $this->assertSame('verified', $this->capability($matrix, 'standard_snmp')['status']);
        $this->assertSame('verified', $this->capability($matrix, 'opm')['status']);
        $this->assertSame('verified', $this->capability($matrix, 'sfp_ddm')['status']);
        $this->assertSame('configured', $this->capability($matrix, 'chassis_metrics')['status']);
    }

    public function test_unknown_vendor_requires_exact_model_mib_instead_of_claiming_family_support(): void
    {
        $device = $this->device([
            'vendor' => 'RAISECOM',
            'model' => 'ISCOM6820-EP',
            'firmware' => 'Unknown',
        ]);

        $matrix = (new OltCapabilityRegistry)->forDevice($device);

        $this->assertSame('requires_model_mib', $matrix['profile_status']);
        $this->assertSame('requires_model_mib', $this->capability($matrix, 'model_profile')['status']);
        $this->assertSame('requires_model_mib', $this->capability($matrix, 'onu_identity')['status']);
    }

    public function test_pyhome_standard_profile_does_not_claim_private_onu_identity_support(): void
    {
        $device = $this->device([
            'vendor' => 'PYHOME',
            'model' => 'Unknown PYHOME OLT',
            'firmware' => 'Unknown',
        ]);

        $matrix = (new OltCapabilityRegistry)->forDevice($device);

        $this->assertSame('profile_available', $matrix['profile_status']);
        $this->assertSame('requires_model_mib', $this->capability($matrix, 'onu_identity')['status']);
    }

    public function test_bdcom_family_name_alone_does_not_claim_private_onu_support(): void
    {
        $unknown = $this->device([
            'vendor' => 'BDCOM',
            'model' => 'BDCOM EPON OLT',
            'firmware' => 'Unknown',
        ]);
        $knownModel = $this->device([
            'vendor' => 'BDCOM',
            'model' => 'P3616-2TE',
            'firmware' => 'Unknown',
        ]);

        $registry = new OltCapabilityRegistry;

        $this->assertSame('requires_model_mib', $this->capability($registry->forDevice($unknown), 'onu_identity')['status']);
        $this->assertSame('profile_available', $this->capability($registry->forDevice($knownModel), 'onu_identity')['status']);
    }

    public function test_vsol_exact_profile_reports_configured_opm_and_chassis_oids(): void
    {
        $device = $this->device([
            'vendor' => 'VSOL',
            'model' => 'V1601E04-DP',
            'firmware' => 'V1.0.2R',
        ]);

        $matrix = (new OltCapabilityRegistry)->forDevice($device);

        $this->assertSame('configured', $this->capability($matrix, 'opm')['status']);
        $this->assertSame('configured', $this->capability($matrix, 'chassis_metrics')['status']);
    }

    public function test_snmp_v3_credentials_count_as_configured_standard_snmp_without_exposing_passphrases(): void
    {
        $device = $this->device([
            'vendor' => 'Generic',
            'model' => 'Generic SNMP OLT',
            'snmp_version' => '3',
            'snmp_community' => null,
            'snmp_v3_security_name' => 'olt-private-user',
            'snmp_v3_security_level' => 'authPriv',
            'snmp_v3_auth_protocol' => 'SHA256',
            'snmp_v3_auth_passphrase' => 'private-auth-passphrase',
            'snmp_v3_privacy_protocol' => 'AES',
            'snmp_v3_privacy_passphrase' => 'private-privacy-passphrase',
        ]);

        $item = $this->capability((new OltCapabilityRegistry)->forDevice($device), 'standard_snmp');

        $this->assertSame('configured', $item['status']);
        $this->assertStringContainsString('SNMPv3', $item['detail']);
        $this->assertStringNotContainsString('olt-private-user', $item['detail']);
        $this->assertStringNotContainsString('private-auth-passphrase', $item['detail']);
        $this->assertStringNotContainsString('private-privacy-passphrase', $item['detail']);
    }

    public function test_generic_onu_identity_requires_both_numeric_onu_id_and_pon_port_oids(): void
    {
        $registry = new OltCapabilityRegistry;
        $partial = $this->device([
            'vendor' => 'Generic',
            'model' => 'Generic SNMP OLT',
            'adapter_config' => json_encode([
                'onu_oids' => ['onu_id' => '1.3.6.1.4.1.99999.1.1', 'status' => '1.3.6.1.4.1.99999.1.3'],
            ], JSON_THROW_ON_ERROR),
        ]);
        $this->assertSame('Generic', $partial->vendor);
        $this->assertSame(['onu_id' => '1.3.6.1.4.1.99999.1.1', 'status' => '1.3.6.1.4.1.99999.1.3'], json_decode($partial->adapter_config, true)['onu_oids']);

        $complete = $this->device([
            'vendor' => 'Generic',
            'model' => 'Generic SNMP OLT',
            'adapter_config' => json_encode([
                'onu_oids' => [
                    'onu_id' => '1.3.6.1.4.1.99999.1.1',
                    'pon_port' => '1.3.6.1.4.1.99999.1.2',
                ],
            ], JSON_THROW_ON_ERROR),
        ]);

        $this->assertSame('requires_model_mib', $this->capability($registry->forDevice($partial), 'onu_identity')['status']);
        $this->assertSame('configured', $this->capability($registry->forDevice($complete), 'onu_identity')['status']);
    }


    public function test_opm_capability_uses_fresh_timestamped_sample_count_when_supplied(): void
    {
        $device = $this->device([
            'vendor' => 'VSOL',
            'model' => 'V1601E04-DP',
            'firmware' => 'V1.0.2R',
        ]);
        $historical = new OltMonitoringSnapshot;
        $historical->forceFill(['rx_sample_count' => 117]);

        $matrix = (new OltCapabilityRegistry)->forDevice($device, null, null, $historical, 0, 123);
        $opm = $this->capability($matrix, 'opm');

        $this->assertStringContainsString('123 fresh timestamped OPM readings', $opm['detail']);
        $this->assertStringNotContainsString('117 ONU RX samples', $opm['detail']);
    }

    private function device(array $attributes): NetworkInventoryDevice
    {
        $device = new NetworkInventoryDevice;
        $device->forceFill(array_merge([
            'type' => 'olt',
            'name' => 'Capability Test OLT',
            'ip_address' => '192.0.2.100',
            'snmp_community' => 'read-only',
            'snmp_version' => '2C',
            'ssh_enabled' => false,
            'username' => null,
            'password' => null,
            'adapter_config' => '{}',
        ], $attributes));

        return $device;
    }

    private function capability(array $matrix, string $key): array
    {
        foreach ($matrix['items'] as $item) {
            if ($item['key'] === $key) {
                return $item;
            }
        }

        self::fail('Capability '.$key.' was not found in the matrix.');
    }
}
