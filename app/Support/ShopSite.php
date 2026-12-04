<?php

namespace App\Support;

use App\Models\Shop;
use Illuminate\Support\Str;

/**
 * A shop's website: a template (the look), a brand colour, and an ordered list of
 * sections the owner arranges in the website builder.
 *
 * Stored as JSON on the shop (`site` is live, `site_draft` is being edited). Everything
 * read from storage goes through fromArray(), which drops anything unknown or invalid,
 * so a bad save can never break the public page.
 */
class ShopSite
{
    public const DEFAULT_TEMPLATE = 'modern';

    /**
     * Templates set the look (fonts, palette, corners, banner style) and the
     * starting sections. Switching template keeps the owner's sections.
     */
    public const TEMPLATES = [
        'modern' => [
            'dark' => false,
            'label' => 'Modern',
            'brand' => '#18181b', // suggested brand colour, see brandForTemplate()
            'description' => 'Clean and bright, with a full-width photo banner.',
            'fonts' => ['heading' => 'Instrument Sans', 'body' => 'Instrument Sans'],
            'font_url' => null, // already loaded by the app
            'heading_transform' => 'none',
            'heading_tracking' => '-0.02em',
            'palette' => ['bg' => '#ffffff', 'surface' => '#ffffff', 'alt' => '#fafafa', 'text' => '#18181b', 'muted' => '#71717a', 'border' => '#e4e4e7'],
            'radius' => '1rem',
            'hero' => 'banner',
            'sections' => ['hero', 'about', 'services', 'team', 'reviews', 'visit', 'cta'],
        ],
        'classic' => [
            'dark' => false,
            'label' => 'Classic',
            'brand' => '#7c4a1e',
            'description' => 'Warm tones and elegant serif headings. Timeless.',
            'fonts' => ['heading' => 'Playfair Display', 'body' => 'Instrument Sans'],
            'font_url' => 'https://fonts.bunny.net/css?family=playfair-display:600,700',
            'heading_transform' => 'none',
            'heading_tracking' => '0',
            'palette' => ['bg' => '#faf7f2', 'surface' => '#ffffff', 'alt' => '#f3ede4', 'text' => '#2b2118', 'muted' => '#7a6a5a', 'border' => '#e7dccd'],
            'radius' => '0.375rem',
            'hero' => 'split',
            'sections' => ['hero', 'about', 'services', 'gallery', 'team', 'visit'],
        ],
        'bold' => [
            'dark' => true,
            'label' => 'Bold',
            'brand' => '#f59e0b',
            'description' => 'Dark, strong and confident, with big uppercase headings.',
            'fonts' => ['heading' => 'Oswald', 'body' => 'Instrument Sans'],
            'font_url' => 'https://fonts.bunny.net/css?family=oswald:500,600,700',
            'heading_transform' => 'uppercase',
            'heading_tracking' => '0.02em',
            'palette' => ['bg' => '#0f0f10', 'surface' => '#1a1a1d', 'alt' => '#151517', 'text' => '#f4f4f5', 'muted' => '#a1a1aa', 'border' => '#2a2a2e'],
            'radius' => '0',
            'hero' => 'banner',
            'sections' => ['hero', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta'],
        ],
        'minimal' => [
            'dark' => false,
            'label' => 'Minimal',
            'brand' => '#0a0a0a',
            'description' => 'Simple and spacious. Lets your services do the talking.',
            'fonts' => ['heading' => 'Inter', 'body' => 'Inter'],
            'font_url' => 'https://fonts.bunny.net/css?family=inter:400,500,600,700',
            'heading_transform' => 'none',
            'heading_tracking' => '-0.03em',
            'palette' => ['bg' => '#ffffff', 'surface' => '#ffffff', 'alt' => '#ffffff', 'text' => '#0a0a0a', 'muted' => '#737373', 'border' => '#e5e5e5'],
            'radius' => '0.5rem',
            'hero' => 'centered',
            'sections' => ['hero', 'services', 'team', 'visit'],
        ],
        'blush' => [
            'dark' => false,
            'label' => 'Blush',
            'brand' => '#a21caf',
            'description' => 'Soft pinks and plums with elegant headings. Made for beauty.',
            'fonts' => ['heading' => 'Cormorant Garamond', 'body' => 'Instrument Sans'],
            'font_url' => 'https://fonts.bunny.net/css?family=cormorant-garamond:500,600,700',
            'heading_transform' => 'none',
            'heading_tracking' => '0',
            'palette' => ['bg' => '#fdf6f9', 'surface' => '#ffffff', 'alt' => '#f9ebf3', 'text' => '#3b1d3a', 'muted' => '#8b6585', 'border' => '#f0d9e8'],
            'radius' => '1.5rem',
            'hero' => 'split',
            'sections' => ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta'],
        ],
    ];

    /**
     * Section types. `fields` are what the owner can edit; an empty value falls back to
     * `default` (or to the shop's own details, see setting()).
     *   multiple:  can be added more than once
     *   required:  can't be hidden or removed (the booking menu)
     */
    public const SECTIONS = [
        'hero' => [
            'label' => 'Header banner', 'icon' => 'photo', 'multiple' => false, 'required' => false,
            'description' => 'The big banner at the top with your name and a booking button.',
            'fields' => [
                'layout' => ['type' => 'select', 'label' => 'Style', 'options' => ['banner' => 'Full-width photo', 'split' => 'Text beside photo', 'centered' => 'Centred text, no photo']],
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'placeholder' => 'Your business name'],
                'subheading' => ['type' => 'text', 'label' => 'Subheading', 'max' => 160, 'placeholder' => 'Your tagline'],
                'button' => ['type' => 'text', 'label' => 'Button text', 'max' => 30, 'default' => 'Book an appointment'],
                'image' => ['type' => 'image', 'label' => 'Photo'],
            ],
        ],
        'about' => [
            'label' => 'About', 'icon' => 'information-circle', 'multiple' => false, 'required' => false,
            'description' => 'Tell clients your story.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'About us'],
                'body' => ['type' => 'textarea', 'label' => 'Text', 'max' => 2000, 'placeholder' => 'Uses the "About" text from your business details'],
            ],
        ],
        'services' => [
            'label' => 'Services & booking', 'icon' => 'scissors', 'multiple' => false, 'required' => true,
            'description' => 'Your price list. Clients pick a service here to book.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Services & prices'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 200, 'default' => 'Choose a service to see available times.'],
            ],
        ],
        'team' => [
            'label' => 'Team', 'icon' => 'user-group', 'multiple' => false, 'required' => false,
            'description' => 'Your barbers, with their photos and bios from the Team page.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Meet the team'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 200, 'default' => 'The people behind the chair.'],
            ],
        ],
        'gallery' => [
            'label' => 'Gallery', 'icon' => 'squares-2x2', 'multiple' => false, 'required' => false,
            'description' => 'Show off your best cuts.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Our work'],
                'images' => ['type' => 'images', 'label' => 'Photos', 'max' => 12],
            ],
        ],
        'reviews' => [
            'label' => 'Reviews', 'icon' => 'chat-bubble-left-right', 'multiple' => false, 'required' => false,
            'description' => 'Quotes from happy clients.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'What our clients say'],
                'items' => ['type' => 'reviews', 'label' => 'Reviews', 'max' => 6],
            ],
        ],
        'visit' => [
            'label' => 'Location & hours', 'icon' => 'map-pin', 'multiple' => false, 'required' => false,
            'description' => 'Address, directions, contact details and opening hours.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Visit us'],
            ],
        ],
        'cta' => [
            'label' => 'Booking banner', 'icon' => 'megaphone', 'multiple' => false, 'required' => false,
            'description' => 'A coloured strip that nudges visitors to book.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Ready for your next appointment?'],
                'button' => ['type' => 'text', 'label' => 'Button text', 'max' => 30, 'default' => 'Book online now'],
            ],
        ],
        'text' => [
            'label' => 'Text block', 'icon' => 'document-text', 'multiple' => true, 'required' => false,
            'description' => 'A heading and paragraph for anything else: offers, policies, news.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80],
                'body' => ['type' => 'textarea', 'label' => 'Text', 'max' => 2000],
            ],
        ],
    ];

    /** Header menu labels for sections worth linking to. */
    private const NAV_LABELS = ['services' => 'Services', 'team' => 'Team', 'gallery' => 'Gallery', 'reviews' => 'Reviews', 'visit' => 'Visit us'];

    public const MAX_SECTIONS = 20;

    /** @param  array<int, array{id: string, type: string, enabled: bool, settings: array}>  $sections */
    private function __construct(
        public readonly Shop $shop,
        public readonly string $template,
        public readonly string $brandColor,
        public readonly array $sections,
    ) {}

    /** Build a clean site from stored JSON; anything missing or invalid falls back to defaults. */
    public static function fromArray(?array $data, Shop $shop): self
    {
        if (! $data) {
            return static::defaultFor($shop, $shop->defaultTemplate());
        }

        $template = array_key_exists($data['template'] ?? null, self::TEMPLATES) ? $data['template'] : self::DEFAULT_TEMPLATE;
        $brand = static::cleanColor($data['brand_color'] ?? null) ?? static::cleanColor($shop->brand_color) ?? Shop::DEFAULT_BRAND_COLOR;

        $sections = [];
        $seenTypes = [];
        $seenIds = [];
        foreach (array_slice(is_array($data['sections'] ?? null) ? $data['sections'] : [], 0, self::MAX_SECTIONS) as $raw) {
            $type = is_array($raw) ? ($raw['type'] ?? null) : null;
            if (! is_string($type) || ! isset(self::SECTIONS[$type])) {
                continue;
            }
            if (! self::SECTIONS[$type]['multiple'] && isset($seenTypes[$type])) {
                continue;
            }

            $id = is_string($raw['id'] ?? null) && preg_match('/^[a-z0-9]{1,16}$/', $raw['id']) && ! isset($seenIds[$raw['id']])
                ? $raw['id']
                : static::newId();

            $sections[] = [
                'id' => $id,
                'type' => $type,
                'enabled' => self::SECTIONS[$type]['required'] || (bool) ($raw['enabled'] ?? true),
                'settings' => static::cleanSettings($type, is_array($raw['settings'] ?? null) ? $raw['settings'] : [], $shop),
            ];
            $seenTypes[$type] = true;
            $seenIds[$id] = true;
        }

        // The booking menu always exists: without it nobody can book.
        if (! isset($seenTypes['services'])) {
            $at = isset($sections[0]) && $sections[0]['type'] === 'hero' ? 1 : 0;
            array_splice($sections, $at, 0, [static::newSection('services', $shop)]);
        }

        return new self($shop, $template, $brand, array_values($sections));
    }

    /** What a shop gets before it has used the builder: the chosen template's sections. */
    public static function defaultFor(Shop $shop, string $template = self::DEFAULT_TEMPLATE): self
    {
        $template = isset(self::TEMPLATES[$template]) ? $template : self::DEFAULT_TEMPLATE;

        $sections = array_map(fn ($type) => static::newSection($type, $shop, $template), self::TEMPLATES[$template]['sections']);

        return new self($shop, $template, static::cleanColor($shop->brand_color) ?? self::TEMPLATES[$template]['brand'] ?? Shop::DEFAULT_BRAND_COLOR, $sections);
    }

    public static function newSection(string $type, Shop $shop, ?string $template = null): array
    {
        $settings = [];
        if ($type === 'hero') {
            $settings['layout'] = self::TEMPLATES[$template ?? self::DEFAULT_TEMPLATE]['hero'];
            // Start from the cover photo uploaded before the builder existed.
            $settings['image'] = $shop->cover_path;
        }

        return ['id' => static::newId(), 'type' => $type, 'enabled' => true, 'settings' => static::cleanSettings($type, $settings, $shop)];
    }

    public static function newId(): string
    {
        return Str::lower(Str::random(10));
    }

    public function toArray(): array
    {
        return ['template' => $this->template, 'brand_color' => $this->brandColor, 'sections' => $this->sections];
    }

    public function withTemplate(string $template): self
    {
        return static::fromArray(['template' => $template] + $this->toArray(), $this->shop);
    }

    /* ---------------------------------------------------------------- rendering */

    /** Sections visitors see, in order. */
    public function visibleSections(): array
    {
        return array_values(array_filter($this->sections, fn ($s) => $s['enabled']));
    }

    /**
     * The brand colour after switching template: the new template's suggestion, unless the
     * owner picked their own colour (anything other than the default or the old suggestion).
     */
    public static function brandForTemplate(string $current, string $from, string $to): string
    {
        $untouched = in_array(strtolower($current), [Shop::DEFAULT_BRAND_COLOR, self::TEMPLATES[$from]['brand'] ?? null], true);

        return $untouched ? self::TEMPLATES[$to]['brand'] : $current;
    }

    /** Dark templates also switch Flux's form fields and buttons to their dark styles. */
    public function isDark(): bool
    {
        return $this->templateConfig()['dark'];
    }

    public function templateConfig(): array
    {
        return self::TEMPLATES[$this->template];
    }

    /** A setting with its fallback: the owner's text, else the shop's details, else the default. */
    public function setting(array $section, string $key): mixed
    {
        $value = $section['settings'][$key] ?? null;
        if ($value !== null && $value !== '' && $value !== []) {
            return $value;
        }

        return match ([$section['type'], $key]) {
            ['hero', 'heading'] => $this->shop->name,
            ['hero', 'subheading'] => $this->shop->tagline,
            ['about', 'body'] => $this->shop->description,
            default => self::SECTIONS[$section['type']]['fields'][$key]['default'] ?? null,
        };
    }

    /** Anchor for in-page links: the type for one-off sections, unique for repeatable ones. */
    public static function anchor(array $section): string
    {
        return self::SECTIONS[$section['type']]['multiple'] ? 'section-'.$section['id'] : $section['type'];
    }

    /** @return array<string, string> anchor => label, for the site's header menu. */
    public function navLinks(): array
    {
        $links = [];
        foreach ($this->visibleSections() as $section) {
            if (isset(self::NAV_LABELS[$section['type']]) && $this->hasContent($section)) {
                $links[static::anchor($section)] = self::NAV_LABELS[$section['type']];
            }
        }

        return $links;
    }

    /** Sections with nothing to show (an empty gallery, say) are skipped rather than rendered blank. */
    public function hasContent(array $section): bool
    {
        return match ($section['type']) {
            'about' => filled($this->setting($section, 'body')),
            'gallery' => ! empty($section['settings']['images']),
            'reviews' => ! empty($section['settings']['items']),
            'team' => $this->shop->staff()->bookable()->exists(),
            'text' => filled($section['settings']['heading'] ?? null) || filled($section['settings']['body'] ?? null),
            default => true,
        };
    }

    public function heroImageUrl(): ?string
    {
        foreach ($this->visibleSections() as $section) {
            if ($section['type'] === 'hero' && ($path = $section['settings']['image'] ?? null)) {
                return static::imageUrl($path);
            }
        }

        return null;
    }

    public static function imageUrl(?string $path): ?string
    {
        return $path ? \Illuminate\Support\Facades\Storage::disk('public')->url($path) : null;
    }

    /** CSS custom properties for the template and brand colour. */
    public function cssVariables(): string
    {
        $t = $this->templateConfig();
        $p = $t['palette'];
        $accent = $this->accentColor();

        $vars = [
            '--brand' => $accent,
            '--brand-fg' => Color::readableOn($accent),
            '--site-bg' => $p['bg'],
            '--site-surface' => $p['surface'],
            '--site-alt' => $p['alt'],
            '--site-text' => $p['text'],
            '--site-muted' => $p['muted'],
            '--site-border' => $p['border'],
            '--site-radius' => $t['radius'],
            '--font-heading' => "'{$t['fonts']['heading']}', ui-sans-serif, system-ui, sans-serif",
            '--font-body' => "'{$t['fonts']['body']}', ui-sans-serif, system-ui, sans-serif",
            '--heading-transform' => $t['heading_transform'],
            '--heading-tracking' => $t['heading_tracking'],
            // Flux buttons follow the brand colour.
            '--color-accent' => 'var(--brand)',
            '--color-accent-content' => 'var(--brand)',
            '--color-accent-foreground' => 'var(--brand-fg)',
        ];

        return collect($vars)->map(fn ($v, $k) => "$k: $v;")->implode(' ');
    }

    /**
     * The brand colour, unless it would vanish against the template's background
     * (a black brand on the dark template, say); then the template's text colour.
     */
    public function accentColor(): string
    {
        $bg = $this->templateConfig()['palette']['bg'];

        return Color::contrast($this->brandColor, $bg) >= 1.2 ? $this->brandColor : $this->templateConfig()['palette']['text'];
    }

    /* ---------------------------------------------------------------- cleaning */

    private static function cleanSettings(string $type, array $raw, Shop $shop): array
    {
        $clean = [];
        foreach (self::SECTIONS[$type]['fields'] as $key => $field) {
            $value = $raw[$key] ?? null;

            $clean[$key] = match ($field['type']) {
                'text', 'textarea' => is_scalar($value) ? Str::limit(trim((string) $value), $field['max'], '') : '',
                'select' => is_string($value) && isset($field['options'][$value]) ? $value : array_key_first($field['options']),
                'image' => static::cleanImagePath($value, $shop),
                'images' => array_values(array_slice(array_filter(array_map(fn ($p) => static::cleanImagePath($p, $shop), is_array($value) ? $value : [])), 0, $field['max'])),
                'reviews' => array_values(array_slice(array_map(fn ($r) => [
                    'quote' => Str::limit(trim((string) (is_array($r) ? ($r['quote'] ?? '') : '')), 400, ''),
                    'name' => Str::limit(trim((string) (is_array($r) ? ($r['name'] ?? '') : '')), 60, ''),
                ], is_array($value) ? array_filter($value, 'is_array') : []), 0, $field['max'])),
            };
        }

        return $clean;
    }

    /** Only images this shop uploaded (its own folder, or its legacy cover photo) are allowed. */
    private static function cleanImagePath(mixed $path, Shop $shop): ?string
    {
        if (! is_string($path) || str_contains($path, '..')) {
            return null;
        }

        return str_starts_with($path, static::uploadFolder($shop).'/') || ($shop->cover_path && $path === $shop->cover_path) ? $path : null;
    }

    public static function uploadFolder(Shop $shop): string
    {
        return 'sites/'.$shop->id;
    }

    private static function cleanColor(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : null;
    }
}
