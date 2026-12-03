<?php

namespace App\Console\Commands;

use App\Models\Shop;
use App\Services\BillingService;
use Illuminate\Console\Command;

/** Nightly safety net: re-read each subscription from Stripe and re-check the barber count. */
class SyncBilling extends Command
{
    protected $signature = 'billing:sync';

    protected $description = 'Refresh shop subscriptions from Stripe and bill the current number of barbers';

    public function handle(BillingService $billing): int
    {
        if (! $billing->enabled()) {
            return self::SUCCESS;
        }

        $count = 0;
        Shop::whereNotNull('subscription_id')->each(function (Shop $shop) use ($billing, &$count) {
            try {
                $billing->syncSubscription($shop->subscription_id);
                $count++;
            } catch (\Throwable $e) {
                report($e);
                $this->warn("Shop {$shop->id}: {$e->getMessage()}");
            }
        });

        $this->info("Synced $count subscription(s).");

        return self::SUCCESS;
    }
}
