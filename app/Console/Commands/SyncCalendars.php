<?php

namespace App\Console\Commands;

use App\Models\Staff;
use App\Services\CalendarSync;
use Illuminate\Console\Command;

class SyncCalendars extends Command
{
    protected $signature = 'calendars:sync';

    protected $description = 'Read team members\' own calendars and block their busy times from online booking';

    public function handle(CalendarSync $sync): int
    {
        $count = 0;
        Staff::with('shop')->whereNotNull('calendar_feed_url')->where('is_active', true)
            ->each(function (Staff $staff) use ($sync, &$count) {
                $sync->sync($staff);
                $count++;
            });

        $this->info("Synced {$count} calendar(s).");

        return self::SUCCESS;
    }
}
