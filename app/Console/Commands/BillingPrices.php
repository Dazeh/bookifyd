<?php

namespace App\Console\Commands;

use App\Models\Shop;
use App\Services\BillingService;
use App\Services\StripeService;
use Illuminate\Console\Command;

/**
 * Create (or change) the subscription prices in Stripe. Stripe prices can't be edited,
 * so a change makes new ones: new sign-ups get them straight away, and existing
 * subscribers keep their old price unless you pass --move-existing.
 */
class BillingPrices extends Command
{
    protected $signature = 'billing:prices
        {--base= : Monthly plan price, e.g. 29 or 29.99}
        {--extra= : Price per extra barber per month, e.g. 10}
        {--currency=gbp : Currency for new prices}
        {--write-env : Save the new price IDs to .env}
        {--move-existing : Also move current subscribers onto the new prices from their next bill}';

    protected $description = 'Show, create or change the shop subscription prices in Stripe';

    public function handle(StripeService $stripe, BillingService $billing): int
    {
        if (! $stripe->enabled()) {
            $this->error('Set STRIPE_SECRET first.');

            return self::FAILURE;
        }

        $client = $stripe->client();
        $oldBase = config('billing.base_price');
        $oldExtra = config('billing.extra_barber_price');

        if ($this->option('base') === null && $this->option('extra') === null) {
            $this->showCurrent($client, $oldBase, $oldExtra);

            return self::SUCCESS;
        }

        if (($this->option('base') === null || $this->option('extra') === null) && (! $oldBase || ! $oldExtra)) {
            $this->error('No prices exist yet, so give both --base and --extra.');

            return self::FAILURE;
        }

        // Keep every price under one Stripe product so invoices and reports stay together.
        $product = $oldBase
            ? $client->prices->retrieve($oldBase)->product
            : $client->products->create(['name' => config('app.name').' subscription'])->id;

        $currency = strtolower($this->option('currency'));
        $newBase = $this->option('base') !== null ? $this->createPrice($client, $product, $this->option('base'), $currency, 'base', 'Monthly plan') : $oldBase;
        $newExtra = $this->option('extra') !== null ? $this->createPrice($client, $product, $this->option('extra'), $currency, 'extra_barber', 'Extra barber') : $oldExtra;

        $this->newLine();
        $this->info('New prices created in Stripe.');
        $this->line("STRIPE_PRICE_BASE=$newBase");
        $this->line("STRIPE_PRICE_EXTRA_BARBER=$newExtra");

        if ($this->option('write-env')) {
            $this->writeEnv(['STRIPE_PRICE_BASE' => $newBase, 'STRIPE_PRICE_EXTRA_BARBER' => $newExtra]);
            $this->info('Saved to .env. Run "php artisan config:clear" if you cache config.');
        } else {
            $this->comment('Put those two lines in .env (or re-run with --write-env).');
        }

        if ($this->option('move-existing')) {
            $moved = $this->moveExisting($client, ['base' => [$oldBase, $newBase], 'extra_barber' => [$oldExtra, $newExtra]]);
            $this->info("Moved $moved subscriber(s) to the new prices, starting from their next bill.");
        } elseif ($oldBase) {
            $this->comment('Existing subscribers keep their current prices. Re-run with --move-existing to change theirs too.');
        }

        return self::SUCCESS;
    }

    private function createPrice($client, string $product, string $amount, string $currency, string $role, string $name): string
    {
        abort_unless(is_numeric($amount) && $amount >= 0, 1, "Invalid amount: $amount");

        return $client->prices->create([
            'product' => $product,
            'currency' => $currency,
            'unit_amount' => (int) round($amount * 100),
            'recurring' => ['interval' => 'month'],
            'nickname' => $name,
            // BillingService finds the "extra barber" line by this role, whatever the price ID.
            'metadata' => ['role' => $role],
        ])->id;
    }

    private function showCurrent($client, ?string $base, ?string $extra): void
    {
        if (! $base || ! $extra) {
            $this->warn('Billing is off: no prices set. Create them with e.g.  php artisan billing:prices --base=29 --extra=10 --write-env');

            return;
        }

        $show = fn ($id) => ($p = $client->prices->retrieve($id)) ? strtoupper($p->currency).' '.number_format($p->unit_amount / 100, 2)."/month ($id)" : $id;
        $this->line('Monthly plan:  '.$show($base).', includes '.config('billing.included_barbers').' barber(s)');
        $this->line('Extra barber:  '.$show($extra));
        $this->line('Free trial:    '.config('billing.trial_days').' days. Grace after a failed payment: '.config('billing.grace_days').' days');
    }

    /**
     * Swap each subscriber's items to the new prices without charging anything now.
     *
     * @param  array<string, array{0: ?string, 1: string}>  $prices  role => [old price ID, new price ID]
     */
    private function moveExisting($client, array $prices): int
    {
        $moved = 0;

        Shop::whereNotNull('subscription_id')
            ->whereNotIn('subscription_status', ['canceled', 'incomplete_expired'])
            ->each(function (Shop $shop) use ($client, $prices, &$moved) {
                $subscription = $client->subscriptions->retrieve($shop->subscription_id);

                $items = collect($subscription->items->data)
                    ->map(function ($item) use ($prices) {
                        // Which line is it? By the role we tag prices with, else by the current price ID.
                        $role = $item->price->metadata->role
                            ?? collect($prices)->search(fn ($pair) => $pair[0] === $item->price->id);
                        $new = $prices[$role][1] ?? null;

                        return $new && $new !== $item->price->id ? ['id' => $item->id, 'price' => $new] : null;
                    })
                    ->filter()->values()->all();

                if ($items) {
                    $client->subscriptions->update($subscription->id, ['items' => $items, 'proration_behavior' => 'none']);
                    $moved++;
                }
            });

        return $moved;
    }

    private function writeEnv(array $values): void
    {
        $path = base_path('.env');
        $env = file_exists($path) ? file_get_contents($path) : '';

        foreach ($values as $key => $value) {
            $line = "$key=$value";
            $env = preg_match("/^$key=.*$/m", $env)
                ? preg_replace("/^$key=.*$/m", $line, $env)
                : rtrim($env)."\n$line\n";
        }

        file_put_contents($path, $env);
    }
}
