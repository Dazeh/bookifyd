<?php

namespace App\Console\Commands;

use App\Models\Shop;
use App\Services\SiteAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Nightly: turn the last few days of website visits into daily totals, then clear out old visits. */
class RollupSiteAnalytics extends Command
{
    protected $signature = 'analytics:rollup {--days=4 : How many recent days to (re)count}';

    protected $description = 'Add up shop website visits into daily totals and delete old raw visits';

    public function handle(SiteAnalytics $analytics): int
    {
        $days = max(1, (int) $this->option('days'));
        $shopIds = DB::table('site_visits')->where('created_at', '>=', now()->subDays($days + 1))->distinct()->pluck('shop_id');

        foreach (Shop::whereIn('id', $shopIds)->get() as $shop) {
            $yesterday = CarbonImmutable::now($shop->timezone)->subDay();
            $analytics->rollup($shop, $yesterday->subDays($days - 1), $yesterday);
        }

        $pruned = $analytics->prune();
        $this->info("Counted {$shopIds->count()} ".str('shop')->plural($shopIds->count()).", cleared {$pruned} old ".str('visit')->plural($pruned).'.');

        return self::SUCCESS;
    }
}
