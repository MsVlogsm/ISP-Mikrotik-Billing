<?php

namespace App\Http\Controllers;

use App\Jobs\PollOltLiveMetricsJob;
use App\Models\NetworkBridgeFdbSnapshot;
use App\Models\NetworkInventoryDevice;
use App\Models\NetworkInventoryHealthCheck;
use App\Models\NetworkEvent;
use App\Models\OltLiveMetricPort;
use App\Models\OltLiveMetricSnapshot;
use App\Models\OltMonitoringSnapshot;
use App\Models\OltOnuCustomerMapping;
use App\Services\Olt\OltCapabilityRegistry;
use App\Services\Olt\OltLiveMetricsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class OltDashboardController extends Controller
{
    public function show(Request $request, NetworkInventoryDevice $device): View
    {
        abort_unless($device->type === 'olt', 404);

        $latestSnapshot = OltMonitoringSnapshot::where('olt_device_id', $device->id)
            ->latest('sampled_at')
            ->first();

        $latestHealth = NetworkInventoryHealthCheck::where('network_inventory_device_id', $device->id)
            ->latest('checked_at')
            ->first();

        $liveMetricSnapshot = OltLiveMetricSnapshot::where('olt_device_id', $device->id)
            ->where('poll_status', 'success')
            ->latest('sampled_at')->first();
        $latestFdbSnapshot = NetworkBridgeFdbSnapshot::query()
            ->where('network_inventory_device_id', $device->id)
            ->latest('sampled_at')
            ->first();
        $livePorts = $liveMetricSnapshot
            ? OltLiveMetricPort::where('snapshot_id', $liveMetricSnapshot->id)->orderByRaw("CASE role WHEN 'pon' THEN 0 WHEN 'uplink_ge' THEN 1 WHEN 'uplink_sfp' THEN 2 ELSE 3 END")->orderBy('if_index')->get()
            : collect();
        $liveMetrics = (array) ($liveMetricSnapshot?->metrics ?? []);
        $ponLivePorts = $livePorts->where('role', 'pon')->values();
        $uplinkLivePorts = $livePorts->filter(fn ($port) => str_starts_with((string) $port->role, 'uplink_'))->values();

        $mappingBase = OltOnuCustomerMapping::where('olt_device_id', $device->id);
        $mappingCounts = (clone $mappingBase)->selectRaw(
            "COUNT(*) as total,
             SUM(CASE WHEN status = 'online' THEN 1 ELSE 0 END) as online,
             SUM(CASE WHEN status = 'offline' THEN 1 ELSE 0 END) as offline,
             SUM(CASE WHEN status = 'unknown' OR status IS NULL THEN 1 ELSE 0 END) as unknown,
             SUM(CASE WHEN customer_id IS NOT NULL THEN 1 ELSE 0 END) as mapped_onus,
             COUNT(DISTINCT customer_id) as mapped_customers"
        )->first();

        $opmFreshMinutes = max(1, (int) config('olt_dashboard.opm_fresh_minutes', 30));
        $opmFreshCutoff = now()->subMinutes($opmFreshMinutes);
        $goodMinimum = (float) config('olt_dashboard.signal_good_min_dbm', -20);
        $warningMinimum = (float) config('olt_dashboard.signal_warning_min_dbm', -27);
        $freshOpmStats = (clone $mappingBase)
            ->where('opm_last_seen_at', '>=', $opmFreshCutoff)
            ->whereNotNull('rx_power')
            ->selectRaw(
                'COUNT(*) as rx_sample_count,
                 SUM(CASE WHEN rx_power >= ? THEN 1 ELSE 0 END) as signal_good,
                 SUM(CASE WHEN rx_power < ? AND rx_power >= ? THEN 1 ELSE 0 END) as signal_warning,
                 SUM(CASE WHEN rx_power < ? THEN 1 ELSE 0 END) as signal_critical,
                 AVG(rx_power) as avg_rx_power,
                 MIN(rx_power) as min_rx_power,
                 MAX(opm_last_seen_at) as latest_opm_at',
                [$goodMinimum, $goodMinimum, $warningMinimum, $warningMinimum]
            )
            ->first();
        $freshOpmCount = (int) ($freshOpmStats->rx_sample_count ?? 0);
        $latestOpmAt = filled($freshOpmStats?->latest_opm_at)
            ? \Illuminate\Support\Carbon::parse($freshOpmStats->latest_opm_at)
            : null;

        $stats = [
            'total' => $liveMetricSnapshot?->onu_total ?? $latestSnapshot?->onu_total ?? $device->onu_total ?? (int) ($mappingCounts->total ?? 0),
            'online' => $liveMetricSnapshot?->onu_online ?? $latestSnapshot?->onu_online ?? $device->onu_online ?? (int) ($mappingCounts->online ?? 0),
            'offline' => $liveMetricSnapshot?->onu_offline ?? $latestSnapshot?->onu_offline ?? (int) ($mappingCounts->offline ?? 0),
            'unknown' => $liveMetricSnapshot?->onu_unknown ?? $latestSnapshot?->onu_unknown ?? (int) ($mappingCounts->unknown ?? 0),
            'mapped_onus' => (int) ($mappingCounts->mapped_onus ?? 0),
            'mapping_total' => (int) ($mappingCounts->total ?? 0),
            'mapped_customers' => $liveMetricSnapshot?->mapped_customers ?? (int) ($mappingCounts->mapped_customers ?? 0),
            'rx_sample_count' => $freshOpmCount,
            'signal_good' => (int) ($freshOpmStats->signal_good ?? 0),
            'signal_warning' => (int) ($freshOpmStats->signal_warning ?? 0),
            'signal_critical' => (int) ($freshOpmStats->signal_critical ?? 0),
            'signal_no_sample' => max(0, (int) ($liveMetricSnapshot?->onu_total ?? $latestSnapshot?->onu_total ?? $device->onu_total ?? $mappingCounts->total ?? 0) - $freshOpmCount),
            'avg_rx_power' => $freshOpmStats?->avg_rx_power !== null ? round((float) $freshOpmStats->avg_rx_power, 2) : null,
            'min_rx_power' => $freshOpmStats?->min_rx_power !== null ? round((float) $freshOpmStats->min_rx_power, 2) : null,
            'avg_latency_ms' => $latestSnapshot?->avg_latency_ms ?? $device->last_latency_ms,
        ];

        $signalTotal = (int) $stats['rx_sample_count'];
        $signalPercentages = [
            'good' => $signalTotal ? round(($stats['signal_good'] / $signalTotal) * 100, 1) : 0,
            'warning' => $signalTotal ? round(($stats['signal_warning'] / $signalTotal) * 100, 1) : 0,
            'critical' => $signalTotal ? round(($stats['signal_critical'] / $signalTotal) * 100, 1) : 0,
        ];

        $historyFreshMinutes = max(10, (int) config('olt_dashboard.snapshot_interval_minutes', 5) * 2);
        $historyMissing = ! $latestSnapshot;
        $historyIsStale = $latestSnapshot && $latestSnapshot->sampled_at->lt(now()->subMinutes($historyFreshMinutes));
        $liveMetricsIsStale = ! $liveMetricSnapshot || $liveMetricSnapshot->sampled_at->lt(now()->subMinutes($historyFreshMinutes));

        $history = OltMonitoringSnapshot::where('olt_device_id', $device->id)
            ->where('sampled_at', '>=', now()->subDays(30))
            ->orderBy('sampled_at')
            ->get();

        $charts = [
            $this->buildChart(
                $history->filter(fn ($item) => $item->sampled_at->greaterThanOrEqualTo(now()->subDay())),
                'onu_online',
                'hour',
                'Hourly ONU Availability',
                'Online ONUs · Last 24 hours',
                'ONUs'
            ),
            $this->buildChart(
                $history->filter(fn ($item) => $item->sampled_at->greaterThanOrEqualTo(now()->subDays(7))),
                'onu_online',
                'day',
                'Weekly ONU Availability',
                'Online ONUs · Last 7 days',
                'ONUs'
            ),
            $this->buildChart(
                $history->filter(fn ($item) => $item->sampled_at->greaterThanOrEqualTo(now()->subDays(15)) && $item->avg_rx_power !== null),
                'avg_rx_power',
                'day',
                'Optical RX Trend',
                'Average RX · Last 15 days',
                'dBm'
            ),
            $this->buildChart(
                $history,
                'onu_offline',
                'day',
                'Monthly Offline Trend',
                'Offline ONUs · Last 30 days',
                'ONUs'
            ),
        ];

        $ponDistribution = (clone $mappingBase)
            ->whereNotNull('pon_port')
            ->selectRaw('pon_port, COUNT(*) as total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as online', ['online'])
            ->groupBy('pon_port')
            ->orderBy('pon_port')
            ->get();

        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        $onusQuery = (clone $mappingBase)->with(['customer', 'pppUser'])
            ->orderByRaw("CASE status WHEN 'online' THEN 0 WHEN 'offline' THEN 1 ELSE 2 END")
            ->orderBy('pon_port')
            ->orderBy('onu_id');

        if ($search !== '') {
            $onusQuery->where(function ($query) use ($search) {
                $query->where('onu_id', 'like', "%{$search}%")
                    ->orWhere('onu_mac', 'like', "%{$search}%")
                    ->orWhere('onu_serial', 'like', "%{$search}%")
                    ->orWhere('pon_port', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($search) {
                        $customerQuery->where('customer_unique_id', 'like', "%{$search}%")
                            ->orWhere('customer_name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('pppUser', fn ($pppQuery) => $pppQuery->where('username', 'like', "%{$search}%"));
            });
        }
        if (in_array($status, ['online', 'offline', 'unknown'], true)) {
            $onusQuery->where('status', $status);
        }

        $onus = $onusQuery->paginate(20)->withQueryString();

        $alerts = $this->buildAlerts($device, $stats, $latestSnapshot, $latestHealth, $freshOpmCount, $opmFreshMinutes, $historyFreshMinutes);

        $liveEvents = NetworkEvent::query()
            ->where('device_id', $device->id)
            ->where('source_type', 'olt-live-telemetry')
            ->whereIn('status', ['open', 'acknowledged'])
            ->latest('last_seen_at')
            ->limit(10)
            ->get();

        foreach ($liveEvents as $event) {
            $alerts[] = [
                'level' => $event->severity,
                'title' => $event->title,
                'detail' => trim(($event->message ?: 'OLT telemetry threshold triggered')
                    .' · '.strtoupper($event->status)
                    .' · '.$event->occurrences.' poll observation(s)'),
            ];
        }

        $rawCommunity = $device->getRawOriginal('snmp_community');
        $snmpVersion = strtoupper(trim((string) ($device->snmp_version ?: '2C')));
        $snmpV3Level = (string) ($device->snmp_v3_security_level ?? '');
        $snmpV3AuthConfigured = in_array($device->snmp_v3_auth_protocol, ['MD5', 'SHA', 'SHA256', 'SHA512'], true)
            && filled($device->snmp_v3_auth_passphrase);
        $snmpV3PrivacyConfigured = in_array($device->snmp_v3_privacy_protocol, ['DES', 'AES', 'AES192', 'AES256'], true)
            && filled($device->snmp_v3_privacy_passphrase);
        $snmpConfigured = $snmpVersion === '3'
            ? filled($device->snmp_v3_security_name)
                && in_array($snmpV3Level, ['noAuthNoPriv', 'authNoPriv', 'authPriv'], true)
                && ($snmpV3Level === 'noAuthNoPriv' || ($snmpV3AuthConfigured && ($snmpV3Level === 'authNoPriv' || $snmpV3PrivacyConfigured)))
            : filled($rawCommunity);
        $ddmReadings = $liveMetricSnapshot
            ? OltLiveMetricPort::query()
                ->where('snapshot_id', $liveMetricSnapshot->id)
                ->whereNotNull('ddm_source')
                ->count()
            : 0;
        $capabilityMatrix = app(OltCapabilityRegistry::class)->forDevice(
            $device,
            $latestFdbSnapshot,
            $liveMetricSnapshot,
            $latestSnapshot,
            $ddmReadings,
            $freshOpmCount
        );

        $deviceInfo = [
            'name' => $device->name,
            'ip' => $device->ip_address ?: $device->host,
            'vendor' => $device->vendor,
            'model' => $device->model,
            'firmware' => $device->firmware,
            'serial' => $device->serial_no,
            'pon_ports' => $device->pon_ports,
            'olt_type' => $device->olt_type_id,
            'snmp_port' => $device->snmp_port ?: 161,
            'snmp_version' => $device->snmp_version ?: '2C',
            'snmp_configured' => $snmpConfigured,
            'last_checked_at' => $device->last_checked_at,
            'last_latency_ms' => $device->last_latency_ms,
            'location' => $device->location,
            'health_status' => $device->health_status ?: $device->status,
            'hardware_version' => data_get($device->adapter_config, 'hardware_version'),
        ];

        return view('xlink.olt-dashboard', compact(
            'device',
            'stats',
            'latestSnapshot',
            'latestHealth',
            'latestOpmAt',
            'historyIsStale',
            'historyMissing',
            'historyFreshMinutes',
            'liveMetricsIsStale',
            'liveMetricSnapshot',
            'livePorts',
            'liveMetrics',
            'ponLivePorts',
            'uplinkLivePorts',
            'signalTotal',
            'signalPercentages',
            'charts',
            'ponDistribution',
            'onus',
            'search',
            'status',
            'freshOpmCount',
            'opmFreshMinutes',
            'alerts',
            'deviceInfo',
            'capabilityMatrix'
        ));
    }

    public function sync(NetworkInventoryDevice $device): RedirectResponse
    {
        abort_unless($device->type === 'olt', 404);

        $exitCode = Artisan::call('olt:sync-onu-mappings', ['--device' => $device->id]);
        $output = trim(Artisan::output());

        return redirect()
            ->route('network-inventory.olt.dashboard', $device)
            ->with('olt_sync_success', $exitCode === 0)
            ->with('olt_sync_message', $output !== '' ? $output : 'ONU synchronization finished without additional output.');
    }

    public function pollMetrics(NetworkInventoryDevice $device): RedirectResponse
    {
        abort_unless($device->type === 'olt', 404);

        $statusKey = PollOltLiveMetricsJob::statusKey((int) $device->id);
        $status = Cache::get($statusKey);
        if (($status['status'] ?? null) === 'running') {
            return redirect()->route('network-inventory.olt.dashboard', $device)
                ->with('olt_metrics_success', true)
                ->with('olt_metrics_message', 'A background live-metrics poll is already running. The last successful snapshot remains visible until the new poll completes.');
        }

        PollOltLiveMetricsJob::dispatch((int) $device->id)->onQueue('default');

        return redirect()->route('network-inventory.olt.dashboard', $device)
            ->with('olt_metrics_success', true)
            ->with('olt_metrics_message', 'Live metrics poll queued in the background. The last successful snapshot remains visible while the worker collects fresh read-only telemetry. Refresh this dashboard after a short wait to see the updated snapshot.');
    }

    public function pollDiagnosticsMetrics(NetworkInventoryDevice $device, OltLiveMetricsService $service): RedirectResponse
    {
        abort_unless($device->type === 'olt', 404);
        try {
            $snapshot = $service->poll($device);
            $message = 'Read-only live metrics saved at '.$snapshot->sampled_at->format('d M Y H:i:s')
                .'. '.$snapshot->onu_online.'/'.$snapshot->onu_total.' ONU online; '
                .$snapshot->pon_up.'/'.($snapshot->pon_up + $snapshot->pon_down).' PON up; '
                .$snapshot->interface_count.' interfaces in '.$snapshot->poll_duration_ms.' ms.';

            return redirect()->route('network-inventory.olt.diagnostics', $device)
                ->with('diagnostic_metrics_success', true)->with('diagnostic_metrics_message', $message);
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('network-inventory.olt.diagnostics', $device)
                ->with('diagnostic_metrics_success', false)
                ->with('diagnostic_metrics_message', 'Read-only diagnostics poll failed ('.class_basename($exception).'). Check protected server logs and the OLT read-only profile.');
        }
    }

    private function buildChart(
        Collection $snapshots,
        string $field,
        string $bucket,
        string $title,
        string $subtitle,
        string $unit
    ): array {
        $grouped = $snapshots->groupBy(function ($snapshot) use ($bucket) {
            return $bucket === 'hour'
                ? $snapshot->sampled_at->format('Y-m-d H:00')
                : $snapshot->sampled_at->format('Y-m-d');
        });

        $values = $grouped->map(function ($items) use ($field) {
            return $items->whereNotNull($field)->avg($field);
        })->filter(fn ($value) => $value !== null)->values();

        $labels = $grouped->keys()->values();
        if ($values->isEmpty()) {
            return ['title' => $title, 'subtitle' => $subtitle, 'unit' => $unit, 'points' => '', 'latest' => null, 'empty' => true];
        }

        $numeric = $values->map(fn ($value) => (float) $value);
        $minimum = (float) $numeric->min();
        $maximum = (float) $numeric->max();
        $range = max(1.0, $maximum - $minimum);
        $count = $numeric->count();
        $coordinates = [];

        foreach ($numeric as $index => $value) {
            $x = $count === 1 ? 160 : 12 + ($index * (296 / ($count - 1)));
            $y = 88 - ((($value - $minimum) / $range) * 66);
            $coordinates[] = number_format($x, 1, '.', '').','.number_format($y, 1, '.', '');
        }

        $latest = (float) $numeric->last();

        return [
            'title' => $title,
            'subtitle' => $subtitle,
            'unit' => $unit,
            'points' => implode(' ', $coordinates),
            'latest' => $latest,
            'empty' => false,
            'labels' => $labels->all(),
        ];
    }

    private function buildAlerts(
        NetworkInventoryDevice $device,
        array $stats,
        ?OltMonitoringSnapshot $snapshot,
        ?NetworkInventoryHealthCheck $health,
        int $freshOpmCount,
        int $opmFreshMinutes,
        int $historyFreshMinutes
    ): array {
        $alerts = [];

        if ($device->status === 'offline' || ($health && in_array($health->status, ['down', 'offline'], true))) {
            $alerts[] = ['level' => 'critical', 'title' => 'OLT management connection is down', 'detail' => 'The latest SNMP health check did not confirm management reachability.'];
        } elseif ($device->status !== 'online') {
            $alerts[] = ['level' => 'warning', 'title' => 'OLT status is not confirmed online', 'detail' => 'Run a read-only ONU sync or SNMP health check to refresh the device status.'];
        }

        if ((int) $stats['offline'] > 0) {
            $alerts[] = ['level' => 'warning', 'title' => number_format($stats['offline']).' ONU(s) are offline', 'detail' => 'Review offline ONU records and affected subscribers before making changes.'];
        }

        if ((int) $stats['signal_critical'] > 0) {
            $alerts[] = ['level' => 'critical', 'title' => number_format($stats['signal_critical']).' ONU(s) have critical RX power', 'detail' => 'Fresh timestamped RX readings are below '.config('olt_dashboard.signal_warning_min_dbm', -27).' dBm within the configured OPM freshness window.'];
        }

        if ((int) $stats['signal_warning'] > 0) {
            $alerts[] = ['level' => 'warning', 'title' => number_format($stats['signal_warning']).' ONU(s) have weak RX power', 'detail' => 'Check connector loss, splitter path and optical budget.'];
        }

        if (! $snapshot) {
            $alerts[] = ['level' => 'info', 'title' => 'No complete ONU inventory sync snapshot yet', 'detail' => 'Use Sync ONU to collect the first complete read-only inventory snapshot.'];
        } elseif ($snapshot->sampled_at->lt(now()->subMinutes($historyFreshMinutes))) {
            $alerts[] = ['level' => 'warning', 'title' => 'Saved ONU inventory snapshot is stale', 'detail' => 'The last complete read-only inventory sync was '.$snapshot->sampled_at->diffForHumans().'; live interface metrics and timestamped OPM readings are reported separately.'];
        }

        if ($freshOpmCount === 0) {
            $alerts[] = ['level' => 'info', 'title' => 'Fresh optical readings are unavailable', 'detail' => 'RX/TX signal analytics remain unavailable until the OLT returns timestamped OPM readings.'];
        } elseif ($freshOpmCount < (int) $stats['total']) {
            $alerts[] = ['level' => 'info', 'title' => 'Optical readings are partial', 'detail' => "{$freshOpmCount} of {$stats['total']} ONUs have RX readings within {$opmFreshMinutes} minutes."];
        }

        return $alerts;
    }
}
