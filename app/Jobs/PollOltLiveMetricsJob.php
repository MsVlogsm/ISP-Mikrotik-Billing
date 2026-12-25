<?php

namespace App\Jobs;

use App\Models\NetworkInventoryDevice;
use App\Services\Olt\OltLiveMetricsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class PollOltLiveMetricsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 200;

    public int $uniqueFor = 240;

    public function __construct(public int $deviceId) {}

    public static function statusKey(int $deviceId): string
    {
        return 'olt-live-metrics:poll-status:'.$deviceId;
    }

    public function uniqueId(): string
    {
        return (string) $this->deviceId;
    }

    public function handle(OltLiveMetricsService $service): void
    {
        Cache::put(self::statusKey($this->deviceId), [
            'status' => 'running',
            'started_at' => now()->toIso8601String(),
        ], now()->addMinutes(30));

        try {
            $device = NetworkInventoryDevice::query()->where('type', 'olt')->findOrFail($this->deviceId);
            $snapshot = $service->poll($device);

            Cache::put(self::statusKey($this->deviceId), [
                'status' => 'completed',
                'snapshot_id' => $snapshot->id,
                'sampled_at' => $snapshot->sampled_at?->toIso8601String(),
                'poll_duration_ms' => $snapshot->poll_duration_ms,
            ], now()->addMinutes(30));
        } catch (Throwable $exception) {
            Cache::put(self::statusKey($this->deviceId), [
                'status' => 'failed',
                'message' => class_basename($exception),
                'failed_at' => now()->toIso8601String(),
            ], now()->addMinutes(30));
            Log::warning('Background OLT live metrics poll failed', [
                'device_id' => $this->deviceId,
                'exception' => $exception,
            ]);
            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        Cache::put(self::statusKey($this->deviceId), [
            'status' => 'failed',
            'message' => class_basename($exception),
            'failed_at' => now()->toIso8601String(),
        ], now()->addMinutes(30));
    }
}
