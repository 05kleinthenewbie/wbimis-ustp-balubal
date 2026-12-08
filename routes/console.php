<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('students:prune-documents')->daily()->withoutOverlapping();

Schedule::command('bookings:complete-past')
    ->hourly()
    ->description('Complete past approved bookings');
