<?php

namespace App\Support;

/**
 * Links to the main site (marketplace, login, dashboard) that stay correct when
 * generated on a shop's subdomain, where route() would otherwise use the
 * subdomain as its host.
 */
class MainSite
{
    public static function url(string $path = '/'): string
    {
        $root = config('booking.shop_domain') ? config('app.url') : url('/');

        return rtrim($root, '/').'/'.ltrim($path, '/');
    }

    public static function route(string $name, mixed $parameters = []): string
    {
        return static::url(route($name, $parameters, false));
    }
}
