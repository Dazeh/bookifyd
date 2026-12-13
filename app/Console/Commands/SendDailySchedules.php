<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Shop;
use App\Models\Staff;
use App\Notifications\DailySchedule;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Each team member's day, emailed from 7am shop time: who's in, when, and for what. Only on
 * days they have bookings, once a day, and they can turn it off on their profile.
 */
class SendDailySchedules extends Command
{
    protected $signature = 'staff:send-daily-schedule';

    protected $description = 'Email each team member their bookings for the day';

    public const SEND_FROM_HOUR = 7;

    public function handle(): int
    {
        $sent = 0;

        Shop::query()->each(function (Shop $shop) use (&$sent) {
            if (! $shop->isLive()) {
                return;
            }

            $now = CarbonImmutable::now($shop->timezone);
            if ($now->hour < self::SEND_FROM_HOUR || $now->hour >= 12) {
                return;   // too early, or too late to be useful
            }
            $today = $now->toDateString();

            $staff = $shop->staff()->where('is_active', true)->where('daily_email', true)
                ->where(fn ($q) => $q->whereNull('daily_email_sent_on')->orWhere('daily_email_sent_on', '<', $today))
                ->with('user')->get();

            foreach ($staff as $member) {
                $member->forceFill(['daily_email_sent_on' => $today])->save();

                $email = $member->user?->email ?? $member->email;
                $bookings = Booking::with('customer', 'service', 'extras')
                    ->where('staff_id', $member->id)->blocking()
                    ->whereBetween('starts_at', [$now->startOfDay()->utc(), $now->endOfDay()->utc()])
                    ->orderBy('starts_at')->get();

                if (! $email || $bookings->isEmpty()) {
                    continue;
                }

                Notification::route('mail', $email)->notify(new DailySchedule($member, $bookings));
                $sent++;
            }
        });

        $this->info("Sent {$sent} daily schedule(s).");

        return self::SUCCESS;
    }
}
