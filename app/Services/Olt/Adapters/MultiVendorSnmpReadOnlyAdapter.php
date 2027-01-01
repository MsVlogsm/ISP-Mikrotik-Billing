<?php

namespace App\Services\Olt\Adapters;

use App\Contracts\OltReadOnlyAdapter;
use App\Models\NetworkInventoryDevice;
use App\Services\Olt\SnmpReadOnlyClient;
use Illuminate\Support\Facades\Crypt;

/**
 * Vendor-neutral, read-only SNMP adapter with model/vendor OID profiles.
 * Vendor-specific OIDs are configuration-driven; no write operation is exposed.
 */
class MultiVendorSnmpReadOnlyAdapter implements OltReadOnlyAdapter
{
    private SnmpReadOnlyClient $snmp;

    public function __construct(?SnmpReadOnlyClient $snmp = null)
    {
        $this->snmp = $snmp ?? new SnmpReadOnlyClient;
    }

    public function key(): string
    {
        return 'multivendor_snmp_readonly';
    }

    public function supports(NetworkInventoryDevice $device): bool
    {
        return $device->type === 'olt' && $this->profile($device) !== null;
    }

    public function read(NetworkInventoryDevice $device): array
    {
        $config = $this->config($device);
        $host = trim((string) ($device->ip_address ?: $device->host));
        $version = strtoupper(trim((string) ($config['version'] ?? $device->snmp_version ?? '2C')));
        $community = (string) ($config['community'] ?? $this->storedCommunity($device));
        $securityName = trim((string) ($device->snmp_v3_security_name ?? ''));
        if ($host === '') {
            return $this->fail($device, 'OLT management host/IP is not configured.');
        }
        if ($version !== '3' && $community === '') {
            return $this->fail($device, 'SNMP community is not configured for the adapter.');
        }
        if ($version === '3' && $securityName === '') {
            return $this->fail($device, 'SNMPv3 security name is not configured.');
        }

        $address = $host;
        $snmpPort = max(1, min(65535, (int) ($device->snmp_port ?: 161)));
        // PHP's SNMP extension expects host:port. The udp:host:port format is
        // for the CLI snmpget utility and can be misparsed as a DNS hostname here.
        $host = $address.':'.$snmpPort;

        $timeout = max(100000, (int) ($config['timeout_us'] ?? 1000000));
        $retries = max(0, (int) ($config['retries'] ?? 1));
        $security = [
            'security_level' => $device->snmp_v3_security_level ?? null,
            'auth_protocol' => $device->snmp_v3_auth_protocol ?? null,
            'auth_passphrase' => $device->snmp_v3_auth_passphrase ?? null,
            'privacy_protocol' => $device->snmp_v3_privacy_protocol ?? null,
            'privacy_passphrase' => $device->snmp_v3_privacy_passphrase ?? null,
            'context_name' => $device->snmp_v3_context_name ?? '',
        ];
        $credential = $version === '3' ? $securityName : $community;
        if (! $this->snmp->open($host, $version, $credential, $security, $timeout, $retries)) {
            return $this->fail($device, $this->snmp->error() ?: 'Unable to open a read-only SNMP session.');
        }

        try {
            $reportedModel = (string) $device->model;
            if (strtoupper(trim((string) $device->vendor)) === 'VSOL') {
                $liveDescription = $this->snmp->get('1.3.6.1.2.1.1.1.0');
                if ($liveDescription !== false) {
                    $reportedModel = (string) $this->clean($liveDescription);
                }
            }
            $profile = $this->profile($device, $reportedModel);
            if ($profile === null) {
                return $this->fail($device, 'No verified SNMP profile for this OLT model.');
            }

            // Keep ONU table discovery strictly bounded; failed SNMP walks must not
            // stall the sync command for every ONU column.
            $onuDefaultTimeout = strtoupper(trim((string) $device->vendor)) === 'VSOL' ? 700000 : min($timeout, 250000);
            $onuTimeout = max(100000, (int) ($config['onu_walk_timeout_us'] ?? $onuDefaultTimeout));
            $onuRetries = max(0, (int) ($config['onu_walk_retries'] ?? 0));
            $oids = $this->mergedOids($profile, $config);
            $result = [
                'ok' => false, 'status' => 'reachable',
                'message' => 'Read-only multi-vendor SNMP probe completed.',
                'device' => ['id' => $device->id, 'host' => $address, 'vendor' => $device->vendor, 'model' => $device->model, 'transport' => 'snmp', 'snmp_port' => $snmpPort, 'version' => $version],
                'onus' => [],
                'interfaces' => [],
                'meta' => ['read_only' => true, 'writes_performed' => false, 'profile' => $profile['key'], 'enterprise_oid' => $profile['enterprise_oid'], 'oid_count' => 0, 'onu_count' => 0, 'failed_oids' => [], 'oid_source' => $profile['source']],
            ];

            foreach ($oids as $name => $oid) {
                if (! is_string($oid) || ! preg_match('/^(?:\.?(?:\d+\.)*\d+)$/', trim($oid))) {
                    continue;
                }
                $value = $this->snmp->get(trim($oid));
                $result['meta']['oid_count']++;
                if ($value === false) {
                    $result['meta']['failed_oids'][] = $name;

                    continue;
                }
                $result['device'][$name] = $this->clean($value);
            }

            $result['interfaces'] = $this->discoverInterfaces($onuTimeout, $onuRetries);
            $result['meta']['interface_count'] = count($result['interfaces']);
            $result['meta']['pon_interface_count'] = count(array_filter($result['interfaces'], static fn ($i) => ($i['role'] ?? '') === 'pon'));
            $result['meta']['uplink_interface_count'] = count(array_filter($result['interfaces'], static fn ($i) => str_starts_with((string) ($i['role'] ?? ''), 'uplink_')));

            // SFP DDM is model/transceiver/firmware-specific. Only query OIDs
            // explicitly provided in this device's adapter_config; never infer
            // vendor-private OIDs from the manufacturer string.
            $sfpDdm = $this->discoverSfpDdm($config, $onuTimeout, $onuRetries);
            foreach ($result['interfaces'] as &$interface) {
                $ifIndex = (int) ($interface['if_index'] ?? 0);
                if ($ifIndex > 0 && isset($sfpDdm['ports'][$ifIndex])) {
                    $interface = array_merge($interface, $sfpDdm['ports'][$ifIndex]);
                }
            }
            unset($interface);
            $result['meta']['sfp_ddm'] = [
                'configured' => $sfpDdm['configured'],
                'ports_with_readings' => count($sfpDdm['ports']),
                'source' => $sfpDdm['configured'] ? 'snmp-configured-ddm' : null,
                'note' => $sfpDdm['configured']
                    ? 'Only explicitly configured per-device DDM OIDs were queried.'
                    : 'No SFP DDM OIDs are configured for this model/firmware/transceiver.',
            ];

            $boardMetricOids = (array) ($profile['board_metrics_oids'] ?? []);
            if ($boardMetricOids !== []) {
                $result['device']['boards'] = $this->discoverBoardMetrics($boardMetricOids, $onuTimeout, $onuRetries);
                $result['meta']['board_count'] = count($result['device']['boards']);
            }
            $framePowerOid = $profile['frame_power_oid'] ?? null;
            if (is_string($framePowerOid) && preg_match('/^\\.?\\d+(?:\\.\\d+)*$/', trim($framePowerOid))) {
                $framePower = $this->numeric($this->clean($this->snmp->get(trim($framePowerOid))));
                $result['device']['frame_power_w'] = $framePower !== null && $framePower >= 0 && $framePower < 100000
                    ? round($framePower, 2)
                    : null;
            }

            // Vendor/model-specific hardware OIDs must be explicitly configured;
            // no guessed enterprise OIDs are used for chassis metrics.
            $hardwareOids = is_array($config['hardware_oids'] ?? null) ? $config['hardware_oids'] : [];
            $hardwareAvailability = [];
            foreach (['cpu_percent', 'memory_percent', 'chassis_temp_c'] as $metric) {
                $oid = $hardwareOids[$metric] ?? null;
                $raw = is_string($oid) && preg_match('/^\.?\d+(?:\.\d+)*$/', trim($oid))
                    ? $this->snmp->get(trim($oid))
                    : false;
                $value = $raw === false ? null : $this->numeric($this->clean($raw));
                if (in_array($metric, ['cpu_percent', 'memory_percent'], true) && ($value === null || $value < 0 || $value > 100)) {
                    $value = null;
                }
                if ($metric === 'chassis_temp_c' && ($value === null || $value < -20 || $value > 150)) {
                    $value = null;
                }
                $result['device'][$metric] = $value;
                $hardwareAvailability[$metric] = $value !== null;
            }
            $result['meta']['hardware_metric_availability'] = $hardwareAvailability;

            $isBdcomP3608BProfile = ($profile['key'] ?? null) === 'bdcom_p3608b_10_1_0f_build_144727';
            $onuConfig = $isBdcomP3608BProfile
                ? (array) ($profile['onu_oids'] ?? [])
                : ($config['onu_oids'] ?? ($profile['onu_oids'] ?? []));
            if (is_array($onuConfig) && $onuConfig) {
                $requireExplicitIdentity = strtoupper(trim((string) $device->vendor)) === 'GENERIC';
                $powerDivisors = $this->resolveOnuPowerDivisors($profile, $config);
                $result['onus'] = $this->discoverOnus(
                    $onuConfig,
                    $onuTimeout,
                    $onuRetries,
                    $requireExplicitIdentity,
                    $powerDivisors
                );

                if ($isBdcomP3608BProfile) {
                    $txPowerByIfIndex = $this->readIndexedNumericValues($profile['opm_oids']['tx_power'] ?? null);
                    $rxPowerByIfIndex = $this->readIndexedNumericValues($profile['opm_oids']['rx_power'] ?? null);
                    $result['onus'] = $this->mapBdcomEponOnus(
                        $result['onus'],
                        $result['interfaces'],
                        $txPowerByIfIndex,
                        $rxPowerByIfIndex
                    );
                    $onuTotal = count($result['onus']);
                    $txCount = count(array_filter($result['onus'], static fn ($onu) => is_numeric($onu['tx_power'] ?? null)));
                    $rxCount = count(array_filter($result['onus'], static fn ($onu) => is_numeric($onu['rx_power'] ?? null)));
                    $result['meta']['opm_tx_count'] = $txCount;
                    $result['meta']['opm_rx_count'] = $rxCount;
                    $result['meta']['opm_tx_coverage'] = $onuTotal > 0
                        ? round(($txCount / $onuTotal) * 100, 1)
                        : 0;
                    $result['meta']['opm_rx_coverage'] = $onuTotal > 0
                        ? round(($rxCount / $onuTotal) * 100, 1)
                        : 0;
                    $result['meta']['opm_status'] = $onuTotal > 0 && $txCount === $onuTotal && $rxCount === $onuTotal
                        ? 'ok'
                        : (($txCount > 0 || $rxCount > 0) ? 'partial' : 'not_ready');
                    $result['meta']['opm_message'] = $txCount > 0 || $rxCount > 0
                        ? "BDCOM EPON returned ONU optical readings: TX {$txCount}/{$onuTotal}, RX {$rxCount}/{$onuTotal}; RX values use 0.1 dBm scaling."
                        : 'BDCOM EPON ONU inventory was read, but no usable optical TX or RX readings were returned.';
                }

                if (($profile['key'] ?? null) === 'huawei_ma5800_x7_v100r019c11_sph303') {
                    foreach ($result['onus'] as &$onu) {
                        $onu = $this->normalizeHuaweiOntTelemetry($onu);
                    }
                    unset($onu);

                    $interfacesByIndex = [];
                    foreach ($result['interfaces'] as $interface) {
                        $ifIndex = (int) ($interface['if_index'] ?? 0);
                        if ($ifIndex > 0 && trim((string) ($interface['description'] ?? '')) !== '') {
                            $interfacesByIndex[(string) $ifIndex] = $interface['description'];
                        }
                    }
                    foreach ($result['onus'] as &$onu) {
                        $ponIfIndex = trim((string) ($onu['pon_port'] ?? ''));
                        if ($ponIfIndex !== '' && ctype_digit($ponIfIndex)) {
                            $onu['pon_if_index'] = (int) $ponIfIndex;
                            if (isset($interfacesByIndex[$ponIfIndex])) {
                                $onu['pon_interface'] = $interfacesByIndex[$ponIfIndex];
                            }
                        }
                    }
                    unset($onu);
                }
                $result['meta']['onu_count'] = count($result['onus']);
            }

            $result['ok'] = $result['meta']['oid_count'] > 0 && count($result['meta']['failed_oids']) < $result['meta']['oid_count'];
            $result['status'] = $result['ok'] ? (empty($result['meta']['failed_oids']) ? 'ok' : 'partial') : 'unreachable';
            $result['message'] = $result['ok']
                ? 'Configured vendor OIDs returned read-only data.'
                : 'SNMP read failed or returned no configured vendor OID data. No OLT changes were made.';

            return $result;
        } finally {
            $this->snmp->close();
        }
    }

    private function profile(NetworkInventoryDevice $device, ?string $reportedModel = null): ?array
    {
        $vendor = strtoupper(trim((string) $device->vendor));
        $model = strtoupper(trim((string) ($reportedModel ?? $device->model)));
        if (
            $vendor === 'VSOL'
            && str_contains($model, 'V1600D4')
            && strtoupper(trim((string) $device->firmware)) === 'V1.0.2R'
        ) {
            return [
                'key' => 'vsol_v1600d4_auth_info_table',
                'enterprise_oid' => '1.3.6.1.4.1.37950',
                'source' => 'V-Solution V1600D4 authInfoTable; live SNMP verified on firmware V1.0.2R',
                'oids' => ['sysDescr' => '1.3.6.1.2.1.1.1.0', 'sysUpTime' => '1.3.6.1.2.1.1.3.0'],
                'onu_oids' => [
                    'pon_port' => '1.3.6.1.4.1.37950.1.1.5.12.1.12.1.2',
                    'onu_id' => '1.3.6.1.4.1.37950.1.1.5.12.1.12.1.3',
                    'llid' => '1.3.6.1.4.1.37950.1.1.5.12.1.12.1.4',
                    'status' => '1.3.6.1.4.1.37950.1.1.5.12.1.12.1.5',
                    'onu_mac' => '1.3.6.1.4.1.37950.1.1.5.12.1.12.1.6',
                ],
            ];
        }
        $profiles = [
            'BDCOM' => ['key' => 'bdcom_epon', 'enterprise_oid' => '1.3.6.1.4.1.3320.101', 'source' => 'BDCOM P3616-2TE EPON NMS MIB', 'oids' => ['sysDescr' => '1.3.6.1.2.1.1.1.0', 'sysUpTime' => '1.3.6.1.2.1.1.3.0'], 'onu_oids' => ['onu_id' => '1.3.6.1.4.1.3320.101.10.1.1.3', 'onu_vendor' => '1.3.6.1.4.1.3320.101.10.1.1.1', 'onu_model' => '1.3.6.1.4.1.3320.101.10.1.1.2', 'status' => '1.3.6.1.4.1.3320.101.10.1.1.26', 'distance' => '1.3.6.1.4.1.3320.101.10.1.1.27', 'onu_uptime' => '1.3.6.1.4.1.3320.101.10.1.1.80', 'onu_mac' => '1.3.6.1.4.1.3320.101.10.4.1.1', 'rx_power' => '1.3.6.1.4.1.3320.101.10.5.1.5', 'tx_power' => '1.3.6.1.4.1.3320.101.10.5.1.6', '__table_root' => '1.3.6.1.4.1.3320.101.10.1.1', '__column_map' => [1 => 'onu_vendor', 2 => 'onu_model', 3 => 'onu_id', 27 => 'distance']]],
            'HUAWEI' => [
                'key' => 'huawei',
                'enterprise_oid' => '1.3.6.1.4.1.2011',
                'source' => 'Huawei private MIB + standard system OIDs',
                'oids' => [
                    'sysDescr' => '1.3.6.1.2.1.1.1.0',
                    'sysUpTime' => '1.3.6.1.2.1.1.3.0',
                ],
                'onu_oids' => [],
                'onu_power_divisors' => ['tx_power' => 100, 'rx_power' => 100],
                'board_metrics_oids' => [
                    'cpu_percent' => '1.3.6.1.4.1.2011.2.6.7.1.1.2.1.5',
                    'memory_percent' => '1.3.6.1.4.1.2011.2.6.7.1.1.2.1.6',
                    'board_name' => '1.3.6.1.4.1.2011.2.6.7.1.1.2.1.7',
                    'online_state' => '1.3.6.1.4.1.2011.2.6.7.1.1.2.1.8',
                    'temperature_raw' => '1.3.6.1.4.1.2011.2.6.7.1.1.2.1.10',
                    'power_w' => '1.3.6.1.4.1.2011.2.6.7.1.1.2.1.11',
                ],
                'frame_power_oid' => '1.3.6.1.4.1.2011.2.6.7.1.1.1.1.11.0',
            ],
            'VSOL' => ['key' => 'vsol', 'enterprise_oid' => '1.3.6.1.4.1.37950', 'source' => 'VSOL V1601E/V1600D EPON authInfo2Table validated by read-only SNMP', 'oids' => ['sysDescr' => '1.3.6.1.2.1.1.1.0', 'sysUpTime' => '1.3.6.1.2.1.1.3.0'], 'onu_oids' => ['pon_port' => '1.3.6.1.4.1.37950.1.1.5.12.1.25.1.1', 'onu_id' => '1.3.6.1.4.1.37950.1.1.5.12.1.25.1.2', 'llid' => '1.3.6.1.4.1.37950.1.1.5.12.1.25.1.3', 'status' => '1.3.6.1.4.1.37950.1.1.5.12.1.25.1.4', 'onu_mac' => '1.3.6.1.4.1.37950.1.1.5.12.1.25.1.5', 'onu_type' => '1.3.6.1.4.1.37950.1.1.5.12.1.25.1.6', 'onu_model' => '1.3.6.1.4.1.37950.1.1.5.12.1.25.1.13', 'distance' => '1.3.6.1.4.1.37950.1.1.5.12.1.25.1.17', 'tx_power' => '1.3.6.1.4.1.37950.1.1.5.12.2.1.8.1.6', 'rx_power' => '1.3.6.1.4.1.37950.1.1.5.12.2.1.8.1.7']],
            'C-DATA' => ['key' => 'cdata', 'enterprise_oid' => '1.3.6.1.4.1.25355', 'source' => 'C-Data GPON profile + standard system OIDs', 'oids' => ['sysDescr' => '1.3.6.1.2.1.1.1.0', 'sysUpTime' => '1.3.6.1.2.1.1.3.0'], 'onu_oids' => ['onu_name' => '1.3.6.1.4.1.25355.3.3.1.1.1.2', 'onu_serial' => '1.3.6.1.4.1.25355.3.3.1.1.1.5', 'status' => '1.3.6.1.4.1.25355.3.3.1.1.1.11', 'tx_power' => '1.3.6.1.4.1.25355.3.3.1.1.4.1.2', 'rx_power' => '1.3.6.1.4.1.25355.3.3.1.1.4.1.1']],
            'HSGQ' => ['key' => 'hsgq', 'enterprise_oid' => null, 'source' => 'HSGQ model-specific MIB/configuration; no unverified ONU OIDs embedded', 'oids' => ['sysDescr' => '1.3.6.1.2.1.1.1.0', 'sysUpTime' => '1.3.6.1.2.1.1.3.0'], 'onu_oids' => []],
            'PHOTON' => ['key' => 'photon', 'enterprise_oid' => null, 'source' => 'PHOTON model-specific MIB/configuration', 'oids' => ['sysDescr' => '1.3.6.1.2.1.1.1.0', 'sysUpTime' => '1.3.6.1.2.1.1.3.0'], 'onu_oids' => []],
            'PYHOME' => ['key' => 'pyhome', 'enterprise_oid' => null, 'source' => 'PYHOME standard SNMP profile; exact-model private MIB not verified', 'oids' => ['sysDescr' => '1.3.6.1.2.1.1.1.0', 'sysUpTime' => '1.3.6.1.2.1.1.3.0'], 'onu_oids' => []],
            'ZTE' => ['key' => 'zte', 'enterprise_oid' => '1.3.6.1.4.1.3902', 'source' => 'ZTE ZXA10 GPON MIB; model-specific indexes supported', 'oids' => ['sysDescr' => '1.3.6.1.2.1.1.1.0', 'sysUpTime' => '1.3.6.1.2.1.1.3.0'], 'onu_oids' => ['status' => '1.3.6.1.4.1.3902.1012.4']],
            'FIBERHOME' => ['key' => 'fiberhome', 'enterprise_oid' => '1.3.6.1.4.1.5875', 'source' => 'FiberHome private MIB + standard system OIDs', 'oids' => ['sysDescr' => '1.3.6.1.2.1.1.1.0', 'sysUpTime' => '1.3.6.1.2.1.1.3.0'], 'onu_oids' => []],
            'NOKIA' => ['key' => 'nokia', 'enterprise_oid' => '1.3.6.1.4.1.637.61', 'source' => 'Nokia private MIB + standard system OIDs', 'oids' => ['sysDescr' => '1.3.6.1.2.1.1.1.0', 'sysUpTime' => '1.3.6.1.2.1.1.3.0'], 'onu_oids' => []],
            'GENERIC' => ['key' => 'generic', 'enterprise_oid' => null, 'source' => 'RFC standard system MIB', 'oids' => ['sysDescr' => '1.3.6.1.2.1.1.1.0', 'sysUpTime' => '1.3.6.1.2.1.1.3.0'], 'onu_oids' => []],
        ];
        $profile = $profiles[$vendor] ?? null;
        if ($profile === null) {
            return null;
        }

        // A family name is not enough to select a private MIB. Only enable
        // private ONU OIDs when the model is explicitly known to match the
        // profile; otherwise retain the safe standard SNMP system profile.
        $firmware = strtoupper(trim((string) $device->firmware));
        $privateMibVerified = match ($vendor) {
            'VSOL' => in_array($firmware, ['V1.0.2R'], true)
                && (str_contains($model, 'V1600D4') || str_contains($model, 'V1601E')),
            'BDCOM' => str_contains($model, 'P3616-2TE')
                || (str_contains($model, 'P3608B')
                    && str_contains($firmware, '10.1.0F')
                    && str_contains($firmware, '144727')),
            'HUAWEI' => str_contains($model, 'MA5800-X7')
                && str_contains($firmware, 'MA5800V100R019C11')
                && str_contains($firmware, 'SPH303'),
            default => false,
        };

        if ($vendor === 'BDCOM' && $privateMibVerified && str_contains($model, 'P3608B')) {
            $profile['key'] = 'bdcom_p3608b_10_1_0f_build_144727';
            $profile['enterprise_oid'] = '1.3.6.1.4.1.3320';
            $profile['source'] = 'BDCOM P3608B EPON MIB; llidOnlineInfoStatus and opModuleTxPower live verified on 10.1.0F Build 144727; opModuleRxPower is collected with bounded GETBULK';
            $profile['onu_oids'] = [
                'status_raw' => '1.3.6.1.4.1.3320.101.11.4.1.5',
            ];
            $profile['opm_oids'] = [
                'tx_power' => '1.3.6.1.4.1.3320.101.10.5.1.6',
                'rx_power' => '1.3.6.1.4.1.3320.101.10.5.1.5',
            ];
        }

        if ($vendor === 'HUAWEI' && $privateMibVerified) {
            $profile['key'] = 'huawei_ma5800_x7_v100r019c11_sph303';
            $profile['source'] = 'Huawei MA5800-X7 / V100R019C11 SPH303 HWMUSA-DEV-MIB + HUAWEI-XPON-MIB; live SNMP verified 2027-01-01';
            $profile['onu_oids'] = [
                'status' => '1.3.6.1.4.1.2011.6.128.1.1.2.46.1.15',
                'temperature_c' => '1.3.6.1.4.1.2011.6.128.1.1.2.51.1.1',
                'bias_current_ma' => '1.3.6.1.4.1.2011.6.128.1.1.2.51.1.2',
                'tx_power' => '1.3.6.1.4.1.2011.6.128.1.1.2.51.1.3',
                'rx_power' => '1.3.6.1.4.1.2011.6.128.1.1.2.51.1.4',
                'voltage_mv' => '1.3.6.1.4.1.2011.6.128.1.1.2.51.1.5',
                'olt_rx_power_raw' => '1.3.6.1.4.1.2011.6.128.1.1.2.51.1.6',
            ];
        }

        if (! $privateMibVerified) {
            $profile['key'] = strtolower($vendor).'_family_standard_only';
            $profile['enterprise_oid'] = null;
            $profile['source'] = $vendor.' family detected; private ONU MIB disabled until exact model/firmware is verified or explicit device OIDs are configured.';
            $profile['oids'] = array_intersect_key(
                (array) ($profile['oids'] ?? []),
                array_flip(['sysDescr', 'sysUpTime'])
            );
            $profile['onu_oids'] = [];
            unset($profile['board_metrics_oids'], $profile['frame_power_oid']);
        }

        return $profile;
    }

    private function mergedOids(array $profile, array $config): array
    {
        return array_merge($profile['oids'] ?? [], is_array($config['oids'] ?? null) ? $config['oids'] : []);
    }

    private function resolveOnuPowerDivisors(array $profile, array $config): array
    {
        if (($profile['key'] ?? null) === 'huawei_ma5800_x7_v100r019c11_sph303') {
            return (array) ($profile['onu_power_divisors'] ?? []);
        }

        return is_array($config['onu_power_divisors'] ?? null)
            ? $config['onu_power_divisors']
            : (array) ($profile['onu_power_divisors'] ?? []);
    }

    private function interfaceRole(string $description): string
    {
        if (preg_match('/^GPON(?:_UNI)?\s+\d+\/\d+$/i', $description)) {
            return 'pon';
        }
        if (preg_match('/^EPON\d+\/\d+$/i', $description)) {
            return 'pon';
        }
        if (preg_match('/^EPON\d+\/\d+:\d+$/i', $description)) {
            return 'onu';
        }
        if (preg_match('/^GE\d+\/\d+$/i', $description)
            || preg_match('/^GIGA(?:BIT)?ETHERNET\d+\/\d+$/i', $description)) {
            return 'uplink_ge';
        }
        if (preg_match('/^T?GIGA(?:BIT)?ETHERNET\d+\/\d+$/i', $description)
            && str_starts_with(strtoupper($description), 'T')) {
            return 'uplink_sfp';
        }
        if (preg_match('/^(XGE|10GE|SFP\+?)\d*\/\d+$/i', $description)) {
            return 'uplink_sfp';
        }

        return 'other';
    }

    private function readIndexedNumericValues(?string $baseOid): array
    {
        $baseOid = trim((string) $baseOid);
        if ($baseOid === '' || ! preg_match('/^\.?\d+(?:\.\d+)*$/', $baseOid)) {
            return [];
        }

        // Request this indexed optical column with small GETBULK batches instead of per-ONU GETs.
        $walk = $this->snmp->walk($baseOid, 5);
        if (! is_array($walk)) {
            return [];
        }

        $values = [];
        foreach ($walk as $returnedOid => $raw) {
            $index = $this->oidIndex((string) $returnedOid, $baseOid);
            if ($index === null || ! ctype_digit($index)) {
                continue;
            }

            $number = $this->numeric($this->clean($raw));
            if ($number !== null && is_finite($number)) {
                $values[$index] = $number;
            }
        }

        return $values;
    }

    /**
     * Join BDCOM EPON status rows (PON ifIndex.ONU number) to virtual ONU
     * interfaces (ifIndex), then apply the documented 0.1 dBm TX/RX scale.
     */
    private function mapBdcomEponOnus(array $onus, array $interfaces, array $txPowerByIfIndex, array $rxPowerByIfIndex = []): array
    {
        $ponPortsByIfIndex = [];
        $onuInterfacesByPortAndId = [];

        foreach ($interfaces as $interface) {
            $ifIndex = (int) ($interface['if_index'] ?? 0);
            if ($ifIndex <= 0) {
                continue;
            }

            $description = trim((string) ($interface['description'] ?? ''), " \t\n\r\0\x0B\"");
            if (preg_match('/^EPON\d+\/(\d+)$/i', $description, $matches)) {
                $ponPortsByIfIndex[(string) $ifIndex] = $matches[1];
            } elseif (preg_match('/^EPON\d+\/(\d+):(\d+)$/i', $description, $matches)) {
                $onuInterfacesByPortAndId[$matches[1].'|'.$matches[2]] = $interface;
            }
        }

        foreach ($onus as &$onu) {
            $parts = explode('.', (string) ($onu['snmp_index'] ?? ''));
            if (count($parts) !== 2 || ! ctype_digit($parts[0]) || ! ctype_digit($parts[1])) {
                $onu['pon_port'] = null;
                $onu['tx_power'] = null;
                $onu['rx_power'] = null;
                continue;
            }

            [$ponIfIndex, $onuId] = $parts;
            $ponNumber = $ponPortsByIfIndex[$ponIfIndex] ?? null;
            $onuInterface = $ponNumber !== null
                ? ($onuInterfacesByPortAndId[$ponNumber.'|'.$onuId] ?? null)
                : null;
            $onuIfIndex = (int) ($onuInterface['if_index'] ?? 0);
            $operStatus = (string) ($onuInterface['oper_status'] ?? 'unknown');
            $rawStatus = $this->numeric($onu['status_raw'] ?? null);
            $bindingStatus = match ($rawStatus !== null ? (int) $rawStatus : -1) {
                0 => 'authenticated',
                1 => 'registered',
                2 => 'deregistered',
                3 => 'discovered',
                4 => 'lost',
                5 => 'auto_configured',
                255 => 'unknown',
                default => 'unknown',
            };

            $onu['pon_if_index'] = (int) $ponIfIndex;
            $onu['pon_port'] = $ponNumber !== null ? 'EPON0/'.$ponNumber : null;
            $onu['onu_id'] = $onuId;
            $onu['onu_if_index'] = $onuIfIndex > 0 ? $onuIfIndex : null;
            $onu['oper_status'] = $operStatus;
            $onu['bdcom_binding_status'] = $bindingStatus;
            $onu['status'] = match ($bindingStatus) {
                'registered' => 'online',
                'authenticated', 'auto_configured' => $operStatus === 'up' ? 'online' : 'unknown',
                'deregistered', 'lost' => 'offline',
                default => 'unknown',
            };

            $txRaw = $onuIfIndex > 0 ? ($txPowerByIfIndex[(string) $onuIfIndex] ?? null) : null;
            $txPower = $txRaw !== null ? (float) $txRaw : null;
            $onu['tx_power'] = $txPower !== null && $txPower > 0 && $txPower <= 300
                ? round($txPower / 10, 1)
                : null;
            $rxRaw = $onuIfIndex > 0 ? ($rxPowerByIfIndex[(string) $onuIfIndex] ?? null) : null;
            $rxPower = $rxRaw !== null ? (float) $rxRaw : null;
            $onu['rx_power'] = $rxPower !== null && $rxPower >= -400 && $rxPower <= 0 && $rxPower !== -1.0
                ? round($rxPower / 10, 1)
                : null;
            if ($onu['tx_power'] !== null || $onu['rx_power'] !== null) {
                $onu['opm_source'] = 'bdcom-snmp-opmodule-optical-power';
            }

            unset($onu['status_raw']);
        }
        unset($onu);

        return $onus;
    }

    /**
     * Read the Huawei HWMUSA-DEV-MIB board table using its frame/slot index.
     * Board temperature is kept raw because the published MIB does not define
     * its unit; invalid CPU/RAM and temperature sentinels remain null.
     */
    private function discoverBoardMetrics(array $oids, int $timeout, int $retries): array
    {
        $columns = [
            'cpu_percent' => 'cpu_percent',
            'memory_percent' => 'memory_percent',
            'board_name' => 'board_name',
            'online_state' => 'online_state',
            'temperature_raw' => 'temperature_raw',
            'power_w' => 'power_w',
        ];
        $rows = [];

        foreach ($columns as $field => $oidKey) {
            $baseOid = trim((string) ($oids[$oidKey] ?? ''));
            if ($baseOid === '' || ! preg_match('/^\\.?\\d+(?:\\.\\d+)*$/', $baseOid)) {
                continue;
            }

            $walk = $this->snmp->walk($baseOid);
            if (! is_array($walk)) {
                continue;
            }

            foreach ($walk as $returnedOid => $raw) {
                $suffix = $this->oidIndex((string) $returnedOid, $baseOid);
                if ($suffix === null || ! preg_match('/^\\d+\\.\\d+$/', $suffix)) {
                    continue;
                }

                $value = $this->clean($raw);
                if ($field === 'board_name') {
                    $rows[$suffix][$field] = trim((string) $value);
                    continue;
                }

                $number = $this->numeric($value);
                if ($number === null || ! is_finite($number)) {
                    $rows[$suffix][$field] = null;
                    continue;
                }

                $rows[$suffix][$field] = match ($field) {
                    'cpu_percent', 'memory_percent' => ($number >= 0 && $number <= 100) ? round($number, 2) : null,
                    'online_state' => match ((int) $number) {
                        1 => 'online',
                        2 => 'offline',
                        3 => 'unmanageable',
                        default => 'unknown',
                    },
                    'temperature_raw' => ($number !== 2147483647.0) ? round($number, 2) : null,
                    'power_w' => ($number >= 0 && $number < 100000) ? round($number, 2) : null,
                    default => null,
                };
            }
        }

        foreach ($rows as $index => &$row) {
            [$frameIndex, $slotIndex] = array_map('intval', explode('.', $index, 2));
            $row['table_index'] = $index;
            $row['frame_index'] = $frameIndex;
            $row['slot_index'] = $slotIndex;
            $row['board_name'] = trim((string) ($row['board_name'] ?? ''));
            $row['online_state'] = $row['online_state'] ?? 'unknown';
            $row['cpu_percent'] = $row['cpu_percent'] ?? null;
            $row['memory_percent'] = $row['memory_percent'] ?? null;
            $row['temperature_raw'] = $row['temperature_raw'] ?? null;
            $row['power_w'] = $row['power_w'] ?? null;
        }
        unset($row);

        uksort($rows, static function ($left, $right) {
            [$leftFrame, $leftSlot] = array_map('intval', explode('.', $left, 2));
            [$rightFrame, $rightSlot] = array_map('intval', explode('.', $right, 2));
            return [$leftFrame, $leftSlot] <=> [$rightFrame, $rightSlot];
        });

        return array_values($rows);
    }

    private function normalizeHuaweiOntTelemetry(array $onu): array
    {
        $temperature = $this->boundedNumeric($onu['temperature_c'] ?? null, -40, 150);
        $bias = $this->boundedNumeric($onu['bias_current_ma'] ?? null, 0, 200);
        $voltageMv = $this->boundedNumeric($onu['voltage_mv'] ?? null, 0, 10000);
        $oltRxRaw = $this->boundedNumeric($onu['olt_rx_power_raw'] ?? null, 4000, 13000);

        $onu['temperature_c'] = $temperature;
        $onu['bias_current_ma'] = $bias;
        $onu['supply_voltage_v'] = $voltageMv !== null ? round($voltageMv / 1000, 3) : null;
        $onu['olt_rx_power_dbm'] = $oltRxRaw !== null
            ? round(($oltRxRaw - 10000) / 100, 2)
            : null;

        unset($onu['voltage_mv'], $onu['olt_rx_power_raw']);

        return $onu;
    }

    /** Generic interface inventory from standard IF-MIB. */
    private function discoverInterfaces(int $timeout, int $retries): array
    {
        $bases = [
            'description' => '1.3.6.1.2.1.2.2.1.2', 'oper_status' => '1.3.6.1.2.1.2.2.1.8',
            'in_octets' => '1.3.6.1.2.1.2.2.1.10', 'out_octets' => '1.3.6.1.2.1.2.2.1.16',
            'in_octets_hc' => '1.3.6.1.2.1.31.1.1.1.6', 'out_octets_hc' => '1.3.6.1.2.1.31.1.1.1.10',
            'in_errors' => '1.3.6.1.2.1.2.2.1.14', 'out_errors' => '1.3.6.1.2.1.2.2.1.20',
            'in_discards' => '1.3.6.1.2.1.2.2.1.13', 'out_discards' => '1.3.6.1.2.1.2.2.1.19',
            'in_ucast' => '1.3.6.1.2.1.2.2.1.11', 'in_nucast' => '1.3.6.1.2.1.2.2.1.12',
            'out_ucast' => '1.3.6.1.2.1.2.2.1.17', 'out_nucast' => '1.3.6.1.2.1.2.2.1.18',
        ];
        $rows = [];
        foreach ($bases as $field => $oid) {
            $walk = $this->snmp->walk($oid);
            if (! is_array($walk)) {
                continue;
            }
            foreach ($walk as $returned => $value) {
                $index = $this->oidIndex((string) $returned, $oid);
                if ($index !== null && ctype_digit($index)) {
                    $rows[$index][$field] = $this->clean($value);
                }
            }
        }
        foreach ($rows as $index => &$row) {
            $description = trim((string) ($row['description'] ?? ''), " \t\n\r\0\x0B\"");
            $role = $this->interfaceRole($description);
            $row['if_index'] = (int) $index;
            $row['description'] = $description;
            $row['role'] = $role;
            $state = trim((string) ($row['oper_status'] ?? ''));
            $row['oper_status'] = preg_match('/\b1\b/', $state) ? 'up' : (preg_match('/\b2\b/', $state) ? 'down' : 'unknown');
            $row['in_octets'] = $this->counterValue($row['in_octets_hc'] ?? $row['in_octets'] ?? null);
            $row['out_octets'] = $this->counterValue($row['out_octets_hc'] ?? $row['out_octets'] ?? null);
            foreach (['in_errors', 'out_errors', 'in_discards', 'out_discards'] as $counter) {
                $row[$counter] = $this->counterValue($row[$counter] ?? null);
            }
            $inU = $this->counterValue($row['in_ucast'] ?? null);
            $inN = $this->counterValue($row['in_nucast'] ?? null);
            $outU = $this->counterValue($row['out_ucast'] ?? null);
            $outN = $this->counterValue($row['out_nucast'] ?? null);
            $row['in_packets'] = ($inU !== null || $inN !== null) ? ($inU ?? 0) + ($inN ?? 0) : null;
            $row['out_packets'] = ($outU !== null || $outN !== null) ? ($outU ?? 0) + ($outN ?? 0) : null;
            unset($row['in_octets_hc'],$row['out_octets_hc'],$row['in_ucast'],$row['in_nucast'],$row['out_ucast'],$row['out_nucast']);
        }
        unset($row);
        ksort($rows, SORT_NUMERIC);

        return array_values($rows);
    }

    /**
     * Read configured SFP Digital Diagnostic Monitoring columns.
     *
     * adapter_config supports sfp_ddm_oids metric definitions with OID and
     * divisor, and an optional sfp_ddm_ifindex_map for composite table indexes.
     */
    private function discoverSfpDdm(array $config, int $timeout, int $retries): array
    {
        $configured = is_array($config['sfp_ddm_oids'] ?? null) ? $config['sfp_ddm_oids'] : [];
        if ($configured === []) {
            return ['configured' => $configured !== [], 'ports' => []];
        }

        $indexMap = is_array($config['sfp_ddm_ifindex_map'] ?? null) ? $config['sfp_ddm_ifindex_map'] : [];
        $allowed = [
            'tx_power_dbm' => [-40.0, 20.0],
            'temperature_c' => [-40.0, 125.0],
            'supply_voltage_v' => [0.0, 10.0],
            'laser_bias_ma' => [0.0, 200.0],
        ];
        $ports = [];

        foreach ($allowed as $metric => [$minimum, $maximum]) {
            $definition = $configured[$metric] ?? null;
            if (is_string($definition)) {
                $definition = ['oid' => $definition, 'divisor' => 1];
            }
            if (! is_array($definition)) {
                continue;
            }

            $oid = trim((string) ($definition['oid'] ?? ''));
            if (! preg_match('/^\.?\d+(?:\.\d+)*$/', $oid)) {
                continue;
            }

            $divisor = (float) ($definition['divisor'] ?? 1);
            if (! is_finite($divisor) || $divisor <= 0 || $divisor > 1000000000) {
                continue;
            }

            $walk = $this->snmp->walk($oid);
            if (! is_array($walk)) {
                continue;
            }

            foreach ($walk as $returnedOid => $raw) {
                $normalized = preg_replace('/^iso\./i', '1.', trim((string) $returnedOid)) ?? trim((string) $returnedOid);
                $normalized = ltrim($normalized, '.');
                $base = ltrim($oid, '.');
                if (! str_starts_with($normalized, $base.'.')) {
                    continue;
                }

                $suffix = substr($normalized, strlen($base) + 1);
                $ifIndex = isset($indexMap[$suffix]) ? (int) $indexMap[$suffix] : (ctype_digit($suffix) ? (int) $suffix : 0);
                if ($ifIndex <= 0) {
                    continue;
                }

                $number = $this->numeric($this->clean($raw));
                if ($number === null) {
                    continue;
                }

                $value = $number / $divisor;
                if (! is_finite($value) || $value < $minimum || $value > $maximum) {
                    continue;
                }

                $ports[$ifIndex][$metric] = round($value, 4);
                $ports[$ifIndex]['sfp_ddm_source'] = 'snmp-configured-ddm';
            }
        }

        return ['configured' => $configured !== [], 'ports' => $ports];
    }

    private function counterValue(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }
        if (preg_match('/\d+/', (string) $value, $m)) {
            return (int) $m[0];
        }

        return null;
    }

    private function normalizeOpticalPower(mixed $value, float $divisor = 1): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (preg_match('/(-?\d+(?:\.\d+)?)\s*dBm/i', (string) $value, $matches)) {
            $power = (float) $matches[1];
        } else {
            $number = $this->numeric($value);
            if ($number === null || ! is_finite($number)) {
                return null;
            }
            $power = $number / $divisor;
        }

        return is_finite($power) && $power >= -60 && $power <= 30 ? round($power, 2) : null;
    }

    private function powerDivisor(mixed $value): float
    {
        $divisor = is_numeric($value) ? (float) $value : 1.0;

        return is_finite($divisor) && $divisor > 0 && $divisor <= 1000000000 ? $divisor : 1.0;
    }

    private function numeric(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return (float) $value;
        }
        if (preg_match('/-?\\d+(?:\\.\\d+)?/', (string) $value, $m)) {
            return (float) $m[0];
        }

        return null;
    }

    private function boundedNumeric(mixed $value, float $minimum, float $maximum): ?float
    {
        $number = $this->numeric($this->clean($value));
        if ($number === null || ! is_finite($number) || $number === 2147483647.0 || $number < $minimum || $number > $maximum) {
            return null;
        }

        return round($number, 2);
    }

    private function discoverOnus(array $onuConfig, int $timeout, int $retries, bool $requireExplicitIdentity = false, array $powerDivisors = []): array
    {
        if ($requireExplicitIdentity) {
            foreach (['onu_id', 'pon_port'] as $identityField) {
                $identityOid = $onuConfig[$identityField] ?? null;
                if (! is_string($identityOid) || ! preg_match('/^\.?\d+(?:\.\d+)*$/', trim($identityOid))) {
                    return [];
                }
            }
        }

        $tables = [];
        $tableRootLoaded = false;
        $columnMap = $onuConfig['__column_map'] ?? [];

        if (isset($onuConfig['__entry_root']) && is_array($columnMap)) {
            $root = trim((string) $onuConfig['__entry_root']);
            foreach ($columnMap as $column => $field) {
                $columnOid = $root.'.'.(int) $column;
                $walk = $this->snmp->walk($columnOid);
                if (! is_array($walk)) {
                    continue;
                }
                foreach ($walk as $returnedOid => $value) {
                    $normalized = preg_replace('/^iso\\./i', '', (string) $returnedOid) ?? (string) $returnedOid;
                    $normalized = ltrim($normalized, '.');
                    if (! preg_match('/\\.([0-9]+)$/', $normalized, $m)) {
                        continue;
                    }
                    $tables[$m[1]][$field] = $this->clean($value);
                    $tableRootLoaded = true;
                }
            }
        }
        if (isset($onuConfig['__table_root']) && is_array($columnMap) && $columnMap) {
            $root = trim((string) $onuConfig['__table_root']);
            $walk = $this->snmp->walk($root);
            if (! is_array($walk)) {
                // Fall back to a small set of useful ONU columns instead of
                // abandoning discovery when the aggregate table root is unsupported.
                $onuConfig = array_intersect_key($onuConfig, array_flip([
                    'onu_id', 'onu_mac', 'status', 'distance', 'rx_power', 'tx_power', 'onu_uptime',
                ]));
                $columnMap = [];
            }
            if (is_array($walk)) {
                foreach ($walk as $returnedOid => $value) {
                    $suffix = $this->oidIndex((string) $returnedOid, $root);
                    if ($suffix === null || ! str_contains($suffix, '.')) {
                        continue;
                    }
                    [$column, $index] = explode('.', $suffix, 2);
                    $field = $columnMap[(int) $column] ?? null;
                    if ($field && $index !== '') {
                        $tables[$index][$field] = $this->clean($value);
                        $tableRootLoaded = true;
                    }
                }
            }
        }

        foreach ($onuConfig as $field => $baseOid) {
            if (str_starts_with((string) $field, '__')) {
                continue;
            }
            // The root walk already returns these columns. Avoid walking the same
            // table once per column, which can multiply SNMP latency on large OLTs.
            if ($tableRootLoaded && in_array($field, $columnMap, true)) {
                continue;
            }
            if (! is_string($field) || ! is_string($baseOid) || ! preg_match('/^(?:\\.?(?:\\d+\\.)*\\d+)$/', trim($baseOid))) {
                continue;
            }
            $walk = $this->snmp->walk(trim($baseOid));
            if (! is_array($walk)) {
                $plain = $this->snmp->walk(trim($baseOid));
                if (is_array($plain)) {
                    $walk = [];
                    foreach ($plain as $i => $value) {
                        $walk[trim($baseOid, '.').'.'.(string) $i] = $value;
                    }
                }
            }
            if (! is_array($walk)) {
                continue;
            }
            foreach ($walk as $returnedOid => $value) {
                $index = $this->oidIndex((string) $returnedOid, trim($baseOid));
                if ($index === null) {
                    continue;
                }$tables[$index][$field] = $this->clean($value);
            }
        }
        $out = [];
        foreach ($tables as $index => $row) {
            if ($requireExplicitIdentity && (! isset($row['onu_id']) || trim((string) $row['onu_id']) === '' || ! isset($row['pon_port']) || trim((string) $row['pon_port']) === '')) {
                continue;
            }
            $parts = explode('.', (string) $index);
            $row['snmp_index'] = $index;
            $row['onu_id'] = $requireExplicitIdentity ? $row['onu_id'] : ($row['onu_id'] ?? $row['id'] ?? end($parts));
            $row['onu_serial'] = $row['onu_serial'] ?? $row['serial'] ?? null;
            $row['onu_mac'] = $this->normalizeMac($row['onu_mac'] ?? $row['mac'] ?? null);
            $row['pon_port'] = $requireExplicitIdentity ? $row['pon_port'] : ($row['pon_port'] ?? $row['pon'] ?? (count($parts) > 1 ? $parts[0] : null));
            $row['status'] = $this->normalizeEponStatus($row['status'] ?? ($row['online'] ?? null));
            $row['onu_type'] = $row['onu_model'] ?? $row['onu_type'] ?? null;
            $row['rx_power'] = $this->normalizeOpticalPower($row['rx_power'] ?? $row['optical_rx'] ?? null, $this->powerDivisor($powerDivisors['rx_power'] ?? 1));
            $row['tx_power'] = $this->normalizeOpticalPower($row['tx_power'] ?? $row['optical_tx'] ?? null, $this->powerDivisor($powerDivisors['tx_power'] ?? 1));
            $row['distance_m'] = $row['distance'] ?? $row['distance_m'] ?? null;
            $out[] = $row;
        }

        return $out;
    }

    private function oidIndex(string $returned, string $base): ?string
    {
        $returned = preg_replace('/^iso\\./i', '', $returned) ?? $returned;
        $returned = ltrim($returned, '.');
        $base = ltrim($base, '.');
        $prefix = $base.'.';

        return $returned === $base ? '' : (str_starts_with($returned, $prefix) ? substr($returned, strlen($prefix)) : null);
    }

    private function clean(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return preg_replace('/^[A-Z0-9-]+:\\s*/i', '', trim($value)) ?? trim($value);
    }

    private function normalizeMac(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }$v = trim($value);
        if (preg_match('/^(?:[0-9A-Fa-f]{2}[ :.-]?){6}$/', $v)) {
            $hex = preg_replace('/[^0-9A-Fa-f]/', '', $v);

            return implode(':', str_split(strtolower($hex), 2));
        }

        return $v;
    }

    private function normalizeEponStatus(mixed $value): string
    {
        $v = strtolower(trim((string) $value));

        return match ($v) {
            '1','registered','auth success' => 'online','2','deregistered','4','lost' => 'offline','0','authenticated','3','auto_config','5','standby','' => 'unknown',default => $v
        };
    }

    private function storedCommunity(NetworkInventoryDevice $device): string
    {
        $raw = $device->getRawOriginal('snmp_community');
        if (! $raw) {
            return '';
        }try {
            return (string) Crypt::decryptString($raw);
        } catch (\Throwable) {
            return (string) $raw;
        }
    }

    private function config(NetworkInventoryDevice $device): array
    {
        $raw = $device->adapter_config;
        if (is_array($raw)) {
            return $raw;
        }if (! is_string($raw) || trim($raw) === '') {
            return [];
        } $v = json_decode($raw, true);

        return is_array($v) ? $v : [];
    }

    private function fail(NetworkInventoryDevice $device, string $message): array
    {
        return ['ok' => false, 'status' => 'not_ready', 'message' => $message, 'device' => ['id' => $device->id, 'host' => $device->ip_address ?: $device->host, 'vendor' => $device->vendor, 'model' => $device->model, 'transport' => 'snmp'], 'onus' => [], 'meta' => ['read_only' => true, 'writes_performed' => false, 'oid_count' => 0]];
    }
}