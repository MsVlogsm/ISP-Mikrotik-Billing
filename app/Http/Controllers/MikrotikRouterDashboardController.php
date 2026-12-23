<?php

namespace App\Http\Controllers;

use App\Models\RouterList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class MikrotikRouterDashboardController extends Controller
{
    public function show(RouterList $router, MikrotikController $mikrotik): View
    {
        $resource = [];
        $identity = [];
        $interfaces = [];
        $sessions = [];
        $bridges = [];
        $vlans = [];
        $wirelessClients = [];
        $initialTraffic = null;
        $status = $router->action === 'connected' ? 'unavailable' : 'disabled';

        if ($router->action === 'connected') {
            $resource = $this->firstRow($this->read($router, $mikrotik, '/system/resource/print', 'system resource print'));
            if ($resource !== []) {
                $status = 'online';
                $identity = $this->firstRow($this->read($router, $mikrotik, '/system/identity/print', 'system identity print'));
                $interfaces = $this->read($router, $mikrotik, '/interface/print', 'interface print without-paging terse');
                $sessions = $this->read($router, $mikrotik, '/ppp/active/print', 'ppp active print without-paging terse');
                $bridges = $this->read($router, $mikrotik, '/interface/bridge/print', 'interface bridge print without-paging terse');
                $vlans = $this->read($router, $mikrotik, '/interface/vlan/print', 'interface vlan print without-paging terse');

                $majorVersion = (int) Str::before((string) ($resource['version'] ?? ''), '.');
                $wirelessPath = $majorVersion >= 7
                    ? '/interface/wifi/registration-table/print'
                    : '/interface/wireless/registration-table/print';
                $wirelessSsh = $majorVersion >= 7
                    ? 'interface wifi registration-table print without-paging terse'
                    : 'interface wireless registration-table print without-paging terse';
                $wirelessClients = $this->read($router, $mikrotik, $wirelessPath, $wirelessSsh);

                if ($wirelessClients === []) {
                    $fallbackPath = $majorVersion >= 7
                        ? '/interface/wireless/registration-table/print'
                        : '/interface/wifi/registration-table/print';
                    $fallbackSsh = $majorVersion >= 7
                        ? 'interface wireless registration-table print without-paging terse'
                        : 'interface wifi registration-table print without-paging terse';
                    $wirelessClients = $this->read($router, $mikrotik, $fallbackPath, $fallbackSsh);
                }

                $selectedInterface = $this->preferredInterface($interfaces);
                if ($selectedInterface !== null) {
                    $initialTraffic = $this->readTraffic($router, $mikrotik, $selectedInterface);
                }
            }
        }

        $cpuLoad = isset($resource['cpu-load']) && is_numeric($resource['cpu-load'])
            ? max(0, min(100, (float) $resource['cpu-load']))
            : null;
        $memoryTotal = $this->bytes($resource['total-memory'] ?? null);
        $memoryFree = $this->bytes($resource['free-memory'] ?? null);
        $storageTotal = $this->bytes($resource['total-hdd-space'] ?? null);
        $storageFree = $this->bytes($resource['free-hdd-space'] ?? null);
        $memoryPercent = $memoryTotal > 0 ? max(0, min(100, round((($memoryTotal - $memoryFree) / $memoryTotal) * 100, 1))) : null;
        $storagePercent = $storageTotal > 0 ? max(0, min(100, round((($storageTotal - $storageFree) / $storageTotal) * 100, 1))) : null;
        $interfaces = array_values(array_filter($interfaces, 'is_array'));
        $sessions = array_values(array_filter($sessions, 'is_array'));
        $bridges = array_values(array_filter($bridges, 'is_array'));
        $vlans = array_values(array_filter($vlans, 'is_array'));
        $wirelessClients = array_values(array_map(function (array $client): array {
            $rawSignal = (string) ($client['signal-strength'] ?? '');
            preg_match('/-?\d+(?:\.\d+)?/', $rawSignal, $signalMatch);
            $signal = isset($signalMatch[0]) ? (float) $signalMatch[0] : null;
            $client['signal-strength-display'] = $signal !== null && $signal >= -120 && $signal <= 0
                ? number_format($signal, 1).' dBm'
                : 'Unavailable';
            return $client;
        }, array_values(array_filter($wirelessClients, 'is_array'))));
        $selectedInterface = $this->preferredInterface($interfaces);

        $interfaceUpCount = count(array_filter($interfaces, fn (array $item): bool => $this->isRunning($item)));
        $alerts = [];
        if ($status === 'unavailable') {
            $alerts[] = ['level' => 'danger', 'title' => 'Router is unreachable', 'detail' => 'The configured read-only connection did not return a system resource response.'];
        } elseif ($status === 'disabled') {
            $alerts[] = ['level' => 'warning', 'title' => 'Router monitoring is disabled', 'detail' => 'The router is marked disconnected in X-Link. Enable it from Router Management before polling.'];
        }
        if ($cpuLoad !== null && $cpuLoad >= 85) {
            $alerts[] = ['level' => 'warning', 'title' => 'High CPU utilization', 'detail' => 'Router CPU usage is '.$cpuLoad.'%.'];
        }
        if ($memoryPercent !== null && $memoryPercent >= 85) {
            $alerts[] = ['level' => 'warning', 'title' => 'High memory utilization', 'detail' => 'Router memory usage is '.$memoryPercent.'%.'];
        }
        if ($storagePercent !== null && $storagePercent >= 90) {
            $alerts[] = ['level' => 'warning', 'title' => 'High storage utilization', 'detail' => 'Router storage usage is '.$storagePercent.'%.'];
        }
        if ($status === 'online' && $interfaceUpCount < count($interfaces)) {
            $alerts[] = ['level' => 'info', 'title' => 'Some interfaces are not running', 'detail' => (count($interfaces) - $interfaceUpCount).' of '.count($interfaces).' interfaces are currently not running.'];
        }

        return view('xlink.mikrotik-router-dashboard', [
            'router' => $router,
            'status' => $status,
            'resource' => $resource,
            'identity' => $identity,
            'cpuLoad' => $cpuLoad,
            'memoryPercent' => $memoryPercent,
            'storagePercent' => $storagePercent,
            'memoryTotal' => $memoryTotal,
            'memoryFree' => $memoryFree,
            'storageTotal' => $storageTotal,
            'storageFree' => $storageFree,
            'interfaces' => $interfaces,
            'interfaceUpCount' => $interfaceUpCount,
            'sessions' => $sessions,
            'bridges' => $bridges,
            'vlans' => $vlans,
            'wirelessClients' => $wirelessClients,
            'selectedInterface' => $selectedInterface,
            'initialTraffic' => $initialTraffic,
            'alerts' => $alerts,
            'checkedAt' => now(),
        ]);
    }

    public function telemetry(Request $request, RouterList $router, MikrotikController $mikrotik): JsonResponse
    {
        $validated = $request->validate([
            'interface' => ['nullable', 'string', 'max:100'],
        ]);

        if ($router->action !== 'connected') {
            return response()->json(['status' => 'disabled', 'message' => 'Router monitoring is disabled.'], 409);
        }

        $resourceResult = $this->check($router, $mikrotik, '/system/resource/print', 'system resource print');
        if (! ($resourceResult['status'] ?? false)) {
            return response()->json(['status' => 'unavailable', 'message' => 'Router telemetry is unavailable.'], 503);
        }

        $resource = $this->firstRow($resourceResult['data'] ?? []);
        $interfacesResult = $this->check($router, $mikrotik, '/interface/print', 'interface print without-paging terse');
        $interfaces = array_values(array_filter($interfacesResult['data'] ?? [], 'is_array'));
        $selectedInterface = trim((string) ($validated['interface'] ?? ''));
        $traffic = null;

        if ($selectedInterface !== '') {
            $knownNames = array_map(fn (array $item): string => (string) ($item['name'] ?? ''), $interfaces);
            if (! in_array($selectedInterface, $knownNames, true) || ! $this->safeInterfaceName($selectedInterface)) {
                return response()->json(['status' => 'invalid_interface', 'message' => 'Select an interface returned by this router.'], 422);
            }
            $traffic = $this->readTraffic($router, $mikrotik, $selectedInterface);
        }

        $sessionsResult = $this->check($router, $mikrotik, '/ppp/active/print', 'ppp active print without-paging terse');
        $sessions = ($sessionsResult['status'] ?? false) ? array_values(array_filter($sessionsResult['data'] ?? [], 'is_array')) : null;
        $memoryTotal = $this->bytes($resource['total-memory'] ?? null);
        $memoryFree = $this->bytes($resource['free-memory'] ?? null);
        $storageTotal = $this->bytes($resource['total-hdd-space'] ?? null);
        $storageFree = $this->bytes($resource['free-hdd-space'] ?? null);

        return response()->json([
            'status' => 'online',
            'checked_at' => now()->toIso8601String(),
            'cpu_load' => isset($resource['cpu-load']) && is_numeric($resource['cpu-load']) ? (float) $resource['cpu-load'] : null,
            'memory_percent' => $memoryTotal > 0 ? max(0, min(100, round((($memoryTotal - $memoryFree) / $memoryTotal) * 100, 1))) : null,
            'storage_percent' => $storageTotal > 0 ? max(0, min(100, round((($storageTotal - $storageFree) / $storageTotal) * 100, 1))) : null,
            'pppoe_sessions' => $sessions === null ? null : count($sessions),
            'interfaces_up' => count(array_filter($interfaces, fn (array $item): bool => $this->isRunning($item))),
            'interfaces_total' => count($interfaces),
            'traffic' => $traffic,
        ]);
    }

    private function read(RouterList $router, MikrotikController $mikrotik, string $apiCommand, string $sshCommand): array
    {
        $result = $this->check($router, $mikrotik, $apiCommand, $sshCommand);
        return ($result['status'] ?? false) ? array_values(array_filter($result['data'] ?? [], 'is_array')) : [];
    }

    private function check(RouterList $router, MikrotikController $mikrotik, string $apiCommand, string $sshCommand, array $apiParams = []): array
    {
        try {
            return $mikrotik->checkConnection(
                $router->ip_address,
                $router->ssh_port,
                $router->api_port,
                $router->username,
                $router->password,
                $apiCommand,
                $sshCommand,
                $apiParams,
                false,
                (bool) $router->api_ssl
            );
        } catch (Throwable $exception) {
            report($exception);
            return ['status' => false, 'data' => []];
        }
    }

    private function readTraffic(RouterList $router, MikrotikController $mikrotik, string $interface): ?array
    {
        if (! $this->safeInterfaceName($interface)) {
            return null;
        }

        $result = $this->check(
            $router,
            $mikrotik,
            '/interface/monitor-traffic',
            '/interface monitor-traffic '.$mikrotik->mtQuote($interface).' once',
            ['interface' => $interface, 'once' => '']
        );
        $row = $this->firstRow($result['data'] ?? []);
        if (! ($result['status'] ?? false) || $row === []) {
            return null;
        }

        return [
            'rx_bps' => $this->bitsPerSecond($row['rx-bits-per-second'] ?? null),
            'tx_bps' => $this->bitsPerSecond($row['tx-bits-per-second'] ?? null),
        ];
    }

    private function firstRow(array $rows): array
    {
        if (isset($rows[0]) && is_array($rows[0])) {
            return $rows[0];
        }
        return isset($rows['name']) || isset($rows['cpu-load']) ? $rows : [];
    }

    private function preferredInterface(array $interfaces): ?string
    {
        foreach ($interfaces as $interface) {
            $name = (string) ($interface['name'] ?? '');
            if ($name !== '' && $this->safeInterfaceName($name) && $this->isRunning($interface)
                && ! str_starts_with(strtolower($name), '<pppoe-')) {
                return $name;
            }
        }
        foreach ($interfaces as $interface) {
            $name = (string) ($interface['name'] ?? '');
            if ($name !== '' && $this->safeInterfaceName($name)
                && ! str_starts_with(strtolower($name), '<pppoe-')) {
                return $name;
            }
        }
        return null;
    }

    private function safeInterfaceName(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9_.:@<>\/-]{1,80}$/', $name) === 1;
    }

    private function isRunning(array $interface): bool
    {
        return in_array(strtolower((string) ($interface['running'] ?? 'false')), ['true', '1', 'yes'], true)
            && ! in_array(strtolower((string) ($interface['disabled'] ?? 'false')), ['true', '1', 'yes'], true);
    }

    private function bytes(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        if (is_numeric($value)) {
            return max(0, (int) $value);
        }
        if (preg_match('/^\s*([0-9.]+)\s*(KiB|MiB|GiB|TiB|KB|MB|GB|TB)\s*$/i', (string) $value, $matches)) {
            $power = str_contains(strtolower($matches[2]), 'i') ? 1024 : 1000;
            $unit = strtoupper(str_replace('I', '', $matches[2]));
            $exponent = ['KB' => 1, 'MB' => 2, 'GB' => 3, 'TB' => 4][$unit] ?? 0;
            return (int) round((float) $matches[1] * ($power ** $exponent));
        }
        return 0;
    }

    private function bitsPerSecond(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return max(0, (float) $value);
        }
        if (preg_match('/^\s*([0-9.]+)\s*(bps|kbps|mbps|gbps)\s*$/i', (string) $value, $matches)) {
            $unit = strtolower($matches[2]);
            $multiplier = ['bps' => 1, 'kbps' => 1000, 'mbps' => 1000000, 'gbps' => 1000000000][$unit];
            return max(0, (float) $matches[1] * $multiplier);
        }
        return null;
    }
}