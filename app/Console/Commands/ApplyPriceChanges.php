<?php

namespace App\Console\Commands;

use App\Models\PriceChange;
use App\Services\BillingService;
use Illuminate\Console\Command;

/** Once a price change's notice period is over, move the subscribers who were told about it. */
class ApplyPriceChanges extends Command
{
    protected $signature = 'billing:apply-price-changes';

    protected $description = 'Move existing subscribers onto new prices once their notice period has passed';

    public function handle(BillingService $billing): int
    {
        if (! $billing->enabled()) {
            return self::SUCCESS;
        }

        PriceChange::pending()->where('effective_at', '<=', now())->orderBy('effective_at')
            ->each(function (PriceChange $change) use ($billing) {
                $moved = $billing->applyPriceChange($change);
                $this->info("Price change #{$change->id}: moved $moved subscriber(s).");
            });

        return self::SUCCESS;
    }
}
