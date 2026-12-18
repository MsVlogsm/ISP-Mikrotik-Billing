<?php

namespace App\Console\Commands;

use App\Models\RouterList;
use App\Services\MikrotikApiService;
use App\Services\RouterOsApiLogStream;
use App\Services\RouterOsEventCaptureService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

class ListenRouterOsEvents extends Command
{
    protected $signature = 'app:listen-routeros-events {--router=}';

    protected $description = 'Listen persistently for new PPP and interface events from one MikroTik router';

    private bool $shouldRun = true;

    public function handle(): int
    {
        $routerName = (string) $this->option('router');
        if ($routerName === '') {
            $this->error('A router name is required.');

            return self::INVALID;
        }

        if (function_exists('pcntl_signal')) {
            $this->trap([SIGTERM, SIGINT], fn () => $this->shouldRun = false);
        }

        $capture = app(RouterOsEventCaptureService::class);
        $retryDelay = 5;

        while ($this->shouldRun) {
            $router = RouterList::query()
                ->where('router_name', $routerName)
                ->where('action', 'connected')
                ->first();

            if (! $router || ! $router->api_port) {
                $this->warn($routerName.': router is disconnected or has no API port; listener is waiting.');
                sleep($retryDelay);

                continue;
            }

            $api = null;
            $tag = 'xlink-router-events-'.getmypid();
            $socket = null;

            try {
                $api = new MikrotikApiService(
                    $router->ip_address,
                    $router->api_port,
                    $router->username,
                    $router->password,
                    5,
                    (bool) $router->api_ssl
                );

                $socket = $api->startLogListener($tag);
                $stream = new RouterOsApiLogStream;

                // Listen first, then recover from the durable cursor. Events arriving
                // during recovery remain buffered on this socket and are deduplicated.
                Artisan::call('app:capture-routeros-events', ['--router' => $routerName]);

                $this->info($routerName.': persistent RouterOS log listener connected.');
                $retryDelay = 5;

                while ($this->shouldRun) {
                    foreach ($stream->readSentences($socket, 1, fn (): bool => ! $this->shouldRun) as $sentence) {
                        $entry = $stream->parseLogEntry($sentence);
                        if (! is_array($entry)) {
                            continue;
                        }

                        $logId = $entry['.id'] ?? null;
                        $log = [
                            'log_id' => $logId,
                            'time' => $entry['time'] ?? null,
                            'topics' => $entry['topics'] ?? '',
                            'message' => (string) ($entry['message'] ?? $entry['msg'] ?? ''),
                        ];

                        $capture->capture($routerName, [$log]);

                        // The cursor advances only during reconnect catch-up. Live events
                        // may overlap that snapshot, so updating it here could move it backward.
                    }
                }
            } catch (Throwable $exception) {
                Log::warning('RouterOS persistent event listener disconnected', [
                    'router' => $routerName,
                    'error' => $exception->getMessage(),
                ]);
                $this->warn($routerName.': listener disconnected; reconnecting.');
            } finally {
                if ($api !== null && is_resource($socket)) {
                    try {
                        $api->cancelLogListener($tag);
                    } catch (Throwable) {
                        @fclose($socket);
                    }
                }
            }

            if ($this->shouldRun) {
                sleep($retryDelay);
                $retryDelay = min($retryDelay * 2, 60);
            }
        }

        return self::SUCCESS;
    }
}

[executed on device: aix.xlinkbd.net (a87a5a4d-4660-4979-a6af-48f7cb1908ba)]