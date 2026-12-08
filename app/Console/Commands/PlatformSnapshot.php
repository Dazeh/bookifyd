<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\EmailLog;
use App\Models\SmsLog;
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
            'active' => Shop::real()->inBillingState('active')->count(),
            'trialing' => Shop::real()->inBillingState('trialing')->count(),
            'grace' => Shop::real()->inBillingState('grace')->count(),
            'shops' => Shop::real()->count(),
            'live_shops' => Shop::real()->published()->count(),
        ]);

        $pruned = EmailLog::where('created_at', '<', now()->subDays(EmailLog::KEEP_DAYS))->delete();

        // Old texts: the number and message go, the counts stay for the monthly totals.
        SmsLog::where('created_at', '<', now()->subDays(SmsLog::KEEP_DETAILS_DAYS))->whereNotNull('to')->update(['to' => null, 'body' => null]);

        $this->info("Recorded {$stat->date->toDateString()}: {$stat->active} paying, {$stat->trialing} on trial. Pruned $pruned old email log entries.");

        return self::SUCCESS;
    }
}
