<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('retail:expire-orders')->everyFiveMinutes()->withoutOverlapping();
