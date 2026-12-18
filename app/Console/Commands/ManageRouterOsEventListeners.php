<?php

namespace App\Console\Commands;

use App\Models\RouterList;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;
use Throwable;

class ManageRouterOsEventListeners extends Command
{
    protected $signature = 'app:manage-routeros-event-listeners';

    protected $description = 'Supervise one persistent RouterOS event listener process per connected router';

    private bool $shouldRun = true;

    public function handle(): int
    {
        if (function_exists('pcntl_signal')) {
            $this->trap([SIGTERM, SIGINT], fn () => $this->shouldRun = false);
        }

        $terminationSignal = defined('SIGTERM') ? SIGTERM : 15;

        /** @var array<string, Process> $workers */
        $workers = [];

        while ($this->shouldRun) {
            $routerNames = RouterList::query()
                ->where('action', 'connected')
                ->whereNotNull('api_port')
                ->pluck('router_name')
                ->map(fn ($name) => (string) $name)
                ->all();

            foreach ($routerNames as $routerName) {
                if (! isset($workers[$routerName]) || ! $workers[$routerName]->isRunning()) {
                    try {
                        $process = new Process([
                            PHP_BINARY,
                            base_path('artisan'),
                            'app:listen-routeros-events',
                            '--router='.$routerName,
                        ], base_path());

                        $process->disableOutput();
                        $process->setTimeout(null);
                        $process->start();
                        $workers[$routerName] = $process;
                        $this->line($routerName.': listener worker started.');
                    } catch (Throwable $exception) {
                        report($exception);
                        $this->warn($routerName.': listener worker could not start.');
                    }
                }
            }

            foreach (array_keys($workers) as $routerName) {
                if (! in_array($routerName, $routerNames, true)) {
                    $workers[$routerName]->stop(3, $terminationSignal);
                    unset($workers[$routerName]);
                    $this->line($routerName.': listener worker stopped.');
                }
            }

            sleep(5);
        }

        foreach ($workers as $process) {
            if ($process->isRunning()) {
                $process->stop(5, $terminationSignal);
            }
        }

        return self::SUCCESS;
    }
}
