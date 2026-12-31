<?php

namespace App\Services\Network;

use App\Models\NetworkEvent;
use App\Models\StatusCheckResult;
use App\Models\StatusCheckTarget;
use Illuminate\Support\Facades\DB;

class StatusCheckIncidentManager
{
    public function record(StatusCheckTarget $target, array $result): StatusCheckResult
    {
        return DB::transaction(function () use ($target, $result): StatusCheckResult {
            $target = StatusCheckTarget::query()
                ->lockForUpdate()
                ->findOrFail($target->getKey());

            $checkedAt = now();
            $status = in_array($result['status'] ?? null, ['up', 'warning'], true) ? $result['status'] : 'down';
            $errorCode = $this->safeErrorCode($result['error_code'] ?? null);

            $statusResult = $target->results()->create([
                'checked_at' => $checkedAt,
                'status' => $status,
                'latency_ms' => isset($result['latency_ms']) ? max(0, (int) $result['latency_ms']) : null,
                'http_status' => isset($result['http_status']) ? max(100, min(599, (int) $result['http_status'])) : null,
                'ssl_days_remaining' => isset($result['ssl_days_remaining']) ? (int) $result['ssl_days_remaining'] : null,
                'error_code' => $errorCode,
                'metadata' => $this->safeMetadata($result['metadata'] ?? []),
            ]);

            $failureStreak = $status === 'down' ? ((int) $target->failure_streak + 1) : 0;

            $target->update([
                'last_status' => $status,
                'failure_streak' => $failureStreak,
                'last_checked_at' => $checkedAt,
                'last_success_at' => $status === 'down' ? $target->last_success_at : $checkedAt,
            ]);

            $event = NetworkEvent::query()
                ->where('status_check_target_id', $target->id)
                ->lockForUpdate()
                ->first();

            if ($status === 'up') {
                if ($event && in_array($event->status, ['open', 'acknowledged'], true)) {
                    $event->update([
                        'status' => 'resolved',
                        'resolved_at' => $checkedAt,
                        'resolved_by' => null,
                        'last_seen_at' => $checkedAt,
                    ]);
                }

                return $statusResult;
            }

            $isCertificateWarning = $status === 'warning' && $errorCode === 'ssl_expiring';
            if (! $isCertificateWarning && $failureStreak < (int) $target->failure_threshold) {
                return $statusResult;
            }

            $eventType = $isCertificateWarning ? 'ssl_certificate_expiring' : 'status_check_down';
            $severity = $isCertificateWarning ? 'warning' : 'critical';
            $title = $isCertificateWarning
                ? 'SSL certificate expires soon: '.$target->name
                : 'Status check failed: '.$target->name;
            $message = $isCertificateWarning
                ? 'The SSL certificate is approaching its expiry date.'
                : 'The configured status probe failed ('.$errorCode.').';

            if (! $event) {
                NetworkEvent::query()->create([
                    'device_id' => $target->network_inventory_device_id,
                    'status_check_target_id' => $target->id,
                    'source_type' => 'status-check',
                    'event_type' => $eventType,
                    'severity' => $severity,
                    'title' => $title,
                    'message' => $message,
                    'status' => 'open',
                    'fingerprint' => 'status-check-target:'.$target->id,
                    'occurrences' => 1,
                    'first_seen_at' => $checkedAt,
                    'last_seen_at' => $checkedAt,
                ]);

                return $statusResult;
            }

            $newEpisode = $event->status === 'resolved' || $event->event_type !== $eventType;

            $event->update([
                'source_type' => 'status-check',
                'event_type' => $eventType,
                'severity' => $severity,
                'title' => $title,
                'message' => $message,
                'status' => 'open',
                'acknowledged_by' => null,
                'acknowledged_at' => null,
                'resolved_by' => null,
                'resolved_at' => null,
                'occurrences' => $newEpisode ? 1 : ((int) $event->occurrences + 1),
                'first_seen_at' => $newEpisode ? $checkedAt : $event->first_seen_at,
                'last_seen_at' => $checkedAt,
            ]);

            return $statusResult;
        });
    }

    private function safeErrorCode(mixed $errorCode): ?string
    {
        if (! is_string($errorCode) || ! preg_match('/^[a-z0-9_]{1,80}$/', $errorCode)) {
            return null;
        }

        return $errorCode;
    }

    private function safeMetadata(mixed $metadata): array
    {
        if (! is_array($metadata)) {
            return [];
        }

        $safe = [];
        foreach (['result'] as $key) {
            if (isset($metadata[$key]) && is_string($metadata[$key])) {
                $safe[$key] = substr($metadata[$key], 0, 80);
            }
        }

        return $safe;
    }
}
