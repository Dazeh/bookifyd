<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Carbon;
use Stripe\Checkout\Session as CheckoutSession;

/**
 * Memberships: a client joins a shop's monthly plan through Stripe Checkout, as a subscription
 * on the shop's own Stripe account (the money is the shop's, less the platform fee). Stripe tells
 * us about renewals, failed payments and cancellations through the Connect webhook.
 */
class Memberships
{
    public function __construct(private StripeService $stripe) {}

    /** Start joining: a pending membership and the Stripe page to pay on. */
    public function start(MembershipPlan $plan, User $user): CheckoutSession
    {
        $shop = $plan->shop;
        abort_unless($plan->is_active && $shop->canTakePayments(), 409, 'This membership isn\'t on sale right now.');

        // Through the relation: shop_id is guarded, so firstOrCreate on the model would drop it.
        $customer = $shop->customers()->firstOrCreate(
            ['email' => strtolower($user->email)],
            ['name' => $user->name, 'phone' => $user->phone],
        );
        $customer->user_id ??= $user->id;
        $customer->save();

        abort_if($customer->activeMembership(), 409, 'You\'re already a member.');

        $membership = $customer->memberships()->create([
            'shop_id' => $shop->id,
            'membership_plan_id' => $plan->id,
            'name' => $plan->name,
            'price' => $plan->price,
            'service_ids' => $plan->service_ids,
            'visits' => $plan->visits,
            'discount_percent' => $plan->discount_percent,
            'status' => Membership::PENDING,
        ]);

        return $this->stripe->createMembershipCheckout($membership);
    }

    /** Back from Stripe Checkout, or its webhook: the subscription is set up. Safe to call twice. */
    public function activate(Membership $membership, string $subscriptionId): void
    {
        if ($membership->stripe_subscription_id && $membership->stripe_subscription_id !== $subscriptionId) {
            return;
        }

        $membership->update(['stripe_subscription_id' => $subscriptionId]);
        $this->sync($membership, $this->stripe->retrieveSubscription($membership->shop, $subscriptionId));
    }

    /** Copy a subscription's state from Stripe (created, renewed, payment failed, cancelled). */
    public function sync(Membership $membership, object $subscription): void
    {
        // Newer Stripe API versions keep the billing period on the subscription's item.
        $item = $subscription->items->data[0] ?? null;
        $start = $subscription->current_period_start ?? $item?->current_period_start ?? null;
        $end = $subscription->current_period_end ?? $item?->current_period_end ?? null;

        $status = match ($subscription->status) {
            'active', 'trialing' => Membership::ACTIVE,
            'past_due', 'unpaid', 'incomplete', 'paused' => Membership::PAST_DUE,
            'canceled', 'incomplete_expired' => Membership::CANCELLED,
            default => $membership->status,
        };

        $membership->update([
            'status' => $status,
            'stripe_customer_id' => is_string($subscription->customer ?? null) ? $subscription->customer : ($subscription->customer->id ?? $membership->stripe_customer_id),
            'cancel_at_period_end' => (bool) ($subscription->cancel_at_period_end ?? false),
            'current_period_start' => $start ? Carbon::createFromTimestamp($start) : $membership->current_period_start,
            'current_period_end' => $end ? Carbon::createFromTimestamp($end) : $membership->current_period_end,
            'ended_at' => $status === Membership::CANCELLED ? ($membership->ended_at ?? now()) : null,
        ]);
    }

    /** Stop at the end of the month they've paid for (by the client, or the shop for them). */
    public function cancel(Membership $membership): void
    {
        $this->sync($membership, $this->stripe->updateSubscription($membership->shop, $membership->stripe_subscription_id, ['cancel_at_period_end' => true]));
    }

    /** Changed their mind before it ended. */
    public function resume(Membership $membership): void
    {
        $this->sync($membership, $this->stripe->updateSubscription($membership->shop, $membership->stripe_subscription_id, ['cancel_at_period_end' => false]));
    }

    /** A page on Stripe where the member updates their card. */
    public function cardUpdateUrl(Membership $membership, string $returnUrl): string
    {
        return $this->stripe->membershipPortalUrl($membership, $returnUrl);
    }

    public static function forSubscription(?string $subscriptionId): ?Membership
    {
        return $subscriptionId ? Membership::where('stripe_subscription_id', $subscriptionId)->first() : null;
    }

    /** Joined from a shop page: still waiting on Stripe, or open for that shop's clients. */
    public static function plansFor(Shop $shop)
    {
        return $shop->membershipPlans()->where('is_active', true)->orderBy('price')->get();
    }
}
