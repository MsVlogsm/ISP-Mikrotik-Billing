<?php

namespace App\Services;

use App\Models\PPPSecrets;
use Illuminate\Support\Facades\DB;

class RouterOsEventCaptureService
{
    public function logFingerprint(array $log): string
    {
        return hash('sha256', implode("\0", [
            (string) ($log['time'] ?? ''),
            (string) ($log['topics'] ?? ''),
            (string) ($log['message'] ?? $log['msg'] ?? ''),
        ]));
    }

    public function newLogIds(array $logIds, ?string $lastLogId, bool $cursorMatches): array
    {
        if ($lastLogId === null) {
            return [];
        }

        $cursorIndex = array_search($lastLogId, $logIds, true);
        if ($cursorIndex === false || ! $cursorMatches) {
            return $logIds;
        }

        return array_slice($logIds, $cursorIndex + 1);
    }

    public function capture(string $routerName, array $logs): int
    {
        $secrets = PPPSecrets::query()
            ->where('router_name', $routerName)
            ->with('customer:id,ppp_user_id,customer_unique_id,customer_name')
            ->get(['id', 'username', 'caller_id', 'last_caller_id']);

        $byUsername = [];
        $byMac = [];

        foreach ($secrets as $secret) {
            $username = strtolower(trim((string) $secret->username));
            if ($username !== '') {
                $byUsername[$username] = $secret;
            }

            foreach ([$secret->caller_id, $secret->last_caller_id] as $mac) {
                $normalized = $this->normalizeMac($mac);
                if ($normalized !== '') {
                    $byMac[$normalized][] = $secret;
                }
            }
        }

        $inserted = 0;

        foreach ($logs as $log) {
            if (! is_array($log)) {
                continue;
            }

            $topics = (string) ($log['topics'] ?? '');
            $message = (string) ($log['message'] ?? '');
            $parsed = $this->parseEvent($topics, trim($message));

            if ($parsed === null) {
                continue;
            }

            $secret = null;
            if ($parsed['ppp_username'] !== null) {
                $secret = $byUsername[strtolower($parsed['ppp_username'])] ?? null;
            }

            if (! $secret && $parsed['caller_mac'] !== null) {
                $matches = $byMac[$this->normalizeMac($parsed['caller_mac'])] ?? [];
                if (count($matches) === 1) {
                    $secret = $matches[0];
                }
            }

            $customer = $secret?->customer;
            $routerLogId = $log['log_id'] ?? null;
            $routerTime = $log['time'] ?? null;
            $eventHash = hash('sha256', implode('|', [
                $routerName,
                (string) $routerLogId,
                (string) $routerTime,
                $topics,
                $message,
            ]));

            $inserted += DB::table('mikrotik_router_events')->insertOrIgnore([
                'router_name' => $routerName,
                'router_log_id' => $routerLogId,
                'router_time' => $routerTime,
                'topics' => $topics,
                'raw_message' => $message,
                'event_type' => $parsed['event_type'],
                'ppp_username' => $parsed['ppp_username'],
                'caller_mac' => $parsed['caller_mac'],
                'ip_address' => $parsed['ip_address'],
                'interface_name' => $parsed['interface_name'],
                'link_state' => $parsed['link_state'],
                'customer_unique_id' => $customer?->customer_unique_id,
                'customer_name_snapshot' => $customer?->customer_name,
                'event_hash' => $eventHash,
                'captured_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $inserted;
    }

    public function parseEvent(string $topics, string $message): ?array
    {
        $lowerTopics = strtolower($topics);
        $interfaceName = null;
        $linkState = null;
        $eventType = null;

        if (preg_match('/(<pppoe-[^>]+>|\b[a-zA-Z0-9_.:@-]+)\s+link\s+(up|down)\b/i', $message, $match)) {
            $interfaceName = $match[1];
            $linkState = strtolower($match[2]);
            if (preg_match('/^<pppoe-([^>]+)>$/i', $interfaceName, $pppMatch)) {
                $eventType = $linkState === 'up' ? 'ppp_connect' : 'ppp_disconnect';
            } else {
                $eventType = 'interface_link_'.$linkState;
            }
        } elseif (
            str_contains($lowerTopics, 'ppp')
            || str_contains($lowerTopics, 'pppoe')
            || preg_match('/<pppoe-[^>]+>/i', $message)
        ) {
            if (preg_match('/\b(?:logged\s+out|disconnected|terminating|terminated)\b/i', $message)) {
                $eventType = 'ppp_disconnect';
            } elseif (preg_match('/\b(?:logged\s+in|authenticated|connected)\b/i', $message)) {
                $eventType = 'ppp_connect';
            }
        }

        if ($eventType === null) {
            return null;
        }

        $username = null;
        if (preg_match('/<pppoe-([^>]+)>/i', $message, $match)) {
            $username = trim($match[1]);
        } elseif (preg_match('/\b([a-zA-Z0-9_.@-]+)\s+logged\s+(?:in|out)\b/i', $message, $match)) {
            $username = trim($match[1]);
        } elseif (preg_match('/(?:^|\s)(?:user|username)\s+([a-zA-Z0-9_.@-]+)\b/i', $message, $match)) {
            $username = trim($match[1]);
        }

        $callerMac = null;
        if (preg_match('/\b(?:caller-id\s*[=:]?\s*|from\s+)([0-9a-f]{2}(?::[0-9a-f]{2}){5})\b/i', $message, $match)) {
            $callerMac = strtoupper($match[1]);
        }

        $ipAddress = null;
        if (
            preg_match('/\b(?:address\s*[=:]?\s*)?((?:\d{1,3}\.){3}\d{1,3})\b/', $message, $match)
            && filter_var($match[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
        ) {
            $ipAddress = $match[1];
        } elseif (
            preg_match('/\b([0-9a-f]{0,4}:[0-9a-f:]{2,})\b/i', $message, $match)
            && filter_var($match[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
        ) {
            $ipAddress = $match[1];
        }

        return [
            'event_type' => $eventType,
            'ppp_username' => $username,
            'caller_mac' => $callerMac,
            'ip_address' => $ipAddress,
            'interface_name' => $interfaceName,
            'link_state' => $linkState,
        ];
    }

    private function normalizeMac(mixed $mac): string
    {
        return strtoupper((string) preg_replace('/[^a-f0-9]/i', '', (string) $mac));
    }
}
