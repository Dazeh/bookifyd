<?php

namespace App\Services;

use App\Models\PriceChange;
use App\Models\Shop;
use App\Models\SignupCode;
use App\Models\Referral;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Notifications\ReferralRewarded;
use App\Notifications\SubscriptionPriceChanging;
use App\Support\Money;
use App\Support\PlatformSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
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

    /**
     * The prices a shop pays: its own subscription's (it may be on older prices),
     * or the current ones if it isn't subscribed.
     *
     * @return array{base: int, extra: int, currency: string}|null
     */
    public function pricesFor(Shop $shop): ?array
    {
        $current = $this->prices();

        if (! $current || ! $this->hasLiveSubscription($shop) || $shop->plan_base_amount === null) {
            return $current;
        }

        return ['base' => $shop->plan_base_amount, 'extra' => $shop->plan_extra_amount ?? $current['extra'], 'currency' => $current['currency']];
    }

    public function hasLiveSubscription(Shop $shop): bool
    {
        return $shop->subscription_id && ! in_array($shop->subscription_status, ['canceled', 'incomplete_expired'], true);
    }

    /** What the shop will pay per month at its current team size, in minor units. */
    public function monthlyTotal(Shop $shop): ?int
    {
        $prices = $this->pricesFor($shop);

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
        $trial = ! $shop->trial_ends_at && ($days = $this->trialDaysFor($shop)) > 0;
        if ($trial) {
            $subscriptionData['trial_period_days'] = $days;
        }

        $session = [
            'mode' => 'subscription',
            'customer' => $this->customerId($shop),
            'client_reference_id' => (string) $shop->id,
            'line_items' => $lineItems,
            'payment_method_collection' => 'always',   // card up front, even during the trial
            'subscription_data' => $subscriptionData,
            'metadata' => ['shop_id' => $shop->id, 'purpose' => 'subscription'],
            'success_url' => route('dashboard.billing.return').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route($shop->needsFirstSubscription() ? 'onboarding.trial' : 'dashboard.billing'),
        ];

        // With a trial, the offer goes on just before it ends (applySignupOffer): a coupon's months
        // count from when it's added, so adding it now would spend some of them on the free trial.
        // Without one, the first payment is today, so it goes on now.
        if (! $trial && $this->hasPendingSignupOffer($shop)) {
            $session['discounts'] = [['coupon' => $this->signupOfferCoupon($shop)]];
        }

        // Checkout can't show a discount that isn't attached yet, so say it in words instead.
        if ($trial && $this->hasPendingSignupOffer($shop)) {
            $session['custom_text'] = ['submit' => ['message' => $this->trialOfferMessage($shop, now()->addDays($days))]];
        }

        return $this->client()->checkout->sessions->create($session)->url;
    }

    /**
     * Shown above Checkout's button during a trial, e.g. "Code LAUNCH20 applied: 20% off your
     * first 3 months. Your first payment on 30 December 2026 will be £23.20 instead of £29.00."
     */
    private function trialOfferMessage(Shop $shop, Carbon $firstPayment): string
    {
        $offer = self::shopOfferLabel($shop);
        $message = ($shop->signupCode ? "Code {$shop->signupCode->code} applied: " : 'Sign-up offer: ').$offer.'.';

        $full = $this->monthlyTotal($shop);
        $currency = $this->pricesFor($shop)['currency'] ?? 'gbp';
        $discounted = $full === null ? null : (int) round($full * (100 - min(100, $shop->signup_offer_percent)) / 100);

        $message .= $full === null
            ? ' It starts with your first payment on '.$firstPayment->format('j F Y').'.'
            : ' Your first payment on '.$firstPayment->format('j F Y').' will be '.Money::format($discounted, $currency)
                .' instead of '.Money::format($full, $currency).'.';

        return $message.' The discount appears on your invoices from then on.';
    }

    /* ---------------------------------------------------------------- sign-up offer */

    /** "20% off your first 3 months", "Your first month free". */
    public static function offerLabel(int $percent, int $months): string
    {
        $period = $months === 1 ? 'first month' : "first $months months";

        return $percent >= 100 ? "Your $period free" : "$percent% off your $period";
    }

    /** Whether this shop has an offer it joined under that isn't on its subscription yet. */
    public function hasPendingSignupOffer(Shop $shop): bool
    {
        return $shop->signup_offer_percent > 0 && $shop->signup_offer_months > 0 && ! $shop->signup_offer_applied_at;
    }

    /** The offer still to come on a shop's subscription, e.g. "20% off your first 3 months". */
    public function offerFor(Shop $shop): ?string
    {
        return $this->hasPendingSignupOffer($shop) ? self::shopOfferLabel($shop) : null;
    }

    /** Whether this shop can still enter a sign-up code: before its first subscription only. */
    public function canUseSignupCode(Shop $shop): bool
    {
        return $this->enabled() && ! $shop->billing_exempt && ! $shop->subscription_id && ! $shop->trial_ends_at;
    }

    /**
     * Use a sign-up code for this shop, replacing any it entered before. The offer is copied onto
     * the shop, so it keeps it even if the code is changed or switched off before its trial ends.
     *
     * @return string|null  why it can't be used, or null when it worked
     */
    public function redeemSignupCode(Shop $shop, string $code): ?string
    {
        if (! $this->canUseSignupCode($shop)) {
            return 'Codes are only for new subscriptions.';
        }

        $signupCode = SignupCode::findByCode($code);
        if (! $signupCode) {
            return "We don't recognise that code.";
        }
        if ($signupCode->id !== $shop->signup_code_id && ($problem = $signupCode->problem())) {
            return $problem;
        }

        $shop->forceFill([
            'signup_code_id' => $signupCode->id,
            'signup_offer_percent' => min(100, $signupCode->percent_off),
            'signup_offer_months' => $signupCode->months,
        ])->save();

        return null;
    }

    public function removeSignupCode(Shop $shop): void
    {
        if ($this->canUseSignupCode($shop)) {
            $shop->forceFill(['signup_code_id' => null, 'signup_offer_percent' => null, 'signup_offer_months' => null])->save();
        }
    }

    /** The offer they'll get (or have had), for their billing page. */
    public static function shopOfferLabel(Shop $shop): ?string
    {
        return $shop->signup_offer_percent > 0 && $shop->signup_offer_months > 0
            ? self::offerLabel($shop->signup_offer_percent, $shop->signup_offer_months)
            : null;
    }

    /**
     * Keep today's offer for a shop subscribing for the first time, so it still gets it if the offer
     * changes or ends before its trial does. Only once: never for coming back after cancelling.
     */
    public function claimSignupOffer(Shop $shop): void
    {
        if ($shop->signup_offer_percent !== null || $shop->subscription_id || $shop->trial_ends_at || $shop->billing_exempt) {
            return;
        }

        if ($offer = $this->signupOffer()) {
            $shop->forceFill(['signup_offer_percent' => $offer['percent'], 'signup_offer_months' => $offer['months']])->save();
        }
    }

    private function signupOfferCoupon(Shop $shop): string
    {
        return $this->client()->coupons->create([
            'percent_off' => $shop->signup_offer_percent,
            'duration' => 'repeating',
            'duration_in_months' => $shop->signup_offer_months,
            'name' => 'Sign-up offer: '.self::discountLabel($shop->signup_offer_percent, null, 'gbp', $shop->signup_offer_months),
            'metadata' => ['shop_id' => $shop->id, 'purpose' => 'signup_offer'],
        ])->id;
    }

    /**
     * Put a shop's sign-up offer on its subscription. Called hourly for trials ending in the next
     * two days (billing:apply-signup-offers), so the discounted months start with the first payment.
     * A discount an admin already gave them is left alone.
     */
    public function applySignupOffer(Shop $shop): bool
    {
        if (! $this->hasPendingSignupOffer($shop) || ! $shop->subscription_id
            || ! in_array($shop->subscription_status, ['trialing', 'active', 'past_due'], true)) {
            return false;
        }

        // Claim it first, so two runs can't both add it.
        $claimed = Shop::whereKey($shop->id)->whereNull('signup_offer_applied_at')->update(['signup_offer_applied_at' => now()]);
        if (! $claimed) {
            return false;
        }
        $shop->signup_offer_applied_at = now();

        if ($shop->discount_label) {
            Log::info('Sign-up offer skipped: they already have a discount', ['shop_id' => $shop->id, 'discount' => $shop->discount_label]);

            return false;
        }

        try {
            $subscription = $this->client()->subscriptions->update($shop->subscription_id, [
                'discounts' => [['coupon' => $this->signupOfferCoupon($shop)]],
                'expand' => ['discounts.source.coupon'],
            ]);
        } catch (\Throwable $e) {
            Shop::whereKey($shop->id)->update(['signup_offer_applied_at' => null]);   // try again next hour
            $shop->signup_offer_applied_at = null;
            throw $e;
        }

        $this->syncSubscription($subscription);

        return true;
    }

    /** Shops whose offer should go on now: the trial ends within two days, or it has already ended. */
    public function shopsDueSignupOffer()
    {
        return Shop::whereNotNull('signup_offer_percent')->where('signup_offer_percent', '>', 0)
            ->whereNull('signup_offer_applied_at')->whereNotNull('subscription_id')
            ->where(fn ($q) => $q->whereIn('subscription_status', ['active', 'past_due'])
                ->orWhere(fn ($q) => $q->where('subscription_status', 'trialing')->where('trial_ends_at', '<=', now()->addDays(2))));
    }

    /** Free days before the first payment: longer for a business another one invited. */
    public function trialDaysFor(Shop $shop): int
    {
        $days = (int) config('billing.trial_days');

        if ($this->referralsEnabled() && $shop->referredBy()->exists()) {
            $days += (int) config('billing.referral_bonus_days');
        }

        return min($days, 730);   // Stripe's limit
    }

    public function referralsEnabled(): bool
    {
        return $this->enabled() && config('billing.referral_bonus_days') > 0;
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

    /**
     * Record a paid invoice (invoice.paid webhook, or billing:import-invoices) as platform income.
     * Only invoices from one of our shops' billing customers count; zero-value invoices (trials) are skipped.
     */
    public function recordInvoice(object $invoice): ?SubscriptionPayment
    {
        if (($invoice->status ?? null) !== 'paid' || (int) ($invoice->amount_paid ?? 0) <= 0 || ! ($invoice->customer ?? null)) {
            return null;
        }

        $shop = Shop::where('billing_customer_id', $invoice->customer)->first();
        if (! $shop) {
            return null;
        }

        $paidAt = $invoice->status_transitions->paid_at ?? $invoice->created ?? time();

        $payment = SubscriptionPayment::updateOrCreate(['stripe_invoice_id' => $invoice->id], [
            'shop_id' => $shop->id,
            'amount' => (int) $invoice->amount_paid,
            'currency' => strtolower((string) $invoice->currency),
            'paid_at' => Carbon::createFromTimestamp($paidAt),
        ]);

        // Their first real payment: thank whoever invited them. A hiccup here mustn't lose the payment record.
        rescue(fn () => $this->rewardReferrer($shop), report: true);

        return $payment;
    }

    /**
     * A business someone invited has paid for the first time: take a month off the inviter's bill,
     * as credit on their Stripe balance (it covers their next invoice, and adds up if several sign up).
     */
    public function rewardReferrer(Shop $referred): ?Referral
    {
        $referral = $referred->referredBy()->with('referrer.owner')->first();

        if (! $referral || $referral->isRewarded() || ! $referral->referrer) {
            return null;
        }

        // Claim it first, so Stripe retrying the webhook can't credit them twice.
        $claimed = Referral::whereKey($referral->id)->where('status', 'pending')->update(['status' => 'rewarding']);
        if (! $claimed) {
            return null;
        }

        $referrer = $referral->referrer;

        try {
            // Free accounts have nothing to take off.
            if (! $referrer->billing_exempt) {
                $prices = $this->pricesFor($referrer);
                $amount = $prices ? $prices['base'] + $this->extraBarbers($referrer) * $prices['extra'] : 0;

                if ($amount > 0) {
                    $transaction = $this->client()->customers->createBalanceTransaction($this->customerId($referrer), [
                        'amount' => -$amount,
                        'currency' => $prices['currency'],
                        'description' => "1 month free: {$referred->name} joined with your invite",
                        'metadata' => ['referral_id' => $referral->id, 'referred_shop_id' => $referred->id],
                    ]);

                    $referral->forceFill([
                        'credit_amount' => $amount,
                        'credit_currency' => $prices['currency'],
                        'stripe_balance_transaction_id' => $transaction->id,
                    ]);
                }
            }

            $referral->forceFill(['status' => 'rewarded', 'rewarded_at' => now()])->save();
        } catch (\Throwable $e) {
            Referral::whereKey($referral->id)->update(['status' => 'pending']);   // try again on their next payment
            throw $e;
        }

        if ($referral->credit_amount) {
            $referrer->owner?->notify(new ReferralRewarded($referral));
        }

        return $referral;
    }

    /** Monthly recurring revenue: every paying shop at the prices it's on, in minor units. */
    public function monthlyRecurringRevenue(): ?int
    {
        $prices = rescue(fn () => $this->prices(), report: true);

        return $prices ? (int) Shop::real()->inBillingState('active')->get(['id', 'billed_extra_barbers', 'plan_base_amount', 'plan_extra_amount'])
            ->sum(fn ($shop) => ($shop->plan_base_amount ?? $prices['base']) + $shop->billed_extra_barbers * ($shop->plan_extra_amount ?? $prices['extra'])) : null;
    }

    /* ---------------------------------------------------------------- admin goodwill */

    /** Move a trialling shop's first payment to a later date. */
    public function extendTrial(Shop $shop, Carbon $until): void
    {
        abort_unless($shop->subscription_id && $shop->subscription_status === 'trialing', 422, 'Only shops on a trial can have it extended.');

        $subscription = $this->client()->subscriptions->update($shop->subscription_id, [
            'trial_end' => $until->getTimestamp(),
            'proration_behavior' => 'none',
        ]);

        $this->syncSubscription($subscription);
    }

    /**
     * Take $percent% or $amount (minor units) off their subscription, for the next $months
     * monthly payments or, with $months null, for good. Replaces any discount they already have.
     */
    public function giveDiscount(Shop $shop, ?int $percent, ?int $amount, ?int $months): void
    {
        abort_unless($shop->subscription_id && in_array($shop->subscription_status, ['trialing', 'active', 'past_due'], true), 422, 'They need a running subscription first.');
        abort_unless(($percent === null) !== ($amount === null), 422, 'Give either a percentage or an amount.');

        $currency = $this->pricesFor($shop)['currency'] ?? 'gbp';

        $coupon = $this->client()->coupons->create(array_filter([
            'percent_off' => $percent,
            'amount_off' => $amount,
            'currency' => $amount !== null ? $currency : null,
            'duration' => $months ? 'repeating' : 'forever',
            'duration_in_months' => $months,
            'name' => self::discountLabel($percent, $amount, $currency, $months),
            'metadata' => ['shop_id' => $shop->id, 'given_by' => 'platform admin'],
        ], fn ($value) => $value !== null));

        $subscription = $this->client()->subscriptions->update($shop->subscription_id, [
            'discounts' => [['coupon' => $coupon->id]],
            'expand' => ['discounts.source.coupon'],
        ]);

        $this->syncSubscription($subscription);
    }

    public function removeDiscount(Shop $shop): void
    {
        abort_unless($shop->subscription_id, 422, 'They have no subscription.');

        $subscription = $this->client()->subscriptions->update($shop->subscription_id, [
            'discounts' => '',
            'expand' => ['discounts.source.coupon'],
        ]);

        $this->syncSubscription($subscription);
    }

    /** "20% off for 6 months", "£10 off forever", "Free for 3 months". */
    public static function discountLabel(?int $percent, ?int $amount, string $currency, ?int $months, string $duration = ''): string
    {
        $off = match (true) {
            $percent !== null && $percent >= 100 => 'Free',
            $percent !== null => rtrim(rtrim(number_format($percent, 2), '0'), '.').'% off',
            default => \App\Support\Money::format((int) $amount, $currency).' off',
        };

        return $off.match (true) {
            $duration === 'once' => ' for 1 payment',
            (bool) $months => " for $months ".str('month')->plural($months),
            default => ' forever',
        };
    }

    /**
     * The discount on a subscription, for the shop's copy. Webhooks send discounts as IDs only:
     * then nothing changes unless there are none.
     *
     * @return array{discount_label?: ?string, discount_ends_at?: ?Carbon}
     */
    private function discountOn(Subscription $subscription): array
    {
        $discounts = $subscription->discounts ?? [];
        if (! $discounts) {
            return ['discount_label' => null, 'discount_ends_at' => null];
        }

        $discount = collect($discounts)->first(fn ($d) => is_object($d));
        $coupon = $discount ? ($discount->source->coupon ?? $discount->coupon ?? null) : null;
        if (! is_object($coupon)) {
            return [];
        }

        return [
            'discount_label' => self::discountLabel(
                $coupon->percent_off !== null ? (int) round($coupon->percent_off) : null,
                $coupon->amount_off, (string) ($coupon->currency ?? 'gbp'),
                $coupon->duration_in_months ?? null, (string) $coupon->duration,
            ),
            'discount_ends_at' => ($discount->end ?? null) ? Carbon::createFromTimestamp($discount->end) : null,
        ];
    }

    /** Note when the sign-up offer's coupon is on the subscription (it went on at checkout). */
    private function signupOfferOn(Subscription $subscription, Shop $shop): array
    {
        if ($shop->signup_offer_applied_at) {
            return [];
        }

        $coupon = collect($subscription->discounts ?? [])->filter(fn ($d) => is_object($d))
            ->map(fn ($d) => $d->source->coupon ?? $d->coupon ?? null)
            ->first(fn ($c) => is_object($c) && ($c->metadata->purpose ?? null) === 'signup_offer');

        return $coupon ? ['signup_offer_applied_at' => now()] : [];
    }

    /** Mirror a Stripe subscription onto its shop (checkout return and webhooks). */
    public function syncSubscription(Subscription|string $subscription): ?Shop
    {
        if (is_string($subscription)) {
            $subscription = $this->client()->subscriptions->retrieve($subscription, ['expand' => ['discounts.source.coupon']]);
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
        [$baseItem, $extraItem] = [$this->baseItemOn($subscription), $this->extraItemOn($subscription)];
        $periodEnd = $subscription->items->data[0]->current_period_end ?? $subscription->current_period_end ?? null;

        $shop->forceFill([
            'subscription_id' => $subscription->id,
            'subscription_status' => $subscription->status,
            'trial_ends_at' => $subscription->trial_end ? Carbon::createFromTimestamp($subscription->trial_end) : $shop->trial_ends_at,
            'subscription_renews_at' => $periodEnd ? Carbon::createFromTimestamp($periodEnd) : null,
            // The grace period starts at the first failure and ends when they pay.
            'payment_failed_at' => $failing ? ($shop->payment_failed_at ?? now()) : null,
            'billed_extra_barbers' => $this->extraQuantityOn($subscription),
            'plan_base_amount' => $baseItem?->price->unit_amount,
            'plan_extra_amount' => $extraItem?->price->unit_amount
                ?? ($baseItem ? PriceChange::where('base_price_id', $baseItem->price->id)->value('extra_amount') : null),
            // Set when they cancel (now or at the end of the period), with the reason they gave in Stripe's portal.
            'canceled_at' => ($subscription->canceled_at ?? null) ? Carbon::createFromTimestamp($subscription->canceled_at) : null,
            'cancel_reason' => ($subscription->canceled_at ?? null) ? ($subscription->cancellation_details->feedback ?? null) : null,
            'cancel_comment' => ($subscription->canceled_at ?? null) ? mb_substr((string) ($subscription->cancellation_details->comment ?? ''), 0, 500) ?: null : null,
        ] + $this->discountOn($subscription) + $this->signupOfferOn($subscription, $shop))->save();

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
                'price' => $this->extraPriceFor($subscription),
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

    /** The plan line: whichever item isn't the extra-barber line. */
    public function baseItemOn(Subscription $subscription): ?object
    {
        $extra = $this->extraItemOn($subscription);

        return collect($subscription->items->data)->first(fn ($item) => ! $extra || $item->id !== $extra->id);
    }

    /**
     * The extra-barber price that goes with this subscription's plan price, so a shop
     * kept on older prices also gets the older per-barber price.
     */
    private function extraPriceFor(Subscription $subscription): string
    {
        $base = $this->baseItemOn($subscription)?->price->id;

        return ($base ? PriceChange::where('base_price_id', $base)->value('extra_price_id') : null)
            ?? config('billing.extra_barber_price');
    }

    private function extraQuantityOn(Subscription $subscription): int
    {
        return (int) ($this->extraItemOn($subscription)?->quantity ?? 0);
    }

    /* ---------------------------------------------------------------- changing prices */

    /**
     * Change the subscription prices. Stripe prices can't be edited, so this creates new
     * ones and makes them current: every new sign-up gets them straight away.
     *
     * With $appliesTo 'everyone', current subscribers are emailed now and moved onto the
     * new prices after $noticeDays (from their next bill after that; nothing is charged
     * at the moment of the switch). With 0 days' notice they're moved immediately.
     *
     * @param  int  $base  amounts in minor units
     */
    public function changePrices(int $base, int $extra, string $appliesTo = 'new', int $noticeDays = 30, ?User $by = null, string $currency = 'gbp'): PriceChange
    {
        abort_unless($this->stripe->enabled(), 500, 'Stripe is not configured.');
        abort_unless(in_array($appliesTo, ['new', 'everyone'], true), 500, 'Invalid audience.');

        $client = $this->client();
        $previous = rescue(fn () => $this->prices(), report: true);
        $currency = $previous['currency'] ?? strtolower($currency);

        // Keep every price under one Stripe product so invoices and reports stay together.
        // A saved price Stripe doesn't know (e.g. a sandbox one after switching to live keys) starts a new product.
        $product = null;
        if ($current = config('billing.base_price')) {
            try {
                $product = $client->prices->retrieve($current)->product;
            } catch (\Stripe\Exception\InvalidRequestException $e) {
                Log::warning('Billing: saved price not found in Stripe, starting a new product', ['price' => $current, 'error' => $e->getMessage()]);
            }
        }
        $product ??= $client->products->create(['name' => config('app.name').' subscription'])->id;

        $basePrice = $this->createPrice($product, $base, $currency, 'base', 'Monthly plan');
        $extraPrice = $this->createPrice($product, $extra, $currency, 'extra_barber', 'Extra team member');

        PlatformSettings::set(['billing.base_price' => $basePrice, 'billing.extra_barber_price' => $extraPrice]);

        $change = PriceChange::create([
            'created_by' => $by?->id,
            'base_price_id' => $basePrice,
            'extra_price_id' => $extraPrice,
            'base_amount' => $base,
            'extra_amount' => $extra,
            'previous_base_amount' => $previous['base'] ?? null,
            'previous_extra_amount' => $previous['extra'] ?? null,
            'currency' => $currency,
            'applies_to' => $appliesTo,
            'effective_at' => $appliesTo === 'everyone' ? now()->addDays($noticeDays) : null,
        ]);

        if ($appliesTo === 'everyone') {
            $notified = [];

            foreach ($this->subscribersToMove() as $shop) {
                try {
                    $subscription = $client->subscriptions->retrieve($shop->subscription_id);
                    [$now, $then] = [$this->subscriptionTotal($subscription), $this->subscriptionTotal($subscription, $base, $extra)];

                    if ($this->itemsToMove($subscription, $basePrice, $extraPrice)) {
                        $notified[] = $shop->id;
                        $shop->owner->notify(new SubscriptionPriceChanging($shop, $change, $now, $then));
                    }
                } catch (\Throwable $e) {
                    report($e);   // they stay on their current price; the admin can make another change later
                }
            }

            $change->update(['notified_shop_ids' => $notified]);

            if ($noticeDays === 0) {
                $this->applyPriceChange($change);
            }
        }

        return $change;
    }

    /** Move the shops told about a change onto its prices, from their next bill. */
    public function applyPriceChange(PriceChange $change): int
    {
        $moved = 0;

        Shop::whereKey($change->notified_shop_ids ?? [])
            ->whereNotNull('subscription_id')
            ->whereNotIn('subscription_status', ['canceled', 'incomplete_expired'])
            ->each(function (Shop $shop) use ($change, &$moved) {
                try {
                    $subscription = $this->client()->subscriptions->retrieve($shop->subscription_id);

                    if ($items = $this->itemsToMove($subscription, $change->base_price_id, $change->extra_price_id)) {
                        $this->syncSubscription($this->client()->subscriptions->update($subscription->id, ['items' => $items, 'proration_behavior' => 'none']));
                        $moved++;
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            });

        $change->update(['applied_at' => now(), 'moved_count' => $moved]);

        return $moved;
    }

    /** Subscribers who'd be moved by a change for everyone (free accounts are left alone). */
    public function subscribersToMove()
    {
        return Shop::with('owner')
            ->whereNotNull('subscription_id')
            ->whereNotIn('subscription_status', ['canceled', 'incomplete_expired'])
            ->where('billing_exempt', false)
            ->get();
    }

    private function createPrice(string $product, int $amount, string $currency, string $role, string $name): string
    {
        return $this->client()->prices->create([
            'product' => $product,
            'currency' => $currency,
            'unit_amount' => $amount,
            'recurring' => ['interval' => 'month'],
            'nickname' => $name,
            // extraItemOn() finds the "extra barber" line by this role, whatever the price ID.
            'metadata' => ['role' => $role],
        ])->id;
    }

    /** The item swaps that put a subscription on the given prices (empty if it's already on them). */
    private function itemsToMove(Subscription $subscription, string $basePrice, string $extraPrice): array
    {
        $extraItem = $this->extraItemOn($subscription);

        return collect($subscription->items->data)
            ->map(function ($item) use ($extraItem, $basePrice, $extraPrice) {
                $target = $extraItem && $item->id === $extraItem->id ? $extraPrice : $basePrice;

                return $item->price->id === $target ? null : ['id' => $item->id, 'price' => $target];
            })
            ->filter()->values()->all();
    }

    /** What a subscription costs per month, now or at the given prices (minor units). */
    private function subscriptionTotal(Subscription $subscription, ?int $base = null, ?int $extra = null): int
    {
        $extraItem = $this->extraItemOn($subscription);

        return (int) collect($subscription->items->data)->sum(function ($item) use ($extraItem, $base, $extra) {
            $isExtra = $extraItem && $item->id === $extraItem->id;
            $unit = $isExtra ? ($extra ?? $item->price->unit_amount) : ($base ?? $item->price->unit_amount);

            return $unit * $item->quantity;
        });
    }
}
