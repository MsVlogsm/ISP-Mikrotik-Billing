<?php

namespace App\Services\Network;

use App\Models\StatusCheckTarget;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Throwable;

class StatusCheckRunner
{
    private const SYSTEM_UPTIME_OID = '.1.3.6.1.2.1.1.3.0';

    public function run(StatusCheckTarget $target): array
    {
        $startedAt = microtime(true);

        try {
            $result = match ($target->check_type) {
                'http', 'https' => $this->http($target),
                'tcp' => $this->tcp($target),
                'dns' => $this->dns($target),
                'icmp' => $this->icmp($target),
                'ssl' => $this->ssl($target),
                'snmp' => $this->snmp($target),
                default => $this->result('down', 'unsupported_check_type'),
            };
        } catch (Throwable) {
            $result = $this->result('down', 'probe_failed');
        }

        $result['latency_ms'] = max(0, (int) round((microtime(true) - $startedAt) * 1000));

        return $result;
    }

    private function http(StatusCheckTarget $target): array
    {
        $parts = parse_url($target->target);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $this->normalizeHost($parts['host'] ?? '');

        if (
            ! is_array($parts) ||
            $scheme !== $target->check_type ||
            ! in_array($scheme, ['http', 'https'], true) ||
            ! $host ||
            isset($parts['user']) ||
            isset($parts['pass'])
        ) {
            return $this->result('down', 'invalid_target');
        }

        $timeout = $this->timeoutSeconds($target);

        try {
            $response = Http::connectTimeout(min(3, $timeout))
                ->timeout($timeout)
                ->withOptions([
                    'allow_redirects' => false,
                    'verify' => true,
                ])
                ->get($target->target);

            $statusCode = $response->status();
            $successful = $statusCode >= 200 && $statusCode < 400;

            return $this->result(
                $successful ? 'up' : 'down',
                $successful ? null : 'http_status',
                ['http_status' => $statusCode],
            );
        } catch (ConnectionException) {
            return $this->result('down', 'connection_failed');
        } catch (Throwable) {
            return $this->result('down', 'probe_failed');
        }
    }

    private function tcp(StatusCheckTarget $target): array
    {
        $host = $this->normalizeHost($target->target);
        $port = (int) $target->port;

        if (! $host || $port < 1 || $port > 65535) {
            return $this->result('down', 'invalid_target');
        }

        $errno = 0;
        $error = '';
        $connection = @stream_socket_client(
            $this->socketAddress('tcp', $host, $port),
            $errno,
            $error,
            $this->timeoutSeconds($target),
            STREAM_CLIENT_CONNECT,
        );

        if (! is_resource($connection)) {
            return $this->result('down', in_array($errno, [110, 10060], true) ? 'timeout' : 'connection_failed');
        }

        fclose($connection);

        return $this->result('up');
    }

    private function dns(StatusCheckTarget $target): array
    {
        $host = $this->normalizeHost($target->target);

        if (! $host || filter_var($host, FILTER_VALIDATE_IP)) {
            return $this->result('down', 'invalid_target');
        }

        $addresses = @gethostbynamel($host);

        if (! $addresses) {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            $addresses = is_array($records) ? array_filter(array_column($records, 'ip') + array_column($records, 'ipv6')) : [];
        }

        if (! $addresses) {
            return $this->result('down', 'dns_lookup_failed');
        }

        return $this->result('up', null, ['metadata' => ['result' => 'dns_resolved']]);
    }

    private function icmp(StatusCheckTarget $target): array
    {
        $host = $this->normalizeHost($target->target);

        if (! $host) {
            return $this->result('down', 'invalid_target');
        }

        $timeoutMs = max(500, min(15000, (int) $target->timeout_ms));
        $command = PHP_OS_FAMILY === 'Windows'
            ? ['ping', '-n', '1', '-w', (string) $timeoutMs, $host]
            : ['ping', '-c', '1', '-W', (string) max(1, (int) ceil($timeoutMs / 1000)), $host];

        try {
            $processResult = Process::timeout(($timeoutMs / 1000) + 1)->run($command);

            return $processResult->successful()
                ? $this->result('up')
                : $this->result('down', 'icmp_unreachable');
        } catch (Throwable) {
            return $this->result('down', 'icmp_unavailable');
        }
    }

    private function ssl(StatusCheckTarget $target): array
    {
        $value = trim($target->target);
        $parts = parse_url(str_contains($value, '://') ? $value : 'https://'.$value);
        $host = $this->normalizeHost($parts['host'] ?? '');
        $port = (int) ($target->port ?: ($parts['port'] ?? 443));

        if (
            ! $host ||
            $port < 1 ||
            $port > 65535 ||
            isset($parts['user']) ||
            isset($parts['pass'])
        ) {
            return $this->result('down', 'invalid_target');
        }

        $context = stream_context_create([
            'ssl' => [
                'capture_peer_cert' => true,
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $host,
                'SNI_enabled' => true,
            ],
        ]);

        $errno = 0;
        $error = '';
        $connection = @stream_socket_client(
            $this->socketAddress('tls', $host, $port),
            $errno,
            $error,
            $this->timeoutSeconds($target),
            STREAM_CLIENT_CONNECT,
            $context,
        );

        if (! is_resource($connection)) {
            return $this->result('down', 'ssl_connection_failed');
        }

        try {
            $params = stream_context_get_params($connection);
            $certificate = $params['options']['ssl']['peer_certificate'] ?? null;
            $details = $certificate ? @openssl_x509_parse($certificate) : false;
        } finally {
            fclose($connection);
        }

        if (! is_array($details) || ! isset($details['validTo_time_t'])) {
            return $this->result('down', 'ssl_certificate_invalid');
        }

        $daysRemaining = (int) floor(($details['validTo_time_t'] - time()) / 86400);

        if ($daysRemaining < 0) {
            return $this->result('down', 'ssl_certificate_expired', ['ssl_days_remaining' => $daysRemaining]);
        }

        if ($daysRemaining <= (int) $target->ssl_warning_days) {
            return $this->result('warning', 'ssl_expiring', ['ssl_days_remaining' => $daysRemaining]);
        }

        return $this->result('up', null, ['ssl_days_remaining' => $daysRemaining]);
    }

    private function snmp(StatusCheckTarget $target): array
    {
        $device = $target->device;
        $host = $this->normalizeHost($target->target) ?: $this->normalizeHost($device?->ip_address ?? '');

        if (! $host) {
            return $this->result('down', 'invalid_target');
        }

        $timeout = (int) ($this->timeoutSeconds($target) * 1000000);
        $port = (int) ($target->port ?: ($device?->snmp_port ?: 161));
        $hostWithPort = $host.':'.$port;
        $version = strtolower((string) ($device?->snmp_version ?? '2c'));

        if ($version === '3' || $version === 'v3') {
            if (! function_exists('snmp3_get')) {
                return $this->result('down', 'snmp_unavailable');
            }

            if (
                ! filled($device?->snmp_v3_security_name) ||
                ! filled($device?->snmp_v3_security_level)
            ) {
                return $this->result('down', 'snmp_credentials_missing');
            }

            $value = @snmp3_get(
                $hostWithPort,
                $device->snmp_v3_security_name,
                $device->snmp_v3_security_level,
                $device->snmp_v3_auth_protocol ?? '',
                $device->snmp_v3_auth_passphrase ?? '',
                $device->snmp_v3_privacy_protocol ?? '',
                $device->snmp_v3_privacy_passphrase ?? '',
                self::SYSTEM_UPTIME_OID,
                $timeout,
                0,
            );
        } else {
            if (! function_exists('snmp2_get')) {
                return $this->result('down', 'snmp_unavailable');
            }

            if (! filled($device?->snmp_community)) {
                return $this->result('down', 'snmp_credentials_missing');
            }

            $value = @snmp2_get($hostWithPort, $device->snmp_community, self::SYSTEM_UPTIME_OID, $timeout, 0);
        }

        if ($value === false) {
            return $this->result('down', 'snmp_query_failed');
        }

        return $this->result('up', null, ['metadata' => ['result' => 'snmp_responded']]);
    }

    private function normalizeHost(string $host): ?string
    {
        $host = trim(trim($host), '[]');

        if ($host === 'localhost') {
            return $host;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }

        return filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) ? strtolower($host) : null;
    }

    private function socketAddress(string $protocol, string $host, int $port): string
    {
        $socketHost = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '['.$host.']' : $host;

        return $protocol.'://'.$socketHost.':'.$port;
    }

    private function timeoutSeconds(StatusCheckTarget $target): float
    {
        return max(0.5, min(15, (int) $target->timeout_ms / 1000));
    }

    private function result(string $status, ?string $errorCode = null, array $extra = []): array
    {
        return array_merge([
            'status' => $status,
            'latency_ms' => null,
            'http_status' => null,
            'ssl_days_remaining' => null,
            'error_code' => $errorCode,
            'metadata' => [],
        ], $extra);
    }
}
