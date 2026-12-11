<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Settings a platform admin changes from the admin area. Each one overrides the
 * config value of the same name (whose .env default is used until it's first set).
 */
class PlatformSettings
{
    /** Config keys an admin may change. */
    public const KEYS = [
        'billing.base_price', 'billing.extra_barber_price', 'billing.trial_days', 'billing.grace_days',
        'platform.signups_open', 'platform.nudges', 'platform.support_email', 'platform.signup_alerts',
        'platform.sms', 'platform.sms_allowance', 'platform.sms_sender', 'platform.sms_part_cost', 'platform.instagram', 'platform.vouchers',
        'seo.home_title', 'seo.home_description', 'seo.explore_title', 'seo.explore_description',
    ];

    private const INTEGERS = ['billing.trial_days', 'billing.grace_days', 'platform.sms_allowance'];

    private const BOOLEANS = ['platform.signups_open', 'platform.nudges'];

    private const CACHE_KEY = 'platform-settings';

    /** Load saved settings over the config. Called on boot. */
    public static function applyToConfig(): void
    {
        try {
            $saved = Cache::rememberForever(self::CACHE_KEY, fn () => DB::table('platform_settings')->pluck('value', 'key')->all());
        } catch (\Throwable) {
            return;   // not migrated yet
        }

        foreach ($saved as $key => $value) {
            if (in_array($key, self::KEYS, true)) {
                config([$key => match (true) {
                    in_array($key, self::INTEGERS, true) => (int) $value,
                    in_array($key, self::BOOLEANS, true) => (bool) $value,
                    default => $value,
                }]);
            }
        }
    }

    /** Save settings and use them straight away. */
    public static function set(array $values): void
    {
        foreach ($values as $key => $value) {
            abort_unless(in_array($key, self::KEYS, true), 500, "Unknown setting $key");

            $value = is_bool($value) ? (int) $value : $value;
            DB::table('platform_settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        }

        Cache::forget(self::CACHE_KEY);
        self::applyToConfig();
    }
}
