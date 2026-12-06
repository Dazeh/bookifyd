<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\EmailLog;
use App\Models\PlatformStat;
use App\Models\Shop;
use App\Services\BillingService;
use Illuminate\Console\Command;

/** Records today's revenue and subscriber numbers (the history behind admin → Growth), and tidies old logs. */
class PlatformSnapshot extends Command
{
    protected $signature = 'platform:snapshot';

    protected $description = "Record today's platform numbers and prune old email log entries";

    public function handle(BillingService $billing): int
    {
        $stat = PlatformStat::updateOrCreate(['date' => today()->toDateString()], [
            'mrr' => $billing->enabled() ? $billing->monthlyRecurringRevenue() : null,
            'active' => Shop::inBillingState('active')->count(),
            'trialing' => Shop::inBillingState('trialing')->count(),
            'grace' => Shop::inBillingState('grace')->count(),
            'shops' => Shop::count(),
            'live_shops' => Shop::published()->count(),
        ]);

        $pruned = EmailLog::where('created_at', '<', now()->subDays(EmailLog::KEEP_DAYS))->delete();

        $this->info("Recorded {$stat->date->toDateString()}: {$stat->active} paying, {$stat->trialing} on trial. Pruned $pruned old email log entries.");

        return self::SUCCESS;
    }
}
