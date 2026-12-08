<?php

use App\Support\Health;
use Illuminate\Support\Facades\Schedule;

// Proof the cron job is running (admin → System).
Schedule::call(fn () => Health::mark('scheduler'))->everyMinute()->name('heartbeat');

Schedule::command('bookings:expire-holds')->everyFiveMinutes();
Schedule::command('bookings:send-reminders')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('billing:sync')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('billing:apply-price-changes')->hourly()->withoutOverlapping();
Schedule::command('analytics:rollup')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('platform:snapshot')->dailyAt('23:50')->withoutOverlapping();
Schedule::command('shops:nudge')->dailyAt('10:00')->withoutOverlapping();
Schedule::command('bookings:request-reviews')->hourly()->withoutOverlapping();
Schedule::command('bookings:send-rebook-reminders')->dailyAt('10:30')->withoutOverlapping();
Schedule::command('calendars:sync')->everyFifteenMinutes()->withoutOverlapping()->runInBackground();
Schedule::call(fn () => \App\Services\Waitlist::prune())->dailyAt('03:30')->name('waitlist-prune');
Schedule::call(fn () => \App\Support\BookingPhotos::prune())->dailyAt('03:35')->name('booking-photos-prune');
// Forget errors not seen for 30 days (admin → System → Errors).
Schedule::command('model:prune', ['--model' => [\App\Models\ErrorReport::class]])->dailyAt('03:40');

// Emails go out from the queue, worked by a Forge background process (php artisan queue:work).
