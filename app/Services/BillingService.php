<?php

namespace App\Services;

use App\Models\Shop;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Stripe\StripeClient;
use Stripe\Subscription;

/**
 * Shop subscriptions: a base monthly price (includes some barbers) plus a per-barber
 * price for each extra active, bookable team member, on one Stripe subscription.
 *
 * Stripe is the source of truth; we mirror the subscription's status onto the shop
 * (from the checkout return and from webhooks) so pages can check it without an API call.
 */
class BillingService
{
    public function __construct(private StripeService $stripe) {}

    public function enabled(): bool
    {
        return $this->stripe->enabled()
            && filled(config('billing.base_price'))
            && filled(config('billing.extra_barber_price'));
    }

    private function client(): StripeClient
    {
        return $this->stripe->client();
    }

    /* ---------------------------------------------------------------- the plan */

    /** Barbers that count towards the bill: active team members clients can book. */
    public function barberCount(Shop $shop): int
    {
        return $shop->staff()->bookable()->count();
    }

    public function extraBarbers(Shop $shop): int
    {
        return max(0, $this->barberCount($shop) - config('billing.included_barbers'));
    }

    /**
     * Prices as Stripe has them (so they always match what's charged), cached for an hour.
     *
     * @return array{base: int, extra: int, currency: string}|null  amounts in minor units
     */
    public function prices(): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $base = config('billing.base_price');
        $extra = config('billing.extra_barber_price');

        return Cache::remember("billing.prices.$base.$extra", now()->addHour(), function () use ($base, $extra) {
            $basePrice = $this->client()->prices->retrieve($base);
            $extraPrice = $this->client()->prices->retrieve($extra);

            return ['base' => $basePrice->unit_amount, 'extra' => $extraPrice->unit_amount, 'currency' => $basePrice->currency];
        });
    }

    /** What the shop will pay per month at its current team size, in minor units. */
    public function monthlyTotal(Shop $shop): ?int
    {
        $prices = $this->prices();

        return $prices ? $prices['base'] + $this->extraBarbers($shop) * $prices['extra'] : null;
    }

    /* ---------------------------------------------------------------- signing up */

    /** Stripe Checkout for a new subscription; returns the URL to send the owner to. */
    public function checkoutUrl(Shop $shop): string
    {
        $lineItems = [['price' => config('billing.base_price'), 'quantity' => 1]];
        if ($extra = $this->extraBarbers($shop)) {
            $lineItems[] = ['price' => config('billing.extra_barber_price'), 'quantity' => $extra];
        }

        $subscriptionData = ['metadata' => ['shop_id' => $shop->id]];
        // One free trial per shop: not again after cancelling and coming back.
        if (! $shop->trial_ends_at && config('billing.trial_days') > 0) {
            $subscriptionData['trial_period_days'] = config('billing.trial_days');
        }

        return $this->client()->checkout->sessions->create([
            'mode' => 'subscription',
            'customer' => $this->customerId($shop),
            'client_reference_id' => (string) $shop->id,
            'line_items' => $lineItems,
            'payment_method_collection' => 'always',   // card up front, even during the trial
            'subscription_data' => $subscriptionData,
            'metadata' => ['shop_id' => $shop->id, 'purpose' => 'subscription'],
            'success_url' => route('dashboard.billing.return').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('dashboard.billing'),
        ])->url;
    }

    /** After Checkout: confirm the session belongs to this shop and record the subscription. */
    public function completeCheckout(Shop $shop, string $sessionId): bool
    {
        $session = $this->client()->checkout->sessions->retrieve($sessionId, ['expand' => ['subscription']]);

        if ($session->client_reference_id !== (string) $shop->id || $session->mode !== 'subscription' || ! $session->subscription) {
            return false;
        }

        $this->syncSubscription($session->subscription);

        return true;
    }

    /** Stripe's customer portal: card, invoices, cancelling. */
    public function portalUrl(Shop $shop): string
    {
        return $this->client()->billingPortal->sessions->create([
            'customer' => $this->customerId($shop),
            'return_url' => route('dashboard.billing'),
        ])->url;
    }

    private function customerId(Shop $shop): string
    {
        if (! $shop->billing_customer_id) {
            $customer = $this->client()->customers->create([
                'name' => $shop->name,
                'email' => $shop->owner->email,
                'metadata' => ['shop_id' => $shop->id],
            ]);
            $shop->forceFill(['billing_customer_id' => $customer->id])->save();
        }

        return $shop->billing_customer_id;
    }

    /* ---------------------------------------------------------------- keeping in sync */

    /** Mirror a Stripe subscription onto its shop (checkout return and webhooks). */
    public function syncSubscription(Subscription|string $subscription): ?Shop
    {
        if (is_string($subscription)) {
            $subscription = $this->client()->subscriptions->retrieve($subscription);
        }

        $shop = Shop::find($subscription->metadata->shop_id ?? null)
            ?? Shop::where('subscription_id', $subscription->id)->first();

        // Only trust it if it's this shop's own billing customer (the webhook also receives Connect events).
        if (! $shop || ! $shop->billing_customer_id || $shop->billing_customer_id !== $subscription->customer) {
            return null;
        }

        // A newer subscription replaced this one (e.g. re-subscribed after cancelling): ignore the old one's events.
        if ($shop->subscription_id && $shop->subscription_id !== $subscription->id && $subscription->status === 'canceled') {
            return $shop;
        }

        $failing = in_array($subscription->status, ['past_due', 'unpaid'], true);
        $periodEnd = $subscription->items->data[0]->current_period_end ?? $subscription->current_period_end ?? null;

        $shop->forceFill([
            'subscription_id' => $subscription->id,
            'subscription_status' => $subscription->status,
            'trial_ends_at' => $subscription->trial_end ? Carbon::createFromTimestamp($subscription->trial_end) : $shop->trial_ends_at,
            'subscription_renews_at' => $periodEnd ? Carbon::createFromTimestamp($periodEnd) : null,
            // The grace period starts at the first failure and ends when they pay.
            'payment_failed_at' => $failing ? ($shop->payment_failed_at ?? now()) : null,
            'billed_extra_barbers' => $this->extraQuantityOn($subscription),
        ])->save();

        // The team may have changed while they were in Checkout.
        $this->syncBarbers($shop);

        return $shop;
    }

    /**
     * Charge for the current number of extra barbers. Stripe pro-rates the change:
     * adding one mid-month adds the remaining days to the next invoice; removing one credits them.
     */
    public function syncBarbers(Shop $shop): void
    {
        if (! $this->enabled() || ! $shop->subscription_id || in_array($shop->subscription_status, ['canceled', 'incomplete_expired'], true)) {
            return;
        }

        $wanted = $this->extraBarbers($shop);
        if ($wanted === $shop->billed_extra_barbers) {
            return;
        }

        $subscription = $this->client()->subscriptions->retrieve($shop->subscription_id);
        $item = $this->extraItemOn($subscription);
        $prorate = ['proration_behavior' => 'create_prorations'];

        if ($wanted === 0 && $item) {
            $this->client()->subscriptionItems->delete($item->id, $prorate);
        } elseif ($wanted > 0 && $item) {
            $this->client()->subscriptionItems->update($item->id, ['quantity' => $wanted] + $prorate);
        } elseif ($wanted > 0) {
            $this->client()->subscriptionItems->create([
                'subscription' => $subscription->id,
                'price' => config('billing.extra_barber_price'),
                'quantity' => $wanted,
            ] + $prorate);
        }

        $shop->forceFill(['billed_extra_barbers' => $wanted])->save();
    }

    /** The subscription's "extra barber" line, found by the price's role so it survives price changes. */
    public function extraItemOn(Subscription $subscription): ?object
    {
        foreach ($subscription->items->data as $item) {
            if (($item->price->metadata->role ?? null) === 'extra_barber' || $item->price->id === config('billing.extra_barber_price')) {
                return $item;
            }
        }

        return null;
    }

    private function extraQuantityOn(Subscription $subscription): int
    {
        return (int) ($this->extraItemOn($subscription)?->quantity ?? 0);
    }
}
