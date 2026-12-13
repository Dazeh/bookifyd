<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Shop;
use App\Notifications\HappyBirthday;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * A happy-birthday email from shops that switched them on, from 9am shop time, once a year,
 * to clients whose birthday the shop has added. People born on 29 February hear on the 28th
 * in other years.
 */
class SendBirthdayMessages extends Command
{
    protected $signature = 'clients:send-birthday-messages';

    protected $description = 'Email clients on their birthday, for shops that send them';

    public function handle(): int
    {
        $sent = 0;

        Shop::where('birthday_messages', true)->each(function (Shop $shop) use (&$sent) {
            $now = CarbonImmutable::now($shop->timezone);
            if (! $shop->isLive() || $now->hour < 9) {
                return;
            }

            $today = $now->format('m-d');
            $leapDayToday = $today === '02-28' && ! $now->isLeapYear();

            Customer::where('shop_id', $shop->id)
                ->whereNotNull('birthday')
                ->whereNull('blocked_at')
                ->where(fn ($q) => $q->whereNull('birthday_sent_year')->orWhere('birthday_sent_year', '<', $now->year))
                ->get()
                ->filter(fn (Customer $c) => $c->birthday->format('m-d') === $today || ($leapDayToday && $c->birthday->format('m-d') === '02-29'))
                ->each(function (Customer $customer) use ($shop, $now, &$sent) {
                    $customer->forceFill(['birthday_sent_year' => $now->year])->save();

                    if ($customer->wantsFollowUps()) {
                        $customer->notify(new HappyBirthday($shop));
                        $sent++;
                    }
                });
        });

        $this->info("Sent {$sent} birthday message(s).");

        return self::SUCCESS;
    }
}
