<?php

namespace Tests\Feature\Network;

use App\Jobs\SendNetworkEventAlertJob;
use App\Models\NetworkEvent;
use App\Models\NetworkInventoryDevice;
use App\Models\StatusCheckTarget;
use App\Services\Network\StatusCheckIncidentManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class StatusCheckIncidentLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function target(): StatusCheckTarget
    {
        $device = NetworkInventoryDevice::query()->create([
            'type' => 'switch',
            'name' => 'Incident Test Switch',
            'ip_address' => '192.0.2.20',
            'status' => 'unknown',
        ]);

        return StatusCheckTarget::query()->create([
            'network_inventory_device_id' => $device->id,
            'name' => 'Incident Test HTTPS',
            'check_type' => 'https',
            'target' => 'https://192.0.2.20/health',
            'interval_seconds' => 300,
            'timeout_ms' => 1500,
            'failure_threshold' => 2,
            'ssl_warning_days' => 7,
            'is_enabled' => true,
            'is_public' => false,
        ]);
    }

    private function statusResult(string $status): array
    {
        return [
            'status' => $status,
            'latency_ms' => $status === 'up' ? 20 : null,
            'http_status' => $status === 'up' ? 200 : null,
            'ssl_days_remaining' => null,
            'error_code' => $status === 'up' ? null : 'connection_failed',
            'metadata' => [],
        ];
    }

    public function test_incident_opens_only_after_failure_threshold_and_updates_the_same_event(): void
    {
        Queue::fake();
        $target = $this->target();
        $manager = app(StatusCheckIncidentManager::class);

        $manager->record($target, $this->statusResult('down'));

        $this->assertDatabaseCount('status_check_results', 1);
        $this->assertSame(1, $target->fresh()->failure_streak);
        $this->assertDatabaseCount('network_events', 0);

        $manager->record($target->fresh(), $this->statusResult('down'));

        $event = NetworkEvent::query()->sole();
        $this->assertSame('open', $event->status);
        $this->assertSame('status-check-target:'.$target->id, $event->fingerprint);
        $this->assertSame(1, $event->occurrences);

        $manager->record($target->fresh(), $this->statusResult('down'));

        $this->assertSame(1, NetworkEvent::query()->count());
        $this->assertSame($event->id, NetworkEvent::query()->sole()->id);
        $this->assertSame(2, (int) NetworkEvent::query()->sole()->occurrences);
        Queue::assertPushed(SendNetworkEventAlertJob::class, 1);
    }

    public function test_successful_check_resolves_an_open_incident_and_next_failure_reopens_it(): void
    {
        Queue::fake();
        $target = $this->target();
        $manager = app(StatusCheckIncidentManager::class);

        $manager->record($target, $this->statusResult('down'));
        $manager->record($target->fresh(), $this->statusResult('down'));

        $event = NetworkEvent::query()->sole();

        $manager->record($target->fresh(), $this->statusResult('up'));

        $resolved = $event->fresh();
        $this->assertSame('resolved', $resolved->status);
        $this->assertNotNull($resolved->resolved_at);
        $this->assertSame(0, $target->fresh()->failure_streak);
        $this->assertNotNull($target->fresh()->last_success_at);

        $manager->record($target->fresh(), $this->statusResult('down'));
        $manager->record($target->fresh(), $this->statusResult('down'));

        $reopened = $event->fresh();
        $this->assertSame('open', $reopened->status);
        $this->assertNull($reopened->resolved_at);
        $this->assertSame(1, NetworkEvent::query()->count());
    }
}
