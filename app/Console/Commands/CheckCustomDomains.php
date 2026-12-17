<?php

namespace App\Console\Commands;

use App\Models\Shop;
use App\Services\CustomDomains;
use Illuminate\Console\Command;

/**
 * Shops' own domains: switches on the ones whose DNS and certificate are now ready, and
 * switches off any that have stopped pointing here (the site carries on at its subdomain).
 */
class CheckCustomDomains extends Command
{
    protected $signature = 'domains:check';

    protected $description = 'Check shops\' own domains and switch them on or off';

    public function handle(CustomDomains $domains): int
    {
        if (! CustomDomains::enabled()) {
            return self::SUCCESS;
        }

        Shop::whereNotNull('custom_domain')
            // Waiting ones every hour; live ones once a day.
            ->where(fn ($q) => $q->whereNull('custom_domain_verified_at')
                ->orWhereNull('custom_domain_checked_at')
                ->orWhere('custom_domain_checked_at', '<', now()->subDay()))
            ->each(function (Shop $shop) use ($domains) {
                $live = $domains->check($shop);
                $this->line($shop->custom_domain.': '.($live ? 'live' : $shop->custom_domain_error));
            });

        return self::SUCCESS;
    }
}
