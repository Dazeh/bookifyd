<?php

namespace App\Observers;

use App\Models\ActivityLog;
use App\Models\Shop;

/**
 * Writes a shop's timeline: signing up, publishing, billing changes, suspensions and settings.
 * Changes from Stripe's webhooks have no actor; admin changes are flagged for the audit log.
 */
class ShopActivity
{
    /** Columns that change all the time, or are covered by a more specific entry. */
    private const QUIET = [
        'updated_at', 'site_draft', 'site', 'subscription_renews_at', 'billed_extra_barbers', 'plan_base_amount', 'plan_extra_amount',
        'billing_customer_id', 'subscription_id', 'payment_failed_at', 'nudged_at', 'site_reviewed_at', 'referral_code',
        'canceled_at', 'cancel_reason', 'cancel_comment', 'suspension_reason', 'trial_ends_at',
        'is_published', 'subscription_status', 'suspended_at', 'billing_exempt', 'stripe_charges_enabled', 'stripe_account_id',
    ];

    public function created(Shop $shop): void
    {
        ActivityLog::record('shop.created', "Signed up as {$shop->name}", $shop, $shop->owner);
    }

    public function updated(Shop $shop): void
    {
        $changed = $shop->getChanges();

        if (array_key_exists('is_published', $changed)) {
            $this->log($shop, $shop->is_published ? 'shop.published' : 'shop.unpublished', $shop->is_published ? 'Website published' : 'Website unpublished');
        }

        if (array_key_exists('site', $changed)) {
            $this->log($shop, 'site.published', 'Published website changes');
        }

        if (array_key_exists('subscription_status', $changed)) {
            $this->subscriptionChanged($shop, $shop->getOriginal('subscription_status'), $shop->subscription_status);
        } elseif (array_key_exists('trial_ends_at', $changed) && $shop->getOriginal('trial_ends_at') && $shop->trial_ends_at && $shop->subscription_status === 'trialing') {
            $this->log($shop, 'billing.trial_changed', 'Trial now ends '.$shop->trial_ends_at->format('j M Y'));
        }

        if (array_key_exists('suspended_at', $changed)) {
            $shop->suspended_at
                ? $this->log($shop, 'shop.suspended', 'Suspended'.($shop->suspension_reason ? ": {$shop->suspension_reason}" : ''))
                : $this->log($shop, 'shop.unsuspended', 'Suspension lifted');
        }

        if (array_key_exists('billing_exempt', $changed)) {
            $this->log($shop, $shop->billing_exempt ? 'billing.exempt' : 'billing.not_exempt', $shop->billing_exempt ? 'Made a free account' : 'Free account removed: pays again');
        }

        if (array_key_exists('stripe_charges_enabled', $changed)) {
            $this->log($shop, 'stripe.charges', $shop->stripe_charges_enabled ? 'Card payments ready (Stripe connected)' : 'Card payments switched off by Stripe');
        }

        $settings = array_diff(array_keys($changed), self::QUIET);
        if ($settings) {
            $names = array_map(fn ($key) => str_replace(['_path', '_url', '_'], ['', '', ' '], $key), $settings);
            $this->log($shop, 'shop.settings', 'Changed '.implode(', ', $names), ['fields' => array_values($settings)]);
        }
    }

    private function subscriptionChanged(Shop $shop, ?string $from, ?string $to): void
    {
        $description = match ($to) {
            'trialing' => 'Started a free trial'.($shop->trial_ends_at ? ' (ends '.$shop->trial_ends_at->format('j M Y').')' : ''),
            'active' => $from === 'trialing' ? 'Trial ended: now paying' : ($from === 'past_due' || $from === 'unpaid' ? 'Payment received: back in good standing' : 'Subscription active'),
            'past_due', 'unpaid' => 'Payment failed',
            'canceled' => 'Subscription cancelled'.($shop->cancel_reason ? ' ('.str_replace('_', ' ', $shop->cancel_reason).')' : ''),
            'paused' => 'Subscription paused',
            'incomplete', 'incomplete_expired' => 'Checkout not completed',
            default => "Subscription status: {$to}",
        };

        $this->log($shop, 'billing.'.($to ?? 'none'), $description, array_filter(['from' => $from, 'to' => $to, 'comment' => $shop->cancel_comment]));
    }

    private function log(Shop $shop, string $event, string $description, array $properties = []): void
    {
        ActivityLog::record($event, $description, $shop, properties: $properties);
    }
}
