<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('bookings:expire-holds')->everyFiveMinutes();
Schedule::command('bookings:send-reminders')->everyFifteenMinutes()->withoutOverlapping();
