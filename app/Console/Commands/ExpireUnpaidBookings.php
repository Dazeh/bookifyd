<?php

namespace App\Console\Commands;

use App\Services\BookingService;
use Illuminate\Console\Command;

class ExpireUnpaidBookings extends Command
{
    protected $signature = 'bookings:expire-holds';

    protected $description = 'Cancel bookings whose deposit was not paid before the hold expired';

    public function handle(BookingService $bookings): int
    {
        $this->info('Released '.$bookings->expireUnpaidHolds().' unpaid booking(s).');

        return self::SUCCESS;
    }
}
