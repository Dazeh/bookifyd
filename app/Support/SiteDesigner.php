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
            ['bold', '#dc2626', 'bebas-neue', '', 'banner-center', ['hero', 'services', 'team', 'gallery', 'reviews', 'faq', 'visit', 'cta']],
            ['luxe', '#b08d57', 'playfair-display', '', 'split', ['hero', 'about', 'services', 'team', 'reviews', 'visit', 'cta']],
            ['modern', '#0f766e', 'oswald', 'inter', 'split', ['hero', 'services', 'about', 'gallery', 'team', 'visit', 'cta']],
            ['classic', '#1f3a2e', 'dm-serif-display', '', 'banner', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit']],
            ['bold', '#38bdf8', 'oswald', '', 'centered', ['hero', 'services', 'team', 'reviews', 'visit', 'cta']],
            ['minimal', '#7c2d12', 'montserrat', 'montserrat', 'banner', ['hero', 'services', 'gallery', 'team', 'reviews', 'visit']],
        ],
        'hair_salon' => [
            ['modern', '#be185d', '', '', 'banner-center', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta']],
            ['classic', '#7c4a1e', '', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit']],
            ['minimal', '#0a0a0a', 'fraunces', '', 'centered', ['hero', 'services', 'gallery', 'team', 'visit']],
            ['luxe', '#c9a54c', '', '', 'banner', ['hero', 'about', 'services', 'beforeafter', 'team', 'reviews', 'visit', 'cta']],
            ['blush', '#9d174d', '', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'faq', 'visit']],
            ['modern', '#0f766e', 'playfair-display', '', 'split', ['hero', 'services', 'about', 'gallery', 'team', 'reviews', 'visit', 'cta']],
            ['blush', '#be123c', 'dm-serif-display', '', 'banner-center', ['hero', 'about', 'services', 'beforeafter', 'team', 'reviews', 'visit', 'cta']],
            ['classic', '#4c1d95', 'cormorant-garamond', '', 'banner', ['hero', 'about', 'services', 'gallery', 'team', 'faq', 'visit']],
            ['minimal', '#a16207', 'montserrat', 'montserrat', 'split', ['hero', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta']],
            ['luxe', '#e5c07b', 'cormorant-garamond', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta']],
            ['bold', '#ec4899', 'bebas-neue', '', 'banner', ['hero', 'services', 'gallery', 'beforeafter', 'team', 'reviews', 'visit', 'cta']],
        ],
        'nail_salon' => [
            ['blush', '#a21caf', '', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta']],
            ['modern', '#db2777', 'poppins', 'poppins', 'banner-center', ['hero', 'services', 'gallery', 'reviews', 'team', 'visit', 'cta']],
            ['minimal', '#be123c', 'cormorant-garamond', '', 'centered', ['hero', 'services', 'gallery', 'team', 'visit']],
            ['luxe', '#d4a373', '', '', 'banner', ['hero', 'about', 'services', 'gallery', 'reviews', 'visit', 'cta']],
            ['classic', '#9f1239', 'lora', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'faq', 'visit']],
            ['blush', '#db2777', 'fraunces', 'poppins', 'banner-center', ['hero', 'services', 'gallery', 'reviews', 'team', 'faq', 'visit', 'cta']],
            ['modern', '#7c3aed', 'space-grotesk', 'space-grotesk', 'split', ['hero', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta']],
            ['luxe', '#f0abfc', 'playfair-display', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta']],
            ['minimal', '#0d9488', 'poppins', 'poppins', 'banner', ['hero', 'services', 'gallery', 'reviews', 'visit']],
            ['bold', '#f472b6', 'bebas-neue', '', 'banner-center', ['hero', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta']],
            ['classic', '#b45309', 'cormorant-garamond', '', 'banner', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit']],
        ],
        'beauty' => [
            ['blush', '#a21caf', '', '', 'split', ['hero', 'about', 'services', 'team', 'reviews', 'faq', 'visit', 'cta']],
            ['classic', '#6b4f3a', 'cormorant-garamond', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit']],
            ['minimal', '#0f766e', 'fraunces', '', 'centered', ['hero', 'about', 'services', 'team', 'visit']],
            ['luxe', '#c9a54c', '', '', 'banner-center', ['hero', 'about', 'services', 'gallery', 'reviews', 'visit', 'cta']],
            ['modern', '#7c3aed', '', '', 'banner', ['hero', 'services', 'about', 'team', 'reviews', 'faq', 'visit', 'cta']],
            ['minimal', '#9a3412', 'cormorant-garamond', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit']],
            ['blush', '#be185d', 'playfair-display', '', 'banner-center', ['hero', 'services', 'about', 'gallery', 'team', 'reviews', 'faq', 'visit', 'cta']],
            ['luxe', '#d6b98c', 'cormorant-garamond', '', 'split', ['hero', 'about', 'services', 'team', 'reviews', 'faq', 'visit', 'cta']],
            ['modern', '#0e7490', 'lora', '', 'banner-center', ['hero', 'about', 'services', 'beforeafter', 'team', 'reviews', 'visit', 'cta']],
            ['classic', '#57534e', 'fraunces', '', 'banner', ['hero', 'about', 'services', 'gallery', 'team', 'faq', 'visit']],
            ['minimal', '#5f7a61', 'dm-serif-display', 'inter', 'centered', ['hero', 'about', 'services', 'gallery', 'reviews', 'visit', 'cta']],
        ],
        'other' => [
            ['modern', '#18181b', '', '', 'banner', ['hero', 'about', 'services', 'team', 'reviews', 'visit', 'cta']],
            ['bold', '#f59e0b', '', '', 'banner', ['hero', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta']],
            ['classic', '#7c4a1e', '', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'visit']],
            ['minimal', '#0a0a0a', '', '', 'centered', ['hero', 'services', 'team', 'visit']],
            ['luxe', '#c9a54c', '', '', 'banner-center', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta']],
            ['modern', '#2563eb', 'montserrat', 'montserrat', 'split', ['hero', 'about', 'services', 'team', 'reviews', 'faq', 'visit', 'cta']],
            ['blush', '#9d174d', '', '', 'split', ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit']],
            ['classic', '#1f3a2e', 'lora', '', 'banner', ['hero', 'about', 'services', 'team', 'reviews', 'visit', 'cta']],
            ['minimal', '#4338ca', 'space-grotesk', 'space-grotesk', 'banner-center', ['hero', 'services', 'gallery', 'team', 'faq', 'visit']],
            ['bold', '#ef4444', 'oswald', '', 'split', ['hero', 'services', 'team', 'reviews', 'visit', 'cta']],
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
                'Old-school barbering, modern style{in_town}.',
                'Fresh fades and sharp lines, every time.',
                'Grab a chair, have a chat and leave looking sharp.',
            ],
            'button' => ['Book a cut', 'Book your chair', 'Book now', 'Book a slot'],
            'about_heading' => ['About the shop', 'The shop', 'More than a haircut', 'Who we are', 'Proper barbering'],
            'about' => [
                "{name} is a barbershop{in_town} built on sharp cuts and good chat. Whether it's a skin fade, a classic short back and sides or a beard tidy, our {staffs} take their time to get it right.\n\nBook online in seconds and skip the queue.",
                "At {name} we keep it simple: great haircuts, honest prices and a chair that's ready when you arrive.\n\nFrom tight fades to full beard sculpts, our {staffs} know their craft. Pick a time that suits you and we'll take care of the rest.",
                "Good haircuts never go out of style. At {name}{in_town} our {staffs} blend classic barbering with modern technique, so whether you want the same cut you've had for years or something completely new, you're in safe hands.\n\nBook online, turn up and relax.",
                "{name} is the kind of barbershop you'll keep coming back to: friendly faces, a relaxed atmosphere and cuts done right the first time.\n\nFades, crops, beard work and hot-towel shaves. Pick your service and grab a time that suits you.",
            ],
            'services' => [['Cuts & prices', 'Pick a service to see free times.'], ['The menu', 'Choose your cut and grab a time.'], ['Services & prices', 'Choose a service to see available times.'], ['Price list', 'Simple prices, no surprises. Pick a service to book.']],
            'team' => [['Your barbers', 'Pick your favourite or take the first free chair.'], ['Meet the barbers', 'The hands behind the fades.'], ['The team', 'Skilled, friendly and always on time.'], ['In the chair', 'Book with your regular or try someone new.']],
            'gallery' => ['Fresh cuts', 'Recent work', 'Our work', 'Cuts of the week', 'The chair\'s best work'],
            'reviews' => ['What the lads say', 'Straight from the chair', 'What our clients say', 'Five-star fades', 'Don\'t just take our word for it'],
            'cta' => [['Due a fresh cut?', 'Book your chair'], ['Looking sharp starts here', 'Book now'], ['Ready when you are', 'Book online'], ['Let\'s get you sorted', 'Book your chair'], ['Your next cut is a few taps away', 'Book now']],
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
                'Healthy, glossy hair{in_town}, done with care.',
                'Colour, cuts and blow-dries by people who love hair.',
                'Relax, unwind and leave with hair you love.',
            ],
            'button' => ['Book an appointment', 'Book your visit', 'Book now', 'Book your hair'],
            'about_heading' => ['About the salon', 'Welcome to {name}', 'Our salon', 'Our story', 'Hair you\'ll love'],
            'about' => [
                "{name} is a hair salon{in_town} where every appointment starts with a proper chat about what you want. Cuts, colour, blow-dries or a complete change, our {staffs} will take care of you.\n\nBook online any time and pick the {staff} you love.",
                "At {name} we believe great hair should feel effortless. Our {staffs} keep up with the latest techniques so you can relax and enjoy the result.\n\nChoose a service, pick a time and we'll see you soon.",
                "We opened {name} to create a salon where everyone feels welcome and every appointment feels like a treat. Our {staffs} take the time to listen, advise and create a look that suits your hair and your lifestyle.\n\nBook online any time.",
                "From balayage and highlights to precision cuts and occasion styling, {name}{in_town} covers it all.\n\nWe use quality products, keep up with the latest trends and never rush. Pick your service and choose a time.",
            ],
            'services' => [['Services & prices', 'Choose a service to see available times.'], ['Our menu', 'Cuts, colour and styling. Pick one to see free times.'], ['Treatments & prices', 'Find what you need and book in seconds.'], ['Cuts, colour & styling', 'Pick a service to see available times.']],
            'team' => [['Meet the stylists', 'Talented, friendly and passionate about hair.'], ['Our team', 'Find the {staff} that\'s right for you.'], ['The team', 'The people behind the chair.'], ['Your stylists', 'Book with your favourite stylist.']],
            'gallery' => ['Our work', 'Recent transformations', 'Fresh from the salon', 'Colour & cuts', 'Hair we love'],
            'reviews' => ['What our clients say', 'Kind words', 'Loved by our clients', 'Happy clients', 'Our clients love us'],
            'cta' => [['Time for a change?', 'Book an appointment'], ['Treat your hair', 'Book now'], ['Ready for your next appointment?', 'Book online now'], ['Your best hair day starts here', 'Book now'], ['Fancy a fresh look?', 'Book your hair']],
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
                'Long-lasting gels and flawless finishes{in_town}.',
                'Nail art, gels and extensions that turn heads.',
                'Sit back, relax and leave with nails you love.',
            ],
            'button' => ['Book your nails', 'Book an appointment', 'Book now', 'Book a set'],
            'about_heading' => ['About us', 'Welcome to {name}', 'The studio', 'Our studio', 'Nails, done properly'],
            'about' => [
                "{name} is a nail salon{in_town} where every set is done with care. Whether it's a quick polish, a fresh set of extensions or a design you've been saving, our {staffs} will bring it to life.\n\nBook online any time and come in for some well-earned you time.",
                "At {name} we love nails as much as you do. Gels, acrylics, BIAB and nail art, all done in a relaxed, friendly space.\n\nPick your treatment, choose a time and we'll take care of the rest.",
                "{name}{in_town} is all about beautiful, long-lasting nails and a relaxing visit. We take care of your natural nails as much as the finish, so they look great now and stay healthy.\n\nBook online whenever suits you.",
                "Whether you're after a subtle nude, a bold colour or a set covered in detail, our {staffs} love a challenge.\n\nBring your inspiration, pick a time and leave the rest to us.",
            ],
            'services' => [['Treatments & prices', 'Choose a treatment to see available times.'], ['The menu', 'Pick your treatment and grab a time.'], ['Services & prices', 'Choose a service to see available times.'], ['Nail menu', 'Pick a treatment to see free times.']],
            'team' => [['Meet the team', 'The talent behind every set.'], ['Our nail technicians', 'Pick your favourite when you book.'], ['The team', 'Friendly, skilled and detail-obsessed.'], ['Your nail techs', 'Book with your favourite.']],
            'gallery' => ['Recent sets', 'Our work', 'Nail inspiration', 'Latest designs', 'Fresh sets'],
            'reviews' => ['Kind words', 'What our clients say', 'Loved by our clients', 'Nailed it', 'Our clients say'],
            'cta' => [['Time for fresh nails?', 'Book now'], ['Treat yourself', 'Book your nails'], ['Ready for your next set?', 'Book online now'], ['Your next set is waiting', 'Book a set'], ['Fancy something new?', 'Book now']],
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
                'Lashes, brows and skin treatments{in_town}.',
                'Feel good, look great. Book your treatment online.',
                'Expert treatments in a calm, friendly space.',
            ],
            'button' => ['Book a treatment', 'Book an appointment', 'Book now', 'Book your visit'],
            'about_heading' => ['About us', 'Welcome to {name}', 'Your time to relax', 'Our story', 'Feel your best'],
            'about' => [
                "{name} is a calm, friendly space{in_town} for treatments that leave you looking and feeling your best. Our {staffs} take the time to understand what you're after.\n\nBook online whenever suits you.",
                "At {name} every treatment is tailored to you. Whether you're popping in for a quick tidy-up or settling in for something more indulgent, you're in good hands.\n\nChoose your treatment and pick a time.",
                "{name}{in_town} was created as a place to slow down and feel looked after. Every treatment starts with a chat, so we know exactly what you want before we begin.\n\nChoose your treatment and pick a time.",
                "From brows and lashes to facials and waxing, our {staffs} are trained, experienced and genuinely care about the results.\n\nBook online any time, day or night.",
            ],
            'services' => [['Treatments & prices', 'Choose a treatment to see available times.'], ['Our treatments', 'Find what you\'re looking for and book in seconds.'], ['Services & prices', 'Choose a service to see available times.'], ['Treatment menu', 'Pick a treatment to see free times.']],
            'team' => [['Meet the team', 'Experienced, caring and here for you.'], ['Our therapists', 'Pick your favourite when you book.'], ['The team', 'The people who\'ll look after you.'], ['Your therapists', 'Experienced hands, friendly faces.']],
            'gallery' => ['Our work', 'Results', 'Inside {name}', 'Treatments & results', 'Inside the studio'],
            'reviews' => ['Kind words', 'What our clients say', 'Loved by our clients', 'Happy clients', 'What people say'],
            'cta' => [['You deserve a treat', 'Book a treatment'], ['Time for some you time?', 'Book now'], ['Ready for your next appointment?', 'Book online now'], ['Take some time for you', 'Book a treatment'], ['Ready to feel your best?', 'Book now']],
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
                'Quality service{in_town}, booked online in seconds.',
                'Friendly, professional and easy to book.',
            ],
            'button' => ['Book an appointment', 'Book now'],
            'about_heading' => ['About us', 'Welcome to {name}', 'Who we are'],
            'about' => [
                "{name}{in_town} is all about great service and a warm welcome. Our {staffs} take pride in their work and in making every visit easy.\n\nBook online any time.",
                "At {name} we keep things simple: skilled {staffs}, fair prices and booking that takes seconds.\n\nChoose a service and pick a time that suits you.",
                "Welcome to {name}. Our {staffs} take pride in doing great work and making every visit easy, from booking to leaving.\n\nPick a service and choose a time.",
            ],
            'services' => [['Services & prices', 'Choose a service to see available times.'], ['What we offer', 'Pick a service to see free times.'], ['Prices', 'Pick a service to book.']],
            'team' => [['Meet the team', 'The people behind the chair.'], ['Our team', 'Friendly, skilled and here for you.'], ['The people', 'Friendly faces, skilled hands.']],
            'gallery' => ['Our work', 'Recent work', 'Gallery'],
            'reviews' => ['What our clients say', 'Kind words', 'Kind words from clients'],
            'cta' => [['Ready for your next appointment?', 'Book online now'], ['See you soon', 'Book now'], ['Book your visit', 'Book now']],
            'faq' => [
                ['How do I book?', 'Pick a service above, choose a time that suits you and you\'re booked. You\'ll get a confirmation straight away.'],
                ['Can I change or cancel my booking?', 'Yes. Use the link in your confirmation to move or cancel your appointment.'],
            ],
        ],
    ];

    /** Unisex salons share the hair salon's designs. */
    private const ALIASES = ['unisex' => 'hair_salon'];

    /**
     * One of a few background patterns: the template's own, plain and tinted taking turns, or one
     * section picked out in the brand colour.
     */
    private static function withBackgrounds(array $sections): array
    {
        $styled = array_keys(array_filter($sections, fn ($s) => ShopSite::SECTIONS[$s['type']]['backgrounds'] !== []));
        $brandable = array_values(array_filter($styled, fn ($i) => $sections[$i]['type'] !== 'services'
            && in_array('brand', ShopSite::SECTIONS[$sections[$i]['type']]['backgrounds'], true)));

        $pattern = Arr::random($brandable ? ['auto', 'alternate', 'feature'] : ['auto', 'alternate']);
        $feature = $pattern === 'feature' ? Arr::random($brandable) : null;

        foreach ($styled as $n => $i) {
            $sections[$i]['options']['background'] = match ($pattern) {
                'alternate' => $n % 2 ? 'tinted' : 'plain',
                'feature' => $i === $feature ? 'brand' : 'plain',
                default => 'auto',
            };
        }

        return $sections;
    }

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

        $sections = static::withBackgrounds($sections);

        return [
            'template' => $template,
            'brand_color' => $brand,
            'fonts' => ['heading' => $headingFont, 'body' => $bodyFont],
            'colors' => [],
            'sections' => $sections,
        ] + $current;
    }
}
