<?php

namespace Tests\Feature;

use App\Http\Controllers\OltDashboardController;
use App\Jobs\PollOltLiveMetricsJob;
use App\Models\NetworkInventoryDevice;
use App\Models\OltLiveMetricSnapshot;
use App\Services\Olt\OltLiveMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OltLiveMetricsBackgroundPollTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_poll_request_dispatches_a_unique_background_job(): void
    {
        Queue::fake();
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Background Poll Test OLT',
            'status' => 'unknown',
            'is_active' => true,
        ]);

        $response = app(OltDashboardController::class)->pollMetrics($olt);

        $this->assertSame(route('network-inventory.olt.dashboard', $olt), $response->getTargetUrl());
        $this->assertStringContainsString('queued in the background', session('olt_metrics_message'));
        Queue::assertPushed(PollOltLiveMetricsJob::class, fn ($job) => $job->deviceId === $olt->id);
    }

    public function test_database_queue_worker_consumes_the_dispatched_olt_poll_job(): void
    {
        config(['queue.default' => 'database']);
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Database Queue Worker OLT',
            'status' => 'unknown',
        ]);
        $snapshot = OltLiveMetricSnapshot::create([
            'olt_device_id' => $olt->id,
            'sampled_at' => now(),
            'interface_count' => 0,
            'pon_up' => 0,
            'pon_down' => 0,
            'uplink_up' => 0,
            'uplink_down' => 0,
            'onu_total' => 0,
            'onu_online' => 0,
            'onu_offline' => 0,
            'onu_unknown' => 0,
            'mapped_customers' => 0,
            'poll_duration_ms' => 18,
            'poll_status' => 'success',
            'metrics' => ['read_only' => true, 'writes_performed' => false],
        ]);
        $service = $this->mock(OltLiveMetricsService::class);
        $service->shouldReceive('poll')->once()->withArgs(fn ($device) => $device->is($olt))->andReturn($snapshot);

        app(OltDashboardController::class)->pollMetrics($olt);
        $this->assertDatabaseCount('jobs', 1);

        Artisan::call('queue:work', [
            'connection' => 'database',
            '--once' => true,
            '--queue' => 'default',
            '--tries' => 1,
            '--timeout' => 200,
        ]);

        $this->assertDatabaseCount('jobs', 0);
        $status = Cache::get(PollOltLiveMetricsJob::statusKey($olt->id));
        $this->assertSame('completed', $status['status']);
        $this->assertSame($snapshot->id, $status['snapshot_id']);
    }

    public function test_background_job_persists_completion_status_after_service_returns_snapshot(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Background Worker Test OLT',
            'status' => 'unknown',
        ]);
        $snapshot = OltLiveMetricSnapshot::create([
            'olt_device_id' => $olt->id,
            'sampled_at' => now(),
            'interface_count' => 0,
            'pon_up' => 0,
            'pon_down' => 0,
            'uplink_up' => 0,
            'uplink_down' => 0,
            'onu_total' => 0,
            'onu_online' => 0,
            'onu_offline' => 0,
            'onu_unknown' => 0,
            'mapped_customers' => 0,
            'poll_duration_ms' => 12,
            'poll_status' => 'success',
            'metrics' => ['read_only' => true, 'writes_performed' => false],
        ]);
        $service = $this->mock(OltLiveMetricsService::class);
        $service->shouldReceive('poll')->once()->withArgs(fn ($device) => $device->is($olt))->andReturn($snapshot);

        (new PollOltLiveMetricsJob($olt->id))->handle($service);

        $status = Cache::get(PollOltLiveMetricsJob::statusKey($olt->id));
        $this->assertSame('completed', $status['status']);
        $this->assertSame($snapshot->id, $status['snapshot_id']);
    }
}
