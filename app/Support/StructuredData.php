<?php

namespace App\Support;

use App\Models\Service;
use App\Models\Shop;
use App\Models\WorkingHour;

/**
 * schema.org data (JSON-LD) that tells search engines and AI assistants what a page is about:
 * the platform on the main site, and each business on its own site.
 */
class StructuredData
{
    /** The schema.org type that best fits a business type ("nail_salon" → NailSalon). */
    public static function businessType(?string $key): string
    {
        $key = (string) $key;

        return match (true) {
            str_contains($key, 'nail') => 'NailSalon',
            (bool) preg_match('/spa/', $key) => 'DaySpa',
            (bool) preg_match('/gym|fitness|train|coach|pilates|yoga|sport/', $key) => 'ExerciseGym',
            (bool) preg_match('/beauty|lash|brow|aesthetic|skin|wax|tan/', $key) => 'BeautySalon',
            (bool) preg_match('/barber|hair|salon|unisex/', $key) => 'HairSalon',
            (bool) preg_match('/tattoo/', $key) => 'TattooParlor',
            default => 'LocalBusiness',
        };
    }

    /** The platform, and its search box, for the main site's home page. */
    public static function platform(): array
    {
        $name = config('app.name');

        return [
            array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                '@id' => MainSite::url('/#organization'),
                'name' => $name,
                'url' => MainSite::url(),
                'logo' => MainSite::url('icons/icon-512.png'),
                'slogan' => 'Booked. Done.',
                'description' => self::platformDescription(),
                'email' => config('platform.support_email') ?: null,
                'sameAs' => array_values(array_filter(config('platform.social', []))) ?: null,
            ]),
            [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                '@id' => MainSite::url('/#website'),
                'name' => $name,
                'url' => MainSite::url(),
                'publisher' => ['@id' => MainSite::url('/#organization')],
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => ['@type' => 'EntryPoint', 'urlTemplate' => MainSite::route('explore').'?q={search_term_string}'],
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ];
    }

    public static function platformDescription(): string
    {
        return config('seo.home_description') ?: self::DEFAULT_DESCRIPTION;
    }

    /** The homepage's title in search results and link previews (an admin can change it in Settings). */
    public static function homeTitle(): string
    {
        return config('seo.home_title') ?: config('app.name').' – Book local appointments online';
    }

    public const DEFAULT_DESCRIPTION = 'Book barbers, salons and local professionals online. Any hour, no phone calls.';

    /** @param  array<string, string>  $questions  question => answer */
    public static function faq(array $questions): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => collect($questions)->map(fn ($answer, $question) => [
                '@type' => 'Question',
                'name' => $question,
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer],
            ])->values()->all(),
        ];
    }

    /** The business, with its address, hours, rating and bookable services. */
    public static function shop(Shop $shop, ?string $description = null, ?string $image = null): array
    {
        $url = $shop->bookingUrl();
        // A business that hides its star rating on its website doesn't have it published here either.
        $reviewsSection = collect($shop->site()->sections)->firstWhere('type', 'reviews');
        $rating = ($reviewsSection['settings']['show_rating'] ?? true) ? $shop->rating() : ['count' => 0];
        $currency = strtoupper($shop->currency ?: 'gbp');
        $visit = collect($shop->site()->sections)->firstWhere('type', 'visit');
        $pin = $visit ? ShopSite::pin($visit) : null;
        $services = $shop->services()->active()->bookableAlone()->get();

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => self::businessType($shop->business_type),
            '@id' => $url.'#business',
            'name' => $shop->name,
            'description' => $description ?: ($shop->description ?: $shop->tagline),
            'url' => $url,
            'image' => $image,
            'logo' => $shop->logoUrl(),
            'telephone' => $shop->phone ?: null,
            'email' => $shop->email ?: null,
            'address' => $shop->fullAddress() ? array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => collect([$shop->address_line1, $shop->address_line2])->filter()->implode(', ') ?: null,
                'addressLocality' => $shop->city ?: null,
                'postalCode' => $shop->postcode ?: null,
                'addressCountry' => $shop->country ?: null,
            ]) : null,
            'geo' => $pin ? ['@type' => 'GeoCoordinates', 'latitude' => $pin[0], 'longitude' => $pin[1]] : null,
            'hasMap' => $shop->fullAddress() ? $shop->site()->directionsUrl() : null,
            'openingHoursSpecification' => $shop->openingHours->map(fn (WorkingHour $h) => [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => WorkingHour::DAYS[$h->day_of_week],
                'opens' => substr($h->starts_at, 0, 5),
                'closes' => substr($h->ends_at, 0, 5),
            ])->values()->all() ?: null,
            'currenciesAccepted' => $currency,
            'aggregateRating' => $rating['count'] ? [
                '@type' => 'AggregateRating',
                'ratingValue' => $rating['average'],
                'reviewCount' => $rating['count'],
                'bestRating' => 5,
                'worstRating' => 1,
            ] : null,
            'sameAs' => array_values($shop->socialLinks()) ?: null,
            'hasOfferCatalog' => $services->isNotEmpty() ? [
                '@type' => 'OfferCatalog',
                'name' => 'Services',
                'itemListElement' => $services->map(fn (Service $s) => self::offer($shop, $s, $currency))->all(),
            ] : null,
            'potentialAction' => [
                '@type' => 'ReserveAction',
                'target' => ['@type' => 'EntryPoint', 'urlTemplate' => $url, 'actionPlatform' => ['https://schema.org/DesktopWebPlatform', 'https://schema.org/MobileWebPlatform']],
                'result' => ['@type' => 'Reservation', 'name' => 'Appointment at '.$shop->name],
            ],
        ]);
    }

    /** One service, on its own page: what it is, its price and who offers it. */
    public static function service(Shop $shop, Service $service): array
    {
        $currency = strtoupper($shop->currency ?: 'gbp');

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Service',
            'name' => $service->name,
            'description' => $service->details ?: ($service->description ?: null),
            'url' => $shop->servicePageUrl($service),
            'image' => $service->photoUrls()[0] ?? null,
            'provider' => ['@id' => $shop->bookingUrl().'#business'],
            'areaServed' => $shop->city ?: null,
            'offers' => self::offer($shop, $service, $currency),
        ]);
    }

    private static function offer(Shop $shop, Service $service, string $currency): array
    {
        $price = number_format($service->price / 100, 2, '.', '');

        return array_filter([
            '@type' => 'Offer',
            'url' => $shop->servicePageUrl($service),
            'price' => $service->price_from || $service->price_tbc ? null : $price,
            'priceCurrency' => $service->price_tbc ? null : $currency,
            'priceSpecification' => $service->price_from && ! $service->price_tbc ? ['@type' => 'PriceSpecification', 'minPrice' => $price, 'priceCurrency' => $currency] : null,
            'itemOffered' => array_filter([
                '@type' => 'Service',
                'name' => $service->name,
                'description' => $service->description ?: null,
                'provider' => ['@id' => $shop->bookingUrl().'#business'],
            ]),
        ], fn ($v) => $v !== null);
    }

    /** <script> tags for a page's <head>. JSON_HEX_TAG keeps "</script>" in a shop's text from closing the tag. */
    public static function tags(array $items): string
    {
        return collect($items)->filter()->map(fn ($item) => '<script type="application/ld+json">'
            .json_encode($item, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)
            .'</script>')->implode("\n");
    }
}
