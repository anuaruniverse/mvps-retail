<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('retail:expire-orders')->everyFiveMinutes()->withoutOverlapping();

Schedule::command('retail:daily-briefs')->hourly()->withoutOverlapping();
