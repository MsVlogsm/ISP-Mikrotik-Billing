<?php

namespace Tests\Feature;

use App\Http\Controllers\OltDashboardController;
use App\Models\NetworkEvent;
use App\Models\NetworkInventoryDevice;
use App\Models\OltMonitoringSnapshot;
use App\Models\OltLiveMetricSnapshot;
use App\Models\OltOnuCustomerMapping;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OltDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_olt_dashboard_displays_saved_monitoring_and_signal_data_without_live_polling(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'OLT Dashboard Test',
            'vendor' => 'VSOL',
            'model' => 'V1600D4',
            'ip_address' => '192.0.2.10',
            'snmp_port' => 161,
            'snmp_version' => '2C',
            'status' => 'online',
            'health_status' => 'online',
            'pon_ports' => 8,
            'is_active' => true,
        ]);

        OltOnuCustomerMapping::create([
            'olt_device_id' => $olt->id,
            'onu_id' => '12',
            'pon_port' => '1',
            'onu_mac' => '00:11:22:33:44:55',
            'status' => 'online',
            'rx_power' => -18.4,
            'tx_power' => 1.8,
            'opm_source' => 'test-opm',
            'opm_last_seen_at' => now(),
            'last_seen_at' => now(),
        ]);

        OltMonitoringSnapshot::create([
            'olt_device_id' => $olt->id,
            'sampled_at' => now(),
            'onu_total' => 1,
            'onu_online' => 1,
            'onu_offline' => 0,
            'onu_unknown' => 0,
            'mapped_onus' => 1,
            'mapped_customers' => 1,
            'rx_sample_count' => 1,
            'signal_good' => 1,
            'signal_warning' => 0,
            'signal_critical' => 0,
            'signal_no_sample' => 0,
            'avg_rx_power' => -18.4,
            'min_rx_power' => -18.4,
        ]);

        $user = User::factory()->create();

        $this->actingAs($user);

        $response = app(OltDashboardController::class)->show(request(), $olt);
        $this->assertSame('xlink.olt-dashboard', $response->name());

        $html = $response->render();
        $this->assertStringContainsString('OLT Dashboard Test', $html);
        $this->assertStringContainsString('ONU Signal Overview', $html);
        $this->assertStringContainsString('Discovered ONUs', $html);
        $this->assertStringContainsString('−20 dBm', $html);
        $this->assertStringContainsString('Sync ONU', $html);
        $this->assertStringContainsString('Vendor Capability Matrix', $html);
        $this->assertStringContainsString('Model MIB required', $html);
    }

    public function test_olt_dashboard_marks_valid_snmp_v3_access_as_configured(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Generic SNMPv3 Dashboard OLT',
            'vendor' => 'Generic',
            'model' => 'Generic SNMP OLT',
            'ip_address' => '192.0.2.11',
            'snmp_version' => '3',
            'snmp_v3_security_name' => 'olt-reader',
            'snmp_v3_security_level' => 'authPriv',
            'snmp_v3_auth_protocol' => 'SHA256',
            'snmp_v3_auth_passphrase' => 'dashboard-auth-secret',
            'snmp_v3_privacy_protocol' => 'AES',
            'snmp_v3_privacy_passphrase' => 'dashboard-privacy-secret',
            'status' => 'unknown',
            'health_status' => 'unknown',
        ]);

        $this->actingAs(User::factory()->create());
        $response = app(OltDashboardController::class)->show(request(), $olt);
        $html = $response->render();

        $this->assertStringContainsString('Configured · protected', $html);
        $this->assertStringContainsString('SNMP Access', $html);
        $this->assertStringNotContainsString('dashboard-auth-secret', $html);
        $this->assertStringNotContainsString('dashboard-privacy-secret', $html);
    }

    public function test_olt_dashboard_renders_offline_onu_alert_without_missing_stats_key(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'OLT Offline Alert Test',
            'vendor' => 'VSOL',
            'status' => 'online',
            'health_status' => 'online',
        ]);

        OltMonitoringSnapshot::create([
            'olt_device_id' => $olt->id,
            'sampled_at' => now(),
            'onu_total' => 3,
            'onu_online' => 2,
            'onu_offline' => 1,
            'onu_unknown' => 0,
            'mapped_onus' => 2,
            'mapped_customers' => 2,
            'rx_sample_count' => 0,
            'signal_good' => 0,
            'signal_warning' => 0,
            'signal_critical' => 0,
            'signal_no_sample' => 3,
        ]);

        $user = User::factory()->create();
        $this->actingAs($user);

        $response = app(OltDashboardController::class)->show(request(), $olt);
        $html = $response->render();

        $this->assertStringContainsString('OLT Offline Alert Test', $html);
        $this->assertStringContainsString('1 ONU(s) are offline', $html);
    }

    public function test_olt_dashboard_displays_active_live_telemetry_events_and_central_events_link(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Live Telemetry Alert Dashboard OLT',
            'status' => 'online',
            'health_status' => 'online',
        ]);

        NetworkEvent::create([
            'device_id' => $olt->id,
            'source_type' => 'olt-live-telemetry',
            'event_type' => 'olt_cpu_high',
            'severity' => 'critical',
            'title' => 'OLT CPU utilization is high: Live Telemetry Alert Dashboard OLT',
            'message' => 'CPU is 97%; configured critical is 95%.',
            'status' => 'acknowledged',
            'fingerprint' => 'olt-live:cpu:'.$olt->id,
            'occurrences' => 2,
            'first_seen_at' => now()->subMinutes(10),
            'last_seen_at' => now(),
            'acknowledged_at' => now(),
        ]);

        $this->actingAs(User::factory()->create());

        $response = app(OltDashboardController::class)->show(request(), $olt);
        $html = $response->render();

        $this->assertStringContainsString('OLT CPU utilization is high: Live Telemetry Alert Dashboard OLT', $html);
        $this->assertStringContainsString('ACKNOWLEDGED', $html);
        $this->assertStringContainsString('2 poll observation(s)', $html);
        $this->assertStringContainsString('not a count of separate incidents', $html);
        $this->assertStringContainsString('Open Events & Alerts', $html);
    }

    public function test_read_only_olt_snapshot_defaults_and_signal_fields_are_persisted(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Snapshot Test OLT',
            'status' => 'online',
        ]);

        $snapshot = OltMonitoringSnapshot::create([
            'olt_device_id' => $olt->id,
            'sampled_at' => now(),
            'onu_total' => 4,
            'onu_online' => 3,
            'onu_offline' => 1,
            'onu_unknown' => 0,
            'mapped_onus' => 2,
            'mapped_customers' => 2,
            'rx_sample_count' => 2,
            'signal_good' => 1,
            'signal_warning' => 1,
            'signal_critical' => 0,
            'signal_no_sample' => 2,
            'avg_rx_power' => -23.1,
            'min_rx_power' => -25.2,
        ]);

        $this->assertSame($olt->id, $snapshot->olt_device_id);
        $this->assertSame(4, (int) $snapshot->onu_total);
        $this->assertSame(1, (int) $snapshot->onu_offline);
        $this->assertSame(2, (int) $snapshot->signal_no_sample);
        $this->assertEquals(-23.1, (float) $snapshot->avg_rx_power);
    }

    public function test_dashboard_prefers_latest_live_metrics_for_onu_status_kpis_over_older_inventory_snapshot(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Live Metrics Source Test OLT',
            'status' => 'online',
            'health_status' => 'online',
        ]);

        OltMonitoringSnapshot::create([
            'olt_device_id' => $olt->id,
            'sampled_at' => now()->subDays(16),
            'onu_total' => 118,
            'onu_online' => 117,
            'onu_offline' => 1,
            'onu_unknown' => 0,
            'mapped_onus' => 69,
            'mapped_customers' => 67,
            'rx_sample_count' => 117,
            'signal_good' => 54,
            'signal_warning' => 57,
            'signal_critical' => 6,
            'signal_no_sample' => 1,
            'avg_rx_power' => -19.57,
        ]);

        OltLiveMetricSnapshot::create([
            'olt_device_id' => $olt->id,
            'sampled_at' => now(),
            'onu_total' => 134,
            'onu_online' => 123,
            'onu_offline' => 11,
            'onu_unknown' => 0,
            'mapped_customers' => 104,
            'poll_status' => 'success',
        ]);

        $this->actingAs(User::factory()->create());
        $response = app(OltDashboardController::class)->show(request(), $olt);
        $stats = $response->getData()['stats'];

        $this->assertSame(134, (int) $stats['total']);
        $this->assertSame(123, (int) $stats['online']);
        $this->assertSame(11, (int) $stats['offline']);
        $this->assertSame(0, (int) $stats['unknown']);
        $this->assertSame(104, (int) $stats['mapped_customers']);
    }

    public function test_dashboard_labels_saved_onu_mapping_inventory_separately_from_live_olt_population(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Distinct ONU Populations Test OLT',
            'status' => 'online',
            'health_status' => 'online',
        ]);

        OltLiveMetricSnapshot::create([
            'olt_device_id' => $olt->id,
            'sampled_at' => now(),
            'onu_total' => 134,
            'onu_online' => 123,
            'onu_offline' => 11,
            'onu_unknown' => 0,
            'poll_status' => 'success',
        ]);

        foreach (['1', '2'] as $onuId) {
            OltOnuCustomerMapping::create([
                'olt_device_id' => $olt->id,
                'onu_id' => $onuId,
                'pon_port' => '1',
                'status' => 'offline',
            ]);
        }

        $this->actingAs(User::factory()->create());
        $response = app(OltDashboardController::class)->show(request(), $olt);
        $this->assertSame(134, (int) $response->getData()['stats']['total']);
        $this->assertSame(2, $response->getData()['onus']->total());

        $html = $response->render();
        $this->assertStringContainsString('Saved ONU mapping inventory', $html);
        $this->assertStringContainsString('latest read-only OLT poll: 134 ONUs', $html);
        $this->assertStringContainsString('2 saved records', $html);
    }

    public function test_dashboard_signal_overview_uses_only_fresh_timestamped_opm_values(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Fresh OPM Source Test OLT',
            'status' => 'online',
            'health_status' => 'online',
        ]);

        OltMonitoringSnapshot::create([
            'olt_device_id' => $olt->id,
            'sampled_at' => now()->subDays(16),
            'onu_total' => 10,
            'onu_online' => 10,
            'onu_offline' => 0,
            'onu_unknown' => 0,
            'rx_sample_count' => 10,
            'signal_good' => 10,
            'signal_warning' => 0,
            'signal_critical' => 0,
            'signal_no_sample' => 0,
            'avg_rx_power' => -18.0,
        ]);

        OltLiveMetricSnapshot::create([
            'olt_device_id' => $olt->id,
            'sampled_at' => now(),
            'onu_total' => 10,
            'onu_online' => 10,
            'onu_offline' => 0,
            'onu_unknown' => 0,
            'poll_status' => 'success',
        ]);

        $rows = [
            ['onu_id' => '1', 'rx_power' => -18.0, 'opm_last_seen_at' => now()],
            ['onu_id' => '2', 'rx_power' => -22.0, 'opm_last_seen_at' => now()],
            ['onu_id' => '3', 'rx_power' => -28.0, 'opm_last_seen_at' => now()],
            ['onu_id' => '4', 'rx_power' => -35.0, 'opm_last_seen_at' => now()->subMinutes(31)],
            ['onu_id' => '5', 'rx_power' => -32.0, 'opm_last_seen_at' => null],
        ];

        foreach ($rows as $row) {
            OltOnuCustomerMapping::create($row + [
                'olt_device_id' => $olt->id,
                'pon_port' => '1',
                'status' => 'online',
            ]);
        }

        $this->actingAs(User::factory()->create());
        $response = app(OltDashboardController::class)->show(request(), $olt);
        $stats = $response->getData()['stats'];

        $this->assertSame(3, (int) $stats['rx_sample_count']);
        $this->assertSame(1, (int) $stats['signal_good']);
        $this->assertSame(1, (int) $stats['signal_warning']);
        $this->assertSame(1, (int) $stats['signal_critical']);
        $this->assertSame(7, (int) $stats['signal_no_sample']);
        $this->assertEquals(-22.67, (float) $stats['avg_rx_power']);
    }

    public function test_dashboard_marks_old_inventory_trend_data_as_stale_while_live_metrics_remain_separate(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Stale ONU History Test OLT',
            'status' => 'online',
            'health_status' => 'online',
        ]);

        OltMonitoringSnapshot::create([
            'olt_device_id' => $olt->id,
            'sampled_at' => now()->subDays(16),
            'onu_total' => 5,
            'onu_online' => 4,
            'onu_offline' => 1,
            'onu_unknown' => 0,
            'rx_sample_count' => 0,
            'signal_no_sample' => 5,
        ]);

        OltLiveMetricSnapshot::create([
            'olt_device_id' => $olt->id,
            'sampled_at' => now(),
            'onu_total' => 8,
            'onu_online' => 8,
            'onu_offline' => 0,
            'onu_unknown' => 0,
            'poll_status' => 'success',
        ]);

        $this->actingAs(User::factory()->create());
        $response = app(OltDashboardController::class)->show(request(), $olt);
        $this->assertTrue($response->getData()['historyIsStale']);
        $this->assertSame(8, (int) $response->getData()['stats']['total']);

        $html = $response->render();
        $this->assertStringContainsString('History stale', $html);
        $this->assertStringContainsString('Last complete ONU inventory sync:', $html);
        $this->assertStringContainsString('Saved ONU inventory snapshot is stale', $html);
    }

}
