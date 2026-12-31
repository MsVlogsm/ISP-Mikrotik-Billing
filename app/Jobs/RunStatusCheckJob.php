<?php

namespace App\Jobs;

use App\Models\StatusCheckTarget;
use App\Services\Network\StatusCheckIncidentManager;
use App\Services\Network\StatusCheckRunner;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

class RunStatusCheckJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 20;
    public int $uniqueFor = 120;

    public function __construct(public int $targetId) {}

    public function uniqueId(): string
    {
        return 'status-check-target:'.$this->targetId;
    }

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping($this->uniqueId()))
                ->expireAfter($this->timeout + 10)
                ->dontRelease(),
        ];
    }

    public function handle(StatusCheckRunner $runner, StatusCheckIncidentManager $incidents): void
    {
        $target = StatusCheckTarget::query()
            ->where('is_enabled', true)
            ->find($this->targetId);

        if (! $target) {
            return;
        }

        $result = $runner->run($target);
        $incidents->record($target, $result);
    }
}
