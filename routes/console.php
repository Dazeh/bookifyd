<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('bookings:expire-holds')->everyFiveMinutes();
Schedule::command('bookings:send-reminders')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('billing:sync')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('billing:apply-price-changes')->hourly()->withoutOverlapping();
