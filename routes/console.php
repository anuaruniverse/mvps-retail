<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Shared hosting may disable proc_open. Named callbacks keep scheduler mutexes
// while running Artisan in this process instead of spawning a PHP subprocess.
foreach ([
    'retail:expire-orders' => 'everyFiveMinutes',
    'retail:daily-briefs' => 'hourly',
    'retail:prune-imports' => 'daily',
] as $command => $frequency) {
    Schedule::call(function () use ($command): void {
        if (Artisan::call($command) !== 0) {
            throw new RuntimeException('Scheduled command failed: '.$command);
        }
    })->name($command)->{$frequency}()->withoutOverlapping();
}
