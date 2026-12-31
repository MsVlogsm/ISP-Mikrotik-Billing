<?php

namespace Tests\Feature\Network;

use App\Models\NetworkEvent;
use App\Models\NetworkInventoryDevice;
use App\Models\StatusCheckTarget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StatusCheckPersistenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_check_targets_results_and_incident_link_are_persisted(): void
    {
        $this->assertTrue(Schema::hasTable('status_check_targets'));
        $this->assertTrue(Schema::hasTable('status_check_results'));
        $this->assertTrue(Schema::hasColumn('network_events', 'status_check_target_id'));

        $device = NetworkInventoryDevice::query()->create([
            'type' => 'switch',
            'name' => 'Status Check Test Device',
            'ip_address' => '192.0.2.10',
            'status' => 'unknown',
        ]);

        $target = StatusCheckTarget::query()->create([
            'network_inventory_device_id' => $device->id,
            'name' => 'Management HTTPS',
            'check_type' => 'https',
            'target' => 'https://192.0.2.10/health',
            'interval_seconds' => 300,
            'timeout_ms' => 5000,
            'failure_threshold' => 2,
            'ssl_warning_days' => 7,
            'is_enabled' => true,
            'is_public' => false,
        ]);

        $result = $target->results()->create([
            'checked_at' => now(),
            'status' => 'up',
            'latency_ms' => 24,
            'http_status' => 200,
        ]);

        $event = NetworkEvent::query()->create([
            'device_id' => $device->id,
            'status_check_target_id' => $target->id,
            'source_type' => 'status-check',
            'event_type' => 'status_check_down',
            'severity' => 'warning',
            'title' => 'Management HTTPS unavailable',
            'status' => 'open',
            'fingerprint' => 'status-check-target:'.$target->id,
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->assertSame($device->id, $target->fresh()->device->id);
        $this->assertSame($result->id, $target->fresh()->results->sole()->id);
        $this->assertSame($target->id, $event->fresh()->statusCheckTarget->id);
    }
}
