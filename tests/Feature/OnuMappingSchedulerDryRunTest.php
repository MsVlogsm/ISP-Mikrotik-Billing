<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule as ScheduleSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use ReflectionProperty;
use Tests\TestCase;

class OnuMappingSchedulerDryRunTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduled_vsol_opm_sync_calls_the_opm_only_command(): void
    {
        $event = collect(app(ScheduleSchedule::class)->events())->first(
            fn ($event) => $event instanceof CallbackEvent && $event->description === 'vsol-opm-readings-sync'
        );

        $this->assertInstanceOf(CallbackEvent::class, $event);

        Artisan::shouldReceive('output')->twice()->andReturn('');
        Artisan::shouldReceive('call')->once()
            ->with('olt:sync-opm-readings', [])
            ->andReturn(0);

        $callback = (new ReflectionProperty(CallbackEvent::class, 'callback'))->getValue($event);
        $callback();

        $this->assertDatabaseHas('automation_sync_statuses', [
            'task_key' => 'vsol-opm-readings-sync',
            'status' => 'success',
        ]);
    }

    public function test_scheduled_onu_mapping_sync_forwards_dry_run_option(): void
    {
        $event = collect(app(ScheduleSchedule::class)->events())->first(
            fn ($event) => $event instanceof CallbackEvent && $event->description === 'onu-mapping-sync'
        );

        $this->assertInstanceOf(CallbackEvent::class, $event);

        Artisan::shouldReceive('output')->twice()->andReturn('');
        Artisan::shouldReceive('call')->once()
            ->with('olt:sync-onu-mappings', ['--dry-run' => true])
            ->andReturn(0);

        $callback = (new ReflectionProperty(CallbackEvent::class, 'callback'))->getValue($event);
        $callback();

        $this->assertDatabaseHas('automation_sync_statuses', [
            'task_key' => 'onu-mapping-sync',
            'status' => 'success',
        ]);
    }
}
