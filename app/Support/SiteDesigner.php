<?php

namespace App\Support;

use App\Models\Shop;
use Illuminate\Support\Arr;

/**
 * "Design it for me" in the website builder: a whole fresh draft suited to the shop's type of
 * business. A look (template, colour, fonts, banner, sections) and wording picked from
 * hand-written sets for each sector, with the shop's name and town filled in. Pressing it again
 * gives a different look.
 *
 * Nothing the owner added is lost: photos, videos, reels, quotes, questions and the like are
 * carried over into the new sections, and sections it doesn't use are kept if they have content.
 */
class SiteDesigner
{
    /**
     * Looks per sector: [template, brand colour, heading font, body font, banner style, sections].
     * Fonts are keys of ShopSite::FONTS ('' = the template's own); banner styles are HERO_STYLES keys.
     */
    private const LOOKS = [
        'barber' => [
            ['bold', '#f59e0b', '', '', 'banner', ['hero', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta']],
            ['classic', '#8b2e2e', '', '', 'split', ['hero', 'about', 'services', 'team', 'reviews', 'visit']],
            ['luxe', '#c9a54c', '', '', 'banner-center', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta']],
            ['modern', '#1e3a8a', 'bebas-neue', '', 'banner', ['hero', 'services', 'team', 'reviews', 'faq', 'visit', 'cta']],
            ['minimal', '#0a0a0a', 'space-grotesk', 'space-grotesk', 'centered', ['hero', 'services', 'gallery', 'team', 'visit']],
        ],
        'hair_salon' => [
            ['modern', '#be185d', '', '', 'banner-center', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta']],
            ['classic', '#7c4a1e', '', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit']],
            ['minimal', '#0a0a0a', 'fraunces', '', 'centered', ['hero', 'services', 'gallery', 'team', 'visit']],
            ['luxe', '#c9a54c', '', '', 'banner', ['hero', 'about', 'services', 'beforeafter', 'team', 'reviews', 'visit', 'cta']],
            ['blush', '#9d174d', '', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'faq', 'visit']],
        ],
        'nail_salon' => [
            ['blush', '#a21caf', '', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta']],
            ['modern', '#db2777', 'poppins', 'poppins', 'banner-center', ['hero', 'services', 'gallery', 'reviews', 'team', 'visit', 'cta']],
            ['minimal', '#be123c', 'cormorant-garamond', '', 'centered', ['hero', 'services', 'gallery', 'team', 'visit']],
            ['luxe', '#d4a373', '', '', 'banner', ['hero', 'about', 'services', 'gallery', 'reviews', 'visit', 'cta']],
            ['classic', '#9f1239', 'lora', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'faq', 'visit']],
        ],
        'beauty' => [
            ['blush', '#a21caf', '', '', 'split', ['hero', 'about', 'services', 'team', 'reviews', 'faq', 'visit', 'cta']],
            ['classic', '#6b4f3a', 'cormorant-garamond', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit']],
            ['minimal', '#0f766e', 'fraunces', '', 'centered', ['hero', 'about', 'services', 'team', 'visit']],
            ['luxe', '#c9a54c', '', '', 'banner-center', ['hero', 'about', 'services', 'gallery', 'reviews', 'visit', 'cta']],
            ['modern', '#7c3aed', '', '', 'banner', ['hero', 'services', 'about', 'team', 'reviews', 'faq', 'visit', 'cta']],
        ],
        'other' => [
            ['modern', '#18181b', '', '', 'banner', ['hero', 'about', 'services', 'team', 'reviews', 'visit', 'cta']],
            ['bold', '#f59e0b', '', '', 'banner', ['hero', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta']],
            ['classic', '#7c4a1e', '', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'visit']],
            ['minimal', '#0a0a0a', '', '', 'centered', ['hero', 'services', 'team', 'visit']],
            ['luxe', '#c9a54c', '', '', 'banner-center', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta']],
        ],
    ];

    /**
     * Wording per sector. Each entry is a list to pick from. {name}, {town}, {in_town} (" in Belfast"
     * or nothing), {staff} and {staffs} (the shop's word for its team) are filled in.
     */
    private const COPY = [
        'barber' => [
            'tagline' => [
                'Sharp cuts, clean fades and proper shaves{in_town}.',
                'Your local barbershop{in_town}. Book your chair in seconds.',
                'Fades, beard trims and hot towels. Walk out looking your best.',
                'No waiting around. Pick a time and we\'ll have the chair ready.',
            ],
            'button' => ['Book a cut', 'Book your chair', 'Book now'],
            'about_heading' => ['About the shop', 'The shop', 'More than a haircut'],
            'about' => [
                "{name} is a barbershop{in_town} built on sharp cuts and good chat. Whether it's a skin fade, a classic short back and sides or a beard tidy, our {staffs} take their time to get it right.\n\nBook online in seconds and skip the queue.",
                "At {name} we keep it simple: great haircuts, honest prices and a chair that's ready when you arrive.\n\nFrom tight fades to full beard sculpts, our {staffs} know their craft. Pick a time that suits you and we'll take care of the rest.",
            ],
            'services' => [['Cuts & prices', 'Pick a service to see free times.'], ['The menu', 'Choose your cut and grab a time.'], ['Services & prices', 'Choose a service to see available times.']],
            'team' => [['Your barbers', 'Pick your favourite or take the first free chair.'], ['Meet the barbers', 'The hands behind the fades.'], ['The team', 'Skilled, friendly and always on time.']],
            'gallery' => ['Fresh cuts', 'Recent work', 'Our work'],
            'reviews' => ['What the lads say', 'Straight from the chair', 'What our clients say'],
            'cta' => [['Due a fresh cut?', 'Book your chair'], ['Looking sharp starts here', 'Book now'], ['Ready when you are', 'Book online']],
            'faq' => [
                ['How do I book?', 'Pick a service above, choose a time that suits you and you\'re booked. You\'ll get a confirmation straight away.'],
                ['Can I change or cancel my booking?', 'Yes. Use the link in your confirmation to move or cancel your appointment.'],
                ['Can I choose my barber?', 'Of course. Choose who you\'d like when you book, or pick whoever is free first.'],
                ['What if I\'m running late?', 'Give us a call as soon as you can and we\'ll do our best to fit you in.'],
            ],
        ],
        'hair_salon' => [
            'tagline' => [
                'Cuts, colour and styling{in_town}. Hair you\'ll love leaving with.',
                'Your local hair salon{in_town}. Book your next appointment online.',
                'From fresh trims to full colour transformations.',
                'Beautiful hair, made easy. Choose a time and leave the rest to us.',
            ],
            'button' => ['Book an appointment', 'Book your visit', 'Book now'],
            'about_heading' => ['About the salon', 'Welcome to {name}', 'Our salon'],
            'about' => [
                "{name} is a hair salon{in_town} where every appointment starts with a proper chat about what you want. Cuts, colour, blow-dries or a complete change, our {staffs} will take care of you.\n\nBook online any time and pick the {staff} you love.",
                "At {name} we believe great hair should feel effortless. Our {staffs} keep up with the latest techniques so you can relax and enjoy the result.\n\nChoose a service, pick a time and we'll see you soon.",
            ],
            'services' => [['Services & prices', 'Choose a service to see available times.'], ['Our menu', 'Cuts, colour and styling. Pick one to see free times.'], ['Treatments & prices', 'Find what you need and book in seconds.']],
            'team' => [['Meet the stylists', 'Talented, friendly and passionate about hair.'], ['Our team', 'Find the {staff} that\'s right for you.'], ['The team', 'The people behind the chair.']],
            'gallery' => ['Our work', 'Recent transformations', 'Fresh from the salon'],
            'reviews' => ['What our clients say', 'Kind words', 'Loved by our clients'],
            'cta' => [['Time for a change?', 'Book an appointment'], ['Treat your hair', 'Book now'], ['Ready for your next appointment?', 'Book online now']],
            'faq' => [
                ['How do I book?', 'Pick a service above, choose a time that suits you and you\'re booked. You\'ll get a confirmation straight away.'],
                ['Can I change or cancel my booking?', 'Yes. Use the link in your confirmation to move or cancel your appointment.'],
                ['Do I need a patch test for colour?', 'If you\'re new to us or trying a new colour, get in touch before your appointment and we\'ll arrange one.'],
                ['Can I choose my stylist?', 'Of course. Choose who you\'d like when you book.'],
            ],
        ],
        'nail_salon' => [
            'tagline' => [
                'Gels, extensions and nail art{in_town}.',
                'Beautiful nails, booked in seconds.',
                'Your local nail salon{in_town}. Pick a time and treat yourself.',
                'From a classic manicure to the boldest nail art.',
            ],
            'button' => ['Book your nails', 'Book an appointment', 'Book now'],
            'about_heading' => ['About us', 'Welcome to {name}', 'The studio'],
            'about' => [
                "{name} is a nail salon{in_town} where every set is done with care. Whether it's a quick polish, a fresh set of extensions or a design you've been saving, our {staffs} will bring it to life.\n\nBook online any time and come in for some well-earned you time.",
                "At {name} we love nails as much as you do. Gels, acrylics, BIAB and nail art, all done in a relaxed, friendly space.\n\nPick your treatment, choose a time and we'll take care of the rest.",
            ],
            'services' => [['Treatments & prices', 'Choose a treatment to see available times.'], ['The menu', 'Pick your treatment and grab a time.'], ['Services & prices', 'Choose a service to see available times.']],
            'team' => [['Meet the team', 'The talent behind every set.'], ['Our nail technicians', 'Pick your favourite when you book.'], ['The team', 'Friendly, skilled and detail-obsessed.']],
            'gallery' => ['Recent sets', 'Our work', 'Nail inspiration'],
            'reviews' => ['Kind words', 'What our clients say', 'Loved by our clients'],
            'cta' => [['Time for fresh nails?', 'Book now'], ['Treat yourself', 'Book your nails'], ['Ready for your next set?', 'Book online now']],
            'faq' => [
                ['How do I book?', 'Pick a treatment above, choose a time that suits you and you\'re booked. You\'ll get a confirmation straight away.'],
                ['Can I change or cancel my booking?', 'Yes. Use the link in your confirmation to move or cancel your appointment.'],
                ['I have gel or acrylic on already. What should I book?', 'Add a removal when you book, or let us know and we\'ll make sure there\'s time.'],
                ['Can I bring a design I like?', 'Yes, bring a photo along and we\'ll talk it through.'],
            ],
        ],
        'beauty' => [
            'tagline' => [
                'Beauty treatments and a little time for you{in_town}.',
                'Relax, unwind and leave glowing.',
                'Your local beauty spot{in_town}. Book your treatment online.',
                'Brows, lashes, skin and more, booked in seconds.',
            ],
            'button' => ['Book a treatment', 'Book an appointment', 'Book now'],
            'about_heading' => ['About us', 'Welcome to {name}', 'Your time to relax'],
            'about' => [
                "{name} is a calm, friendly space{in_town} for treatments that leave you looking and feeling your best. Our {staffs} take the time to understand what you're after.\n\nBook online whenever suits you.",
                "At {name} every treatment is tailored to you. Whether you're popping in for a quick tidy-up or settling in for something more indulgent, you're in good hands.\n\nChoose your treatment and pick a time.",
            ],
            'services' => [['Treatments & prices', 'Choose a treatment to see available times.'], ['Our treatments', 'Find what you\'re looking for and book in seconds.'], ['Services & prices', 'Choose a service to see available times.']],
            'team' => [['Meet the team', 'Experienced, caring and here for you.'], ['Our therapists', 'Pick your favourite when you book.'], ['The team', 'The people who\'ll look after you.']],
            'gallery' => ['Our work', 'Results', 'Inside {name}'],
            'reviews' => ['Kind words', 'What our clients say', 'Loved by our clients'],
            'cta' => [['You deserve a treat', 'Book a treatment'], ['Time for some you time?', 'Book now'], ['Ready for your next appointment?', 'Book online now']],
            'faq' => [
                ['How do I book?', 'Pick a treatment above, choose a time that suits you and you\'re booked. You\'ll get a confirmation straight away.'],
                ['Can I change or cancel my booking?', 'Yes. Use the link in your confirmation to move or cancel your appointment.'],
                ['Do I need a patch test?', 'Some treatments, like lash and brow tints, need a patch test first. Get in touch before your appointment and we\'ll arrange it.'],
                ['What if I\'m running late?', 'Let us know as soon as you can. We\'ll do our best, but we may need to shorten your treatment.'],
            ],
        ],
        'other' => [
            'tagline' => [
                'Book your next appointment{in_town} in seconds.',
                'Friendly service, easy booking.',
                'Pick a service, choose a time and you\'re booked.',
            ],
            'button' => ['Book an appointment', 'Book now'],
            'about_heading' => ['About us', 'Welcome to {name}'],
            'about' => [
                "{name}{in_town} is all about great service and a warm welcome. Our {staffs} take pride in their work and in making every visit easy.\n\nBook online any time.",
                "At {name} we keep things simple: skilled {staffs}, fair prices and booking that takes seconds.\n\nChoose a service and pick a time that suits you.",
            ],
            'services' => [['Services & prices', 'Choose a service to see available times.'], ['What we offer', 'Pick a service to see free times.']],
            'team' => [['Meet the team', 'The people behind the chair.'], ['Our team', 'Friendly, skilled and here for you.']],
            'gallery' => ['Our work', 'Recent work'],
            'reviews' => ['What our clients say', 'Kind words'],
            'cta' => [['Ready for your next appointment?', 'Book online now'], ['See you soon', 'Book now']],
            'faq' => [
                ['How do I book?', 'Pick a service above, choose a time that suits you and you\'re booked. You\'ll get a confirmation straight away.'],
                ['Can I change or cancel my booking?', 'Yes. Use the link in your confirmation to move or cancel your appointment.'],
            ],
        ],
    ];

    /** Unisex salons share the hair salon's designs. */
    private const ALIASES = ['unisex' => 'hair_salon'];

    public static function sector(Shop $shop): string
    {
        $type = self::ALIASES[$shop->business_type] ?? $shop->business_type;

        return isset(self::LOOKS[$type]) ? $type : 'other';
    }

    /** @return list<string> the templates this shop's sector can be given */
    public static function templatesFor(Shop $shop): array
    {
        return array_values(array_unique(array_column(self::LOOKS[static::sector($shop)], 0)));
    }

    /** A fresh draft for the shop, built from (and keeping the content of) the current one. */
    public static function design(Shop $shop, array $current): array
    {
        $sector = static::sector($shop);

        // A different look from the one showing, so every press changes something.
        $looks = array_values(array_filter(self::LOOKS[$sector], fn ($look) => ! (
            $look[0] === ($current['template'] ?? null) && strcasecmp($look[1], (string) ($current['brand_color'] ?? '')) === 0
        )));
        [$template, $brand, $headingFont, $bodyFont, $hero, $types] = Arr::random($looks);

        $copy = self::COPY[$sector];
        $town = trim((string) $shop->city);
        $noun = $shop->staffNoun();
        $fill = fn (string $text) => strtr($text, [
            '{name}' => $shop->name,
            '{town}' => $town,
            '{in_town}' => $town !== '' ? " in {$town}" : '',
            '{staffs}' => \Illuminate\Support\Str::plural($noun),
            '{staff}' => $noun,
        ]);
        $pick = fn (string $key) => Arr::random($copy[$key]);

        // The owner's sections, by type, so their photos and words come along.
        $existing = [];
        foreach ($current['sections'] ?? [] as $section) {
            $existing[$section['type']] ??= $section;
        }

        $sections = [];
        foreach ($types as $type) {
            $old = $existing[$type] ?? null;
            $section = $old ?? ShopSite::newSection($type, $shop, $template);
            $section['enabled'] = true;
            $section['options']['background'] = 'auto';
            $s = $section['settings'];

            match ($type) {
                'hero' => $s = [
                    'subheading' => $fill($pick('tagline')),
                    'button' => $pick('button'),
                ] + ShopSite::HERO_STYLES[$hero][2] + ['align' => 'left'] + $s,
                // Their own description wins; otherwise some words to start from.
                'about' => $s = ['heading' => $fill($pick('about_heading')), 'body' => filled($shop->description) ? '' : $fill($pick('about'))] + $s,
                'services' => [$s['heading'], $s['intro']] = array_map($fill, $pick('services')),
                'team' => [$s['heading'], $s['intro']] = array_map($fill, $pick('team')),
                'gallery' => $s['heading'] = $fill($pick('gallery')),
                'reviews' => $s['heading'] = $fill($pick('reviews')),
                'cta' => [$s['heading'], $s['button']] = $pick('cta'),
                'faq' => collect($s['items'] ?? [])->contains(fn ($f) => filled($f['question'] ?? null))
                    ? null
                    : $s['items'] = array_map(fn ($f) => ['question' => $fill($f[0]), 'answer' => $fill($f[1])], $copy['faq']),
                default => null,
            };

            $section['settings'] = $s;
            $sections[] = $section;
        }

        // Anything else they've filled in stays: an announcement on top, the rest before "Visit us".
        $used = array_column($sections, 'id');
        $site = ShopSite::fromArray($current, $shop);
        foreach ($current['sections'] ?? [] as $section) {
            if (in_array($section['id'], $used, true) || ! $section['enabled'] || ! $site->hasContent($section)) {
                continue;
            }
            if ($section['type'] === 'announcement') {
                array_unshift($sections, $section);
                continue;
            }
            $at = array_search('visit', array_column($sections, 'type'), true);
            array_splice($sections, $at === false ? count($sections) : $at, 0, [$section]);
        }

        return [
            'template' => $template,
            'brand_color' => $brand,
            'fonts' => ['heading' => $headingFont, 'body' => $bodyFont],
            'colors' => [],
            'sections' => $sections,
        ] + $current;
    }
}
