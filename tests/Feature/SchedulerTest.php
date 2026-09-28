<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SchedulerTest extends TestCase
{
    public function test_scheduled_tasks_run_in_process_with_distinct_mutexes(): void
    {
        $events = app(Schedule::class)->events();
        $this->assertCount(3, $events);
        $this->assertCount(3, array_unique(array_map(fn ($event) => $event->mutexName(), $events)));

        foreach ($events as $event) {
            Artisan::shouldReceive('call')->once()->with($event->description)->andReturn(0);
            $event->run($this->app);
            $this->assertSame(0, $event->exitCode);
            $this->assertFalse($event->mutex->exists($event));
        }
    }

    public function test_existing_mutex_prevents_duplicate_execution(): void
    {
        $event = app(Schedule::class)->events()[0];
        $this->assertTrue($event->mutex->create($event));
        try {
            Artisan::shouldReceive('call')->never();
            $event->run($this->app);
            $this->assertTrue($event->mutex->exists($event));
        } finally {
            $event->mutex->forget($event);
        }
    }

    public function test_failed_command_is_reported_and_mutex_released(): void
    {
        $event = app(Schedule::class)->events()[0];
        Artisan::shouldReceive('call')->once()->with($event->description)->andReturn(1);
        try {
            $event->run($this->app);
            $this->fail('A failed scheduled command must not be reported as successful.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Scheduled command failed: retail:expire-orders', $exception->getMessage());
        }
        $this->assertSame(1, $event->exitCode);
        $this->assertFalse($event->mutex->exists($event));
    }
}
