<?php

namespace App\Console\Commands;

use App\Http\Controllers\MikrotikController;
use App\Models\RouterList;
use App\Services\RouterOsEventCaptureService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CaptureRouterOsEvents extends Command
{
    protected $signature = 'app:capture-routeros-events {--router=}';

    protected $description = 'Capture new PPP/PPPoE and interface link events from connected MikroTik routers';

    public function handle(): int
    {
        $mikrotik = app(MikrotikController::class);
        $capture = app(RouterOsEventCaptureService::class);
        $totalCaptured = 0;

        $routers = RouterList::query()->where('action', 'connected');
        if ($routerName = $this->option('router')) {
            $routers->where('router_name', $routerName);
        }

        foreach ($routers->get() as $router) {
            try {
                $logIds = $mikrotik->getRouterLogIds($router->router_name);
                if (! is_array($logIds)) {
                    continue;
                }

                $cursor = DB::table('mikrotik_router_event_cursors')
                    ->where('router_name', $router->router_name)
                    ->first();

                if ($logIds === []) {
                    if (! $cursor) {
                        DB::table('mikrotik_router_event_cursors')->insert([
                            'router_name' => $router->router_name,
                            'last_log_id' => '__empty__',
                            'last_log_fingerprint' => $capture->logFingerprint([]),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    continue;
                }

                if (! $cursor) {
                    $latestLogId = (string) $logIds[array_key_last($logIds)];
                    $latestLog = $mikrotik->getRouterLogEntry($router->router_name, $latestLogId);
                    if (! is_array($latestLog)) {
                        continue;
                    }

                    DB::table('mikrotik_router_event_cursors')->insert([
                        'router_name' => $router->router_name,
                        'last_log_id' => $latestLogId,
                        'last_log_fingerprint' => $capture->logFingerprint($latestLog),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $this->line($router->router_name.': cursor initialized; existing logs were not replayed.');

                    continue;
                }

                $cursorIndex = array_search((string) $cursor->last_log_id, $logIds, true);
                $cursorMatches = false;
                if ($cursorIndex !== false) {
                    $cursorLog = $mikrotik->getRouterLogEntry($router->router_name, (string) $cursor->last_log_id);
                    if (! is_array($cursorLog)) {
                        continue;
                    }
                    $cursorMatches = hash_equals(
                        (string) $cursor->last_log_fingerprint,
                        $capture->logFingerprint($cursorLog)
                    );
                }

                $newLogIds = $capture->newLogIds(
                    $logIds,
                    (string) $cursor->last_log_id,
                    $cursorMatches
                );

                if ($newLogIds === []) {
                    continue;
                }

                $rowsById = [];
                $allEntriesRead = true;

                foreach (array_chunk($newLogIds, 100) as $logIdChunk) {
                    $rows = $mikrotik->getRouterLogEntries($router->router_name, $logIdChunk);
                    if (! is_array($rows)) {
                        $allEntriesRead = false;
                        break;
                    }

                    foreach ($rows as $row) {
                        if (is_array($row) && isset($row['.id'])) {
                            $rowsById[(string) $row['.id']] = $row;
                        }
                    }
                }

                $logs = [];
                $latestLog = null;
                if ($allEntriesRead) {
                    foreach ($newLogIds as $logId) {
                        $row = $rowsById[(string) $logId] ?? null;
                        if (! is_array($row)) {
                            $allEntriesRead = false;
                            break;
                        }

                        $latestLog = $row;
                        $logs[] = [
                            'log_id' => $row['.id'] ?? $row['id'] ?? null,
                            'time' => $row['time'] ?? null,
                            'topics' => $row['topics'] ?? '',
                            'message' => (string) ($row['message'] ?? $row['msg'] ?? ''),
                        ];
                    }
                }

                if (! $allEntriesRead || ! is_array($latestLog)) {
                    $this->warn($router->router_name.': log changed during polling; cursor was not advanced.');

                    continue;
                }

                $captured = $capture->capture($router->router_name, $logs);
                $totalCaptured += $captured;

                DB::table('mikrotik_router_event_cursors')
                    ->where('router_name', $router->router_name)
                    ->update([
                        'last_log_id' => (string) $newLogIds[array_key_last($newLogIds)],
                        'last_log_fingerprint' => $capture->logFingerprint($latestLog),
                        'updated_at' => now(),
                    ]);

                $this->line($router->router_name.': captured '.$captured.' new event(s).');
            } catch (\Throwable $exception) {
                Log::warning('RouterOS event capture failed', [
                    'router' => $router->router_name,
                    'error' => $exception->getMessage(),
                ]);
                $this->warn($router->router_name.': event capture failed.');
            }
        }

        $this->info('Captured '.$totalCaptured.' new RouterOS event(s).');

        return self::SUCCESS;
    }
}
