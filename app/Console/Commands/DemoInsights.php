<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Shop;
use App\Models\SubscriptionPayment;
use App\Services\DemoData;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Local demo data for the Insights pages: a year of bookings, clients and reviews per shop
 * (App\Services\DemoData) and platform subscription payments ("in_demo_…" invoices).
 * On the live site, use demo shops instead: Admin → the shop → "Fill with demo data".
 */
class DemoInsights extends Command
{
    protected $signature = 'demo:insights {shop?* : Shop slugs (default: every shop with a team and services)} {--remove : Delete all demo data instead}';

    protected $description = 'Fill the Insights pages with a year of demo bookings and payments (local only)';

    public function handle(DemoData $demo): int
    {
        if (app()->isProduction()) {
            $this->error('Demo data is for local use only. For a demo shop, use Admin → the shop → "Fill with demo data".');

            return self::FAILURE;
        }

        $shops = Shop::with(['openingHours', 'staff', 'services.staff'])
            ->when($this->argument('shop'), fn ($q, $slugs) => $q->whereIn('slug', $slugs))
            ->get();

        $shops->each(fn (Shop $shop) => $demo->clear($shop));
        SubscriptionPayment::where('stripe_invoice_id', 'like', 'in_demo_%')->delete();
        Booking::where('source', 'demo')->delete();   // left by older versions of this command

        if ($this->option('remove')) {
            $this->info('Demo data removed.');

            return self::SUCCESS;
        }

        $shops = $shops->filter(fn (Shop $shop) => $demo->canFill($shop));
        if ($shops->isEmpty()) {
            $this->warn('No shops with both team members and services to fill.');

            return self::FAILURE;
        }

        foreach ($shops as $shop) {
            $made = $demo->fill($shop);
            $this->line("  {$shop->name}: {$made['bookings']} bookings, {$made['reviews']} reviews");
        }

        $payments = $this->seedPayments($shops);
        $this->info("Done. Added $payments demo subscription payments. Remove it all with: php artisan demo:insights --remove");

        return self::SUCCESS;
    }

    /** Monthly subscription payments: each shop joined at some point in the last year. */
    private function seedPayments($shops): int
    {
        $count = 0;
        foreach (Shop::all() as $shop) {
            $joined = CarbonImmutable::now()->subMonths(mt_rand(1, 11))->startOfMonth()->addDays(mt_rand(0, 27));
            $extra = $shops->contains('id', $shop->id) ? max(0, $shop->staff()->count() - 1) : 0;
            for ($paid = $joined->addDays(14); $paid <= now(); $paid = $paid->addMonth()) {   // after a 14-day trial
                SubscriptionPayment::create([
                    'shop_id' => $shop->id,
                    'stripe_invoice_id' => 'in_demo_'.Str::random(14),
                    'amount' => 2900 + $extra * 1000,
                    'currency' => 'gbp',
                    'paid_at' => $paid,
                ]);
                $count++;
            }
        }

        return $count;
    }
}
