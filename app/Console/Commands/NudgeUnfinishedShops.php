<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Shop;
use App\Notifications\ShopSetupNudge;
use Illuminate\Console\Command;

/**
 * Emails the owner of each shop that still isn't published 3 days after signing up, once, listing
 * what's left to do. Only when an owner admin has switched it on (admin → Settings).
 */
class NudgeUnfinishedShops extends Command
{
    protected $signature = 'shops:nudge {--force : Run even if nudges are switched off}';

    protected $description = 'Remind owners of unpublished shops to finish setting up';

    public function handle(): int
    {
        if (! config('platform.nudges') && ! $this->option('force')) {
            $this->line('Setup reminders are switched off (admin → Settings).');

            return self::SUCCESS;
        }

        $sent = 0;
        Shop::with('owner')
            ->where('is_published', false)->whereNull('suspended_at')->whereNull('nudged_at')
            ->whereBetween('created_at', [now()->subDays(30), now()->subDays(3)])
            ->whereHas('owner', fn ($q) => $q->whereNull('email_opt_out_at'))
            ->each(function (Shop $shop) use (&$sent) {
                if (! $shop->setupGaps()) {
                    return;
                }
                $shop->owner->notify(new ShopSetupNudge($shop));
                $shop->forceFill(['nudged_at' => now()])->saveQuietly();
                ActivityLog::record('shop.nudged', 'Sent a "finish setting up" reminder', $shop);
                $sent++;
            });

        $this->info("Sent $sent reminder(s).");

        return self::SUCCESS;
    }
}
