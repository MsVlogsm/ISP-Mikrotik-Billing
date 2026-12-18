<?php

namespace App\Console\Commands;

use App\Http\Controllers\MikrotikController;
use App\Models\RouterList;
use App\Services\RouterOsEventCaptureService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CaptureRouterOsEvents extends Command
{
    protected $signature = 'app:capture-routeros-events';

    protected $description = 'Capture durable PPP/PPPoE and interface link events from connected MikroTik routers';

    public function handle(): int
    {
        $mikrotik = app(MikrotikController::class);
        $capture = app(RouterOsEventCaptureService::class);
        $totalCaptured = 0;

        foreach (RouterList::query()->where('action', 'connected')->get() as $router) {
            try {
                $rows = $mikrotik->singleRead(
                    $router->router_name,
                    '/log/print',
                    '/log print without-paging',
                    [],
                    false,
                    true
                );

                if (! is_array($rows)) {
                    continue;
                }

                $logs = [];
                foreach ($rows as $row) {
                    if (! is_array($row)) {
                        continue;
                    }

                    $logs[] = [
                        'log_id' => $row['.id'] ?? $row['id'] ?? null,
                        'time' => $row['time'] ?? null,
                        'topics' => $row['topics'] ?? '',
                        'message' => (string) ($row['message'] ?? $row['msg'] ?? ''),
                    ];
                }

                $captured = $capture->capture($router->router_name, $logs);
                $totalCaptured += $captured;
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
