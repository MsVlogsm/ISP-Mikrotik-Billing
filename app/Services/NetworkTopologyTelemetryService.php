<?php

namespace App\Services;

use App\Models\NetworkEvent;
use App\Models\NetworkInventoryDevice;
use App\Models\OltLiveMetricSnapshot;
use App\Models\OltOnuCustomerMapping;
use App\Models\RouterList;

class NetworkTopologyTelemetryService
{
    public function snapshot(): array
    {
        $devices = NetworkInventoryDevice::query()
            ->orderBy('name')
            ->get([
                'id', 'type', 'name', 'ip_address', 'host', 'status', 'health_status',
                'last_checked_at', 'model', 'vendor', 'serial_no', 'pon_ports',
                'ge_ports', 'sfp_ports', 'sfp_plus_ports',
            ]);

        $oltIds = $devices->where('type', 'olt')->pluck('id');
        $latestIds = $oltIds->isNotEmpty()
            ? OltLiveMetricSnapshot::query()
                ->whereIn('olt_device_id', $oltIds)
                ->where('poll_status', 'success')
                ->selectRaw('MAX(id) AS id')
                ->groupBy('olt_device_id')
                ->pluck('id')
            : collect();

        $snapshots = OltLiveMetricSnapshot::with('ports')
            ->whereIn('id', $latestIds)
            ->get()
            ->keyBy('olt_device_id');

        $deviceData = $devices->map(function (NetworkInventoryDevice $device) use ($snapshots): array {
            $snapshot = $snapshots->get($device->id);
            $fresh = $snapshot
                && $snapshot->sampled_at
                && $snapshot->sampled_at->greaterThanOrEqualTo(now()->subMinutes(15));

            $checkedAt = $device->last_checked_at;
            $healthFresh = $checkedAt && $checkedAt->greaterThanOrEqualTo(now()->subMinutes(15));
            $healthStatus = strtolower((string) ($device->health_status ?: $device->status));
            $status = in_array($healthStatus, ['online', 'ready', 'connected', 'up'], true) ? 'online'
                : (in_array($healthStatus, ['offline', 'down', 'failed', 'unreachable'], true) ? 'offline' : 'unknown');

            if ($device->type === 'olt' && !$healthFresh) {
                $status = $fresh ? 'online' : 'unknown';
            } elseif (!$healthFresh && $device->type !== 'olt') {
                $status = 'unknown';
            }

            return [
                'id' => (int) $device->id,
                'type' => (string) $device->type,
                'status' => $status,
                'health_status' => $healthFresh ? $healthStatus : 'stale',
                'last_checked_at' => $checkedAt?->toIso8601String(),
                'telemetry_fresh' => (bool) $fresh,
                'sampled_at' => $fresh ? $snapshot->sampled_at->toIso8601String() : null,
                'cpu_percent' => $fresh ? $snapshot->cpu_percent : null,
                'memory_percent' => $fresh ? $snapshot->memory_percent : null,
                'chassis_temp_c' => $fresh ? $snapshot->chassis_temp_c : null,
                'onu_total' => $fresh ? (int) $snapshot->onu_total : null,
                'onu_online' => $fresh ? (int) $snapshot->onu_online : null,
                'onu_offline' => $fresh ? (int) $snapshot->onu_offline : null,
                'ports' => $fresh ? $snapshot->ports->map(fn ($port) => [
                    'name' => (string) $port->interface_name,
                    'role' => (string) $port->role,
                    'status' => (string) $port->oper_status,
                    'rx_bps' => $port->in_bps !== null ? (float) $port->in_bps : null,
                    'tx_bps' => $port->out_bps !== null ? (float) $port->out_bps : null,
                    'onu_total' => (int) $port->onu_total,
                    'onu_online' => (int) $port->onu_online,
                    'avg_rx_dbm' => $port->avg_rx_dbm !== null ? (float) $port->avg_rx_dbm : null,
                    'sampled_at' => $port->sampled_at?->toIso8601String(),
                ])->values()->all() : [],
            ];
        })->keyBy('id')->all();

        $routers = RouterList::query()->orderBy('router_name')->get([
            'id', 'router_name', 'ip_address', 'action', 'last_latency_ms', 'last_checked_at',
        ])->map(fn (RouterList $router) => [
            'id' => (int) $router->id,
            'status' => $router->last_checked_at && $router->last_checked_at->greaterThanOrEqualTo(now()->subMinutes(15))
                ? (strtolower((string) $router->action) === 'connected' ? 'online' : 'offline')
                : 'unknown',
            'latency_ms' => $router->last_checked_at && $router->last_checked_at->greaterThanOrEqualTo(now()->subMinutes(15))
                ? $router->last_latency_ms : null,
            'last_checked_at' => $router->last_checked_at?->toIso8601String(),
        ])->keyBy('id')->all();

        $mappings = OltOnuCustomerMapping::with(['customer:id,reseller_id'])
            ->latest('last_seen_at')
            ->limit(500)
            ->get([
                'id', 'olt_device_id', 'customer_id', 'onu_id', 'onu_serial', 'onu_mac',
                'pon_port', 'status', 'rx_power', 'tx_power', 'last_seen_at',
            ]);

        $ponData = [];
        $onuData = [];
        foreach ($mappings as $mapping) {
            $ponRef = trim((string) ($mapping->pon_port ?: 'PON'));
            $ponKey = 'pon:'.$mapping->olt_device_id.':'.preg_replace('/[^A-Za-z0-9_.:-]/', '_', $ponRef);
            $row = $ponData[$ponKey] ?? [
                'total' => 0, 'online' => 0, 'offline' => 0, 'unknown' => 0,
                'reseller_customers' => 0,
                'olt_device_id' => (int) $mapping->olt_device_id,
                'pon_reference' => $ponRef,
            ];
            $status = strtolower(trim((string) $mapping->status));
            $status = in_array($status, ['online', 'up', 'active', 'connected', 'ready'], true) ? 'online'
                : (in_array($status, ['offline', 'down', 'failed', 'unreachable'], true) ? 'offline' : 'unknown');
            $fresh = $mapping->last_seen_at && $mapping->last_seen_at->greaterThanOrEqualTo(now()->subMinutes(15));
            if (!$fresh) $status = 'unknown';
            $row['total']++;
            $row[$status]++;
            if ($mapping->customer?->reseller_id) $row['reseller_customers']++;
            $ponData[$ponKey] = $row;

            $onuPort = null;
            $oltTelemetry = $deviceData[(int) $mapping->olt_device_id] ?? null;
            if (($oltTelemetry['telemetry_fresh'] ?? false) && preg_match('/(?:EPON\d+\/|PON\s*)?0*(\d+)$/i', $ponRef, $ponMatch)
                && preg_match('/(\d+)$/', trim((string) $mapping->onu_id), $onuMatch)) {
                $ponNumber = ltrim($ponMatch[1], '0') ?: '0';
                $onuNumber = ltrim($onuMatch[1], '0') ?: '0';
                $onuPort = collect($oltTelemetry['ports'] ?? [])->first(function (array $port) use ($ponNumber, $onuNumber): bool {
                    if (($port['role'] ?? null) !== 'onu'
                        || !preg_match('/^EPON\d+\/(\d+):(\d+)$/i', (string) ($port['name'] ?? ''), $match)) {
                        return false;
                    }

                    return (ltrim($match[1], '0') ?: '0') === $ponNumber
                        && (ltrim($match[2], '0') ?: '0') === $onuNumber;
                });
            }

            $onuData['onu:'.$mapping->id] = [
                'status' => $fresh ? $status : 'unknown',
                'scope' => $mapping->customer?->reseller_id ? 'reseller' : 'core',
                'reseller_id' => $mapping->customer?->reseller_id,
                'rx_power' => $fresh ? $mapping->rx_power : null,
                'tx_power' => $fresh ? $mapping->tx_power : null,
                'traffic_telemetry_fresh' => $onuPort !== null,
                'traffic_rx_bps' => $onuPort['rx_bps'] ?? null,
                'traffic_tx_bps' => $onuPort['tx_bps'] ?? null,
                'traffic_sampled_at' => $onuPort['sampled_at'] ?? null,
                'last_seen_at' => $mapping->last_seen_at?->toIso8601String(),
            ];
        }

        foreach ($ponData as $ponKey => $row) {
            $olt = $deviceData[$row['olt_device_id']] ?? null;
            $ponDigits = preg_match('/(\d+)\s*$/', (string) $row['pon_reference'], $match)
                ? ltrim($match[1], '0')
                : '';

            $port = $ponDigits !== ''
                ? collect($olt['ports'] ?? [])->first(function (array $port) use ($ponDigits): bool {
                    if (($port['role'] ?? null) !== 'pon'
                        || !preg_match('/(?:EPON\d+\/|PON\s*)0*(\d+)$/i', (string) ($port['name'] ?? ''), $portMatch)) {
                        return false;
                    }

                    return ltrim($portMatch[1], '0') === $ponDigits;
                })
                : null;

            $fresh = (bool) ($olt['telemetry_fresh'] ?? false) && $port !== null;
            $ponData[$ponKey] = array_merge($row, [
                'telemetry_fresh' => $fresh,
                'traffic_rx_bps' => $fresh ? $port['rx_bps'] : null,
                'traffic_tx_bps' => $fresh ? $port['tx_bps'] : null,
                'port_status' => $fresh ? $port['status'] : 'unknown',
                'avg_rx_dbm' => $fresh ? $port['avg_rx_dbm'] : null,
                'sampled_at' => $fresh ? ($olt['sampled_at'] ?? null) : null,
            ]);
        }

        $alerts = NetworkEvent::with('device:id,name')
            ->whereIn('status', ['open', 'acknowledged'])
            ->latest('last_seen_at')
            ->limit(50)
            ->get()
            ->map(fn (NetworkEvent $event) => [
                'id' => (int) $event->id,
                'device_id' => $event->device_id ? (int) $event->device_id : null,
                'device' => $event->device?->name,
                'severity' => (string) $event->severity,
                'title' => (string) $event->title,
                'message' => (string) $event->message,
                'status' => (string) $event->status,
                'last_seen_at' => $event->last_seen_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return [
            'sampled_at' => now()->toIso8601String(),
            'devices' => $deviceData,
            'routers' => $routers,
            'pons' => $ponData,
            'onus' => $onuData,
            'alerts' => $alerts,
        ];
    }
}
