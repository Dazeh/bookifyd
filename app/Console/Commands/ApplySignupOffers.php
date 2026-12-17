<?php

namespace App\Console\Commands;

use App\Models\Shop;
use App\Services\BillingService;
use Illuminate\Console\Command;

/**
 * Hourly: put each shop's sign-up offer on its subscription just before its free trial ends.
 * (A coupon's months count from when it's added, so adding it at sign-up would waste some on the trial.)
 */
class ApplySignupOffers extends Command
{
    protected $signature = 'billing:apply-signup-offers';

    protected $description = 'Add sign-up offers to subscriptions whose free trial is about to end';

    public function handle(BillingService $billing): int
    {
        if (! $billing->enabled()) {
            return self::SUCCESS;
        }

        $applied = 0;
        $billing->shopsDueSignupOffer()->each(function (Shop $shop) use ($billing, &$applied) {
            try {
                $applied += (int) $billing->applySignupOffer($shop);
            } catch (\Throwable $e) {
                report($e);
                $this->warn("Shop {$shop->id}: {$e->getMessage()}");
            }
        });

        $this->info("Applied $applied sign-up ".str('offer')->plural($applied).'.');

        return self::SUCCESS;
    }
}
