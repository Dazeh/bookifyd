<?php

namespace App\Console\Commands;

use App\Services\BillingService;
use App\Services\StripeService;
use App\Support\Money;
use Illuminate\Console\Command;

/**
 * Show or change the subscription prices (the same as Admin → Plans & pricing).
 * Stripe prices can't be edited, so a change makes new ones: new sign-ups get them
 * straight away, and existing subscribers keep theirs unless you pass --move-existing.
 */
class BillingPrices extends Command
{
    protected $signature = 'billing:prices
        {--base= : Monthly plan price, e.g. 29 or 29.99}
        {--extra= : Price per extra team member per month, e.g. 10}
        {--currency=gbp : Currency, only used for the very first prices}
        {--move-existing : Also move current subscribers (they are emailed first)}
        {--notice=30 : Days of notice before current subscribers move (0 = straight away)}';

    protected $description = 'Show, create or change the shop subscription prices';

    public function handle(StripeService $stripe, BillingService $billing): int
    {
        if (! $stripe->enabled()) {
            $this->error('Set STRIPE_SECRET first.');

            return self::FAILURE;
        }

        if ($this->option('base') === null && $this->option('extra') === null) {
            $this->showCurrent($billing);

            return self::SUCCESS;
        }

        $current = $billing->prices();
        if (($this->option('base') === null || $this->option('extra') === null) && ! $current) {
            $this->error('No prices exist yet, so give both --base and --extra.');

            return self::FAILURE;
        }

        foreach (['base', 'extra', 'notice'] as $option) {
            if ($this->option($option) !== null && (! is_numeric($this->option($option)) || $this->option($option) < 0)) {
                $this->error("Invalid --$option.");

                return self::FAILURE;
            }
        }

        $change = $billing->changePrices(
            base: $this->option('base') !== null ? Money::toMinor($this->option('base')) : $current['base'],
            extra: $this->option('extra') !== null ? Money::toMinor($this->option('extra')) : $current['extra'],
            appliesTo: $this->option('move-existing') ? 'everyone' : 'new',
            noticeDays: (int) $this->option('notice'),
            currency: $this->option('currency'),
        );

        $this->info('New prices are live for new sign-ups: '.$change->money($change->base_amount).' a month, '.$change->money($change->extra_amount).' per extra team member.');
        $this->line("STRIPE_PRICE_BASE={$change->base_price_id}");
        $this->line("STRIPE_PRICE_EXTRA_BARBER={$change->extra_price_id}");

        if ($change->applies_to === 'everyone') {
            $count = count($change->notified_shop_ids ?? []);
            $this->info($change->applied_at
                ? "Emailed and moved {$change->moved_count} subscriber(s), from their next bill."
                : "Emailed $count subscriber(s). They move on ".$change->effective_at->format('j F Y').', from their next bill after that.');
        } else {
            $this->comment('Existing subscribers keep their current prices. Use --move-existing to change theirs too.');
        }

        return self::SUCCESS;
    }

    private function showCurrent(BillingService $billing): void
    {
        $prices = $billing->prices();

        if (! $prices) {
            $this->warn('Billing is off: no prices set. Create them with e.g.  php artisan billing:prices --base=29 --extra=10');

            return;
        }

        $money = fn ($minor) => Money::format($minor, $prices['currency']);
        $this->line('Monthly plan:  '.$money($prices['base']).'/month ('.config('billing.base_price').'), includes '.config('billing.included_barbers').' team member(s)');
        $this->line('Extra member:  '.$money($prices['extra']).'/month ('.config('billing.extra_barber_price').')');
        $this->line('Free trial:    '.config('billing.trial_days').' days. Grace after a failed payment: '.config('billing.grace_days').' days');
    }
}
