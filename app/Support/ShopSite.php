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
        'luxe' => [
            'dark' => true,
            'label' => 'Luxe',
            'brand' => '#c9a54c',
            'description' => 'Deep navy and gold with refined serif headings. Upmarket and polished.',
            'fonts' => ['heading' => 'DM Serif Display', 'body' => 'Inter'],
            'font_url' => 'https://fonts.bunny.net/css?family=dm-serif-display:400|inter:400,500,600,700',
            'heading_transform' => 'none',
            'heading_tracking' => '0',
            'palette' => ['bg' => '#0d1321', 'surface' => '#151d2e', 'alt' => '#111827', 'text' => '#f4efe6', 'muted' => '#a9a296', 'border' => '#263147'],
            'radius' => '0.25rem',
            'hero' => 'banner',
            'sections' => ['hero', 'about', 'services', 'gallery', 'team', 'reviews', 'visit', 'cta'],
        ],
    ];

    /**
     * Section types. `fields` are what the owner can edit; an empty value falls back to
     * `default` (or to the shop's own details, see setting()).
     *   multiple:    can be added more than once
     *   required:    can't be hidden or removed (the booking menu)
     *   backgrounds: which background choices it offers (see BACKGROUNDS); [] = its own look
     *   menu:        label in the header menu, when shown there by default (null = not by default)
     */
    /** Header banner looks offered in the section picker: [label, description, settings]. */
    public const HERO_STYLES = [
        'banner' => ['Full-width photo', 'Your photo across the page, with your name over it.', ['layout' => 'banner', 'align' => 'left']],
        'banner-center' => ['Full-width photo, centred', 'The same big photo, with the text and buttons in the middle.', ['layout' => 'banner', 'align' => 'center']],
        'split' => ['Text beside photo', 'Your name and buttons on one side, the photo on the other.', ['layout' => 'split']],
        'centered' => ['Centred text, no photo', 'Clean and simple: just your name, tagline and buttons.', ['layout' => 'centered']],
    ];

    public const SECTIONS = [
        'announcement' => [
            'label' => 'Announcement bar', 'icon' => 'bell-alert', 'multiple' => false, 'required' => false,
            'backgrounds' => [], 'menu' => null,
            'description' => 'A strip at the top for news: holiday closures, new opening hours, a special offer.',
            'fields' => [
                'text' => ['type' => 'text', 'label' => 'Message', 'max' => 160, 'placeholder' => 'Closed 25–26 December. Merry Christmas!'],
                'until' => ['type' => 'date', 'label' => 'Hide it automatically after', 'description' => 'Optional. Leave empty to keep it up until you hide it.'],
            ],
        ],
        'hero' => [
            'label' => 'Header banner', 'icon' => 'photo', 'multiple' => false, 'required' => false,
            'backgrounds' => [], 'menu' => null,
            'description' => 'The big banner at the top with your name and a booking button.',
            'fields' => [
                'layout' => ['type' => 'select', 'label' => 'Style', 'options' => ['banner' => 'Full-width photo', 'split' => 'Text beside photo', 'centered' => 'Centred text, no photo']],
                'align' => ['type' => 'select', 'label' => 'Text position', 'options' => ['left' => 'Left', 'center' => 'Centred'], 'layouts' => ['banner']],
                'eyebrow_show' => ['type' => 'toggle', 'label' => 'Show the small line above the heading', 'default' => true],
                'eyebrow' => ['type' => 'text', 'label' => 'Small line above the heading', 'max' => 60, 'placeholder' => 'Your type of business and town, e.g. Beauty · Cookstown', 'description' => 'Leave empty to use your type of business and town.'],
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'placeholder' => 'Your business name'],
                'subheading' => ['type' => 'text', 'label' => 'Subheading', 'max' => 160, 'placeholder' => 'Your tagline'],
                'button' => ['type' => 'text', 'label' => 'Button text', 'max' => 30, 'default' => 'Book an appointment'],
                'directions' => ['type' => 'toggle', 'label' => 'Show a "Get directions" button', 'default' => true],
                'next_free' => ['type' => 'toggle', 'label' => 'Show your next free time', 'description' => 'Like "Next free: today, 14:30". Kept up to date for you.'],
                'image' => ['type' => 'image', 'label' => 'Photo'],
                'focus' => ['type' => 'focus', 'label' => 'Focus point'],
                'image_alt' => ['type' => 'text', 'label' => 'Describe the photo', 'max' => 120, 'placeholder' => 'e.g. Our shop on Main Street', 'description' => 'Read out by screen readers and used by Google.'],
            ],
        ],
        'about' => [
            'label' => 'About', 'icon' => 'information-circle', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => 'About',
            'description' => 'Tell clients your story.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'About us'],
                'body' => ['type' => 'textarea', 'label' => 'Text', 'max' => 2000, 'placeholder' => 'Uses the "About" text from your business details'],
            ],
        ],
        'services' => [
            'label' => 'Services & booking', 'icon' => 'scissors', 'multiple' => false, 'required' => true,
            'backgrounds' => ['plain', 'tinted'], 'menu' => 'Services',
            'description' => 'Your price list. Clients pick a service here to book.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Services & prices'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 200, 'default' => 'Choose a service to see available times.'],
                'next_free' => ['type' => 'toggle', 'label' => 'Show the next free time for each service', 'description' => 'Like "Next free: tomorrow, 10:30" under each service, so clients can see before they book. Kept up to date for you.'],
            ],
        ],
        'freetimes' => [
            'label' => 'Next free times', 'icon' => 'clock', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => null,
            'description' => 'Your next free appointments, like "Today 14:30". Tapping one goes straight to booking it. Kept up to date for you.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Next free times'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 200, 'default' => 'Tap a time to book it, or choose another below.'],
                'service' => ['type' => 'service', 'label' => 'Times for', 'description' => 'Leave it on your most popular service, or pick one.'],
                'count' => ['type' => 'select', 'label' => 'How many times', 'options' => ['6' => '6', '4' => '4', '8' => '8', '12' => '12']],
            ],
        ],
        'offers' => [
            'label' => 'Featured services', 'icon' => 'tag', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted'], 'menu' => null,
            'description' => 'Spotlight a few services or offers. Prices come from your service list, so they\'re always right.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Popular right now'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 200],
                'items' => ['type' => 'offers', 'label' => 'Services', 'max' => 6],
            ],
        ],
        'team' => [
            'label' => 'Team', 'icon' => 'user-group', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => 'Team',
            'description' => 'Your team, with their photos and bios from the Team page.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Meet the team'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 200, 'default' => 'The people behind the chair.'],
            ],
        ],
        'gallery' => [
            'label' => 'Gallery', 'icon' => 'squares-2x2', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => 'Gallery',
            'description' => 'Show off your best work.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Our work'],
                'images' => ['type' => 'gallery', 'label' => 'Photos', 'max' => 12],
            ],
        ],
        'beforeafter' => [
            'label' => 'Before & after', 'icon' => 'arrows-right-left', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => null,
            'description' => 'Side-by-side transformations that visitors slide to compare.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Before & after'],
                'items' => ['type' => 'pairs', 'label' => 'Transformations', 'max' => 6],
            ],
        ],
        'video' => [
            'label' => 'Video', 'icon' => 'play-circle', 'multiple' => true, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => null,
            'description' => 'A YouTube or Vimeo video: a tour of the shop, a tutorial, a showreel.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80],
                'url' => ['type' => 'video', 'label' => 'Video link', 'placeholder' => 'https://www.youtube.com/watch?v=…'],
            ],
        ],
        'reels' => [
            'label' => 'Reels', 'icon' => 'film', 'multiple' => true, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => null,
            'description' => 'Instagram reels or TikTok videos, side by side. Just paste the links.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'See our work'],
                'urls' => ['type' => 'reels', 'label' => 'Reel links', 'max' => self::MAX_REELS, 'placeholder' => "https://www.instagram.com/reel/…
https://www.tiktok.com/@you/video/…"],
            ],
        ],
        'instagram' => [
            'label' => 'Instagram feed', 'icon' => 'camera', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted'], 'menu' => null,
            'description' => 'Your latest Instagram posts, pulled in for you: post on Instagram and your website keeps up.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Follow us on Instagram'],
                'count' => ['type' => 'select', 'label' => 'How many posts', 'options' => ['8' => '8', '4' => '4', '6' => '6', '12' => '12']],
                'button' => ['type' => 'toggle', 'label' => 'Show a "Follow us" button', 'default' => true],
            ],
        ],
        'reviews' => [
            'label' => 'Reviews', 'icon' => 'chat-bubble-left-right', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted'], 'menu' => 'Reviews',
            'description' => 'Your star rating and reviews from clients, plus any quotes you add.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'What our clients say'],
                'verified' => ['type' => 'toggle', 'label' => 'Show reviews from your clients', 'default' => true,
                    'description' => 'Your star rating and the latest reviews clients left after their visit. To choose which show, feature them on the Reviews page.'],
                'show_rating' => ['type' => 'toggle', 'label' => 'Show your star rating', 'default' => true,
                    'description' => 'The stars and "4.7 from 218 reviews" line above the reviews.'],
                'items' => ['type' => 'reviews', 'label' => 'Your own quotes', 'max' => 6],
            ],
        ],
        'faq' => [
            'label' => 'Questions & answers', 'icon' => 'question-mark-circle', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => 'FAQ',
            'description' => 'Answer the things people always ask: parking, walk-ins, kids\' cuts.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Good to know'],
                'items' => ['type' => 'faq', 'label' => 'Questions', 'max' => 12],
            ],
        ],
        'stats' => [
            'label' => 'Numbers & awards', 'icon' => 'trophy', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => null,
            'description' => 'Headline figures like "10 years" or "2,000+ clients", your star rating, and any awards or qualifications.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'placeholder' => 'Optional, e.g. Why clients choose us'],
                'show_rating' => ['type' => 'toggle', 'label' => 'Include your star rating', 'default' => true,
                    'description' => 'Your average from client reviews, like "4.9 from 218 reviews". Shown once you have '.self::STATS_MIN_REVIEWS.' or more.'],
                'items' => ['type' => 'stats', 'label' => 'Figures', 'max' => 4],
                'awards' => ['type' => 'awards', 'label' => 'Awards & qualifications', 'max' => 8],
            ],
        ],
        'vouchers' => [
            'label' => 'Gift vouchers', 'icon' => 'gift', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => null,
            'description' => 'Let people know you sell gift vouchers: the amounts, and how to buy one.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Gift vouchers'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 200, 'default' => 'Treat someone to something special. Vouchers can be used on any service.'],
                'amounts' => ['type' => 'text', 'label' => 'Amounts', 'max' => 60, 'placeholder' => 'e.g. 25, 50, 100',
                    'description' => 'Separate them with commas. Leave it empty to not show amounts.'],
                'link' => ['type' => 'url', 'label' => 'Where to buy one (optional)', 'placeholder' => 'https://…',
                    'description' => 'A link to where you sell vouchers online. Without one, people are asked to call or pop in.'],
                'button' => ['type' => 'text', 'label' => 'Button text', 'max' => 30, 'default' => 'Buy a voucher'],
                'note' => ['type' => 'text', 'label' => 'Small print', 'max' => 160, 'placeholder' => 'e.g. Valid for 12 months.'],
            ],
        ],
        'loyalty' => [
            'label' => 'Loyalty card', 'icon' => 'star', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => null,
            'description' => 'Show off your loyalty scheme, like "every 6th cut free", as a stamp card.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Loyalty card'],
                'visits' => ['type' => 'select', 'label' => 'The reward comes on visit', 'options' => ['6' => '6th', '3' => '3rd', '4' => '4th', '5' => '5th', '7' => '7th', '8' => '8th', '9' => '9th', '10' => '10th', '11' => '11th', '12' => '12th']],
                'reward' => ['type' => 'text', 'label' => 'The reward', 'max' => 60, 'default' => 'Free haircut'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 200, 'default' => 'Every visit earns a stamp. Fill the card and your next one is on us.'],
                'note' => ['type' => 'text', 'label' => 'Small print', 'max' => 160, 'placeholder' => 'e.g. Ask for your card at your next visit. Stamps last 12 months.'],
            ],
        ],
        'memberships' => [
            'label' => 'Memberships', 'icon' => 'arrow-path-rounded-square', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => 'Memberships',
            'description' => 'Your monthly memberships, with a button to join. Shows once you have one on sale.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Memberships'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 200, 'default' => 'One monthly price, and your visits are covered. Cancel any time.'],
            ],
        ],
        'packages' => [
            'label' => 'Packages', 'icon' => 'ticket', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => 'Packages',
            'description' => 'Your prepaid bundles, like "5 haircuts for £80", with what clients save. Shows once you have one on sale.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Packages'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 200, 'default' => 'Pay up front for a few visits and save.'],
                'note' => ['type' => 'text', 'label' => 'How to buy one', 'max' => 160, 'default' => 'Ask us at your next visit to buy one.'],
            ],
        ],
        'products' => [
            'label' => 'Products', 'icon' => 'shopping-bag', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted'], 'menu' => 'Products',
            'description' => 'What you sell in the shop, like styling products or aftercare, with prices. Add them under Services → Products.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'What we sell'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 200, 'default' => 'The products we use and love, ready to take home.'],
                'note' => ['type' => 'text', 'label' => 'How to buy', 'max' => 160, 'default' => 'Pick them up in the shop, or ask at your next visit.'],
            ],
        ],
        'news' => [
            'label' => 'Latest news', 'icon' => 'newspaper', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted'], 'menu' => 'News',
            'description' => 'Your newest posts: offers, aftercare tips, shop news. Write them under Website → News.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Latest news'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 200, 'placeholder' => 'e.g. Offers, tips and what we have been up to.'],
            ],
        ],
        'brands' => [
            'label' => 'Brands we use', 'icon' => 'sparkles', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted'], 'menu' => null,
            'description' => 'A strip of logos from the products and brands you use.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Brands we use'],
                'images' => ['type' => 'gallery', 'label' => 'Logos', 'max' => 12],
                'mono' => ['type' => 'toggle', 'label' => 'Show the logos in grey', 'default' => true, 'description' => 'Mixed logos look tidier in one colour. They show in full colour when pointed at.'],
            ],
        ],
        'contact' => [
            'label' => 'Message us', 'icon' => 'chat-bubble-oval-left-ellipsis', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => null,   // the Enquiry form is "Contact"
            'description' => 'Buttons to message or call you: WhatsApp, Instagram, Facebook, phone and email.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Message us'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 200, 'default' => 'Questions before you book? We usually reply within a few hours.'],
                'whatsapp' => ['type' => 'phone', 'label' => 'WhatsApp number', 'description' => 'Leave it empty to not show WhatsApp.'],
                'whatsapp_text' => ['type' => 'text', 'label' => 'Message it starts with', 'max' => 120, 'default' => 'Hi! I have a question about booking.'],
                'instagram' => ['type' => 'toggle', 'label' => 'Instagram message button', 'default' => true, 'description' => 'Uses the Instagram link in your business details.'],
                'facebook' => ['type' => 'toggle', 'label' => 'Facebook Messenger button', 'default' => true, 'description' => 'Uses the Facebook link in your business details.'],
                'call' => ['type' => 'toggle', 'label' => 'Call button', 'default' => true],
                'email' => ['type' => 'toggle', 'label' => 'Email button', 'default' => false],
            ],
        ],
        'waitlist' => [
            'label' => 'Join the waitlist', 'icon' => 'bell-alert', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => null,
            'description' => 'For busy days: clients pick a day and we email them if a time opens up.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Fully booked? Join the waitlist'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 200, 'default' => 'Tell us the day you want and we\'ll email you the moment a time opens up. First to book gets it.'],
                'button' => ['type' => 'text', 'label' => 'Button text', 'max' => 30, 'default' => 'Join the waitlist'],
            ],
        ],
        'jobs' => [
            'label' => 'We\'re hiring', 'icon' => 'briefcase', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => 'Careers',
            'description' => 'Jobs and chairs to rent, with a form to apply. Applications are emailed to you.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Join the team'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 240, 'default' => 'We\'re growing and looking for great people to join us.'],
                'roles' => ['type' => 'jobs', 'label' => 'Roles', 'max' => 6],
                'apply' => ['type' => 'toggle', 'label' => 'Show a form to apply', 'default' => true, 'description' => 'Applications are emailed to you. Without it, people are asked to get in touch.'],
                'button' => ['type' => 'text', 'label' => 'Button text', 'max' => 30, 'default' => 'Send application'],
            ],
        ],
        'enquiry' => [
            'label' => 'Enquiry form', 'icon' => 'envelope', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted'], 'menu' => 'Contact',
            'description' => 'A form for weddings, events, group bookings or questions. Messages are emailed to you.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Get in touch'],
                'intro' => ['type' => 'text', 'label' => 'Intro', 'max' => 240, 'default' => 'Planning a wedding, an event or a group booking? Tell us about it and we\'ll get back to you.'],
                'ask_date' => ['type' => 'toggle', 'label' => 'Ask for a date', 'default' => true, 'description' => 'For the day of their wedding or event. Optional for them to fill in.'],
                'button' => ['type' => 'text', 'label' => 'Button text', 'max' => 30, 'default' => 'Send enquiry'],
            ],
        ],
        'policy' => [
            'label' => 'Booking policy', 'icon' => 'shield-check', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => null,
            'description' => 'Your deposit and cancellation rules, written for you from your settings.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Booking policy'],
                'body' => ['type' => 'textarea', 'label' => 'Anything else to add', 'max' => 1000, 'placeholder' => 'e.g. Please arrive 5 minutes early. Late arrivals may need to be rebooked.'],
            ],
        ],
        'visit' => [
            'label' => 'Location & hours', 'icon' => 'map-pin', 'multiple' => false, 'required' => false,
            'backgrounds' => ['plain', 'tinted'], 'menu' => 'Visit us',
            'description' => 'Address, directions, contact details and opening hours.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Visit us'],
                'directions' => ['type' => 'toggle', 'label' => 'Show a "Get directions" button', 'default' => true],
                'map' => ['type' => 'toggle', 'label' => 'Show a map', 'description' => 'A map with a pin on your shop, and nothing else on it.'],
                'pin' => ['type' => 'pin', 'label' => 'Map pin'],
            ],
        ],
        'cta' => [
            'label' => 'Booking banner', 'icon' => 'megaphone', 'multiple' => false, 'required' => false,
            'backgrounds' => [], 'menu' => null,
            'description' => 'A coloured strip that nudges visitors to book.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80, 'default' => 'Ready for your next appointment?'],
                'button' => ['type' => 'text', 'label' => 'Button text', 'max' => 30, 'default' => 'Book online now'],
            ],
        ],
        'text' => [
            'label' => 'Text block', 'icon' => 'document-text', 'multiple' => true, 'required' => false,
            'backgrounds' => ['plain', 'tinted', 'brand'], 'menu' => null,
            'description' => 'A heading and paragraph for anything else: offers, policies, news.',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 80],
                'body' => ['type' => 'textarea', 'label' => 'Text', 'max' => 2000],
            ],
        ],
    ];

    /** Section background choices ('auto' = the template's own). */
    public const BACKGROUNDS = ['auto' => 'Template default', 'plain' => 'Plain', 'tinted' => 'Tinted', 'brand' => 'Brand colour'];

    /**
     * Fonts the owner can swap in for the template's. Loaded from Bunny Fonts (GDPR-friendly).
     * key => [name, bunny family slug and weights (null = already loaded by the app), kind]
     */
    public const FONTS = [
        'instrument-sans' => ['Instrument Sans', null, 'Sans'],
        'inter' => ['Inter', 'inter:400,500,600,700', 'Sans'],
        'montserrat' => ['Montserrat', 'montserrat:400,500,600,700', 'Sans'],
        'poppins' => ['Poppins', 'poppins:400,500,600,700', 'Sans'],
        'space-grotesk' => ['Space Grotesk', 'space-grotesk:400,500,600,700', 'Sans'],
        'oswald' => ['Oswald', 'oswald:400,500,600,700', 'Condensed'],
        'bebas-neue' => ['Bebas Neue', 'bebas-neue:400', 'Condensed'],
        'playfair-display' => ['Playfair Display', 'playfair-display:400,600,700', 'Serif'],
        'cormorant-garamond' => ['Cormorant Garamond', 'cormorant-garamond:400,500,600,700', 'Serif'],
        'dm-serif-display' => ['DM Serif Display', 'dm-serif-display:400', 'Serif'],
        'fraunces' => ['Fraunces', 'fraunces:400,600,700', 'Serif'],
        'lora' => ['Lora', 'lora:400,500,600,700', 'Serif'],
    ];

    /**
     * Logo sizes for the page header: [label, height in px, height on phones]. Small is the square
     * badge; the bigger sizes show the whole logo in its own shape (a wide wordmark stays wide).
     */
    public const LOGO_SIZES = [
        'small' => ['Small', 36, 36],
        'medium' => ['Medium', 48, 40],
        'large' => ['Large', 64, 44],
        'xl' => ['Extra large', 88, 48],
    ];

    public const SEO_TITLE_MAX = 70;

    public const SEO_DESCRIPTION_MAX = 160;

    public const MAX_SECTIONS = 20;

    /** The star rating shows in Numbers & awards once there are this many reviews. */
    public const STATS_MIN_REVIEWS = 3;

    /** Gift voucher amounts shown, at most. */
    public const MAX_VOUCHER_AMOUNTS = 6;

    /**
     * @param  array<int, array{id: string, type: string, enabled: bool, settings: array, options: array}>  $sections
     * @param  array{heading: string, body: string}  $fonts  font keys ('' = the template's)
     * @param  array{title: string, description: string, image: ?string}  $seo
     * @param  array{logo_size: string, show_name: bool, book_button: bool}  $header
     * @param  array{heading: ?string, text: ?string, button: ?string, button_text: ?string}  $colors  font and button colours (null = the default)
     */
    private function __construct(
        public readonly Shop $shop,
        public readonly string $template,
        public readonly string $brandColor,
        public readonly array $sections,
        public readonly array $fonts = ['heading' => '', 'body' => ''],
        public readonly array $seo = ['title' => '', 'description' => '', 'image' => null, 'favicon' => null],
        public readonly array $header = ['logo_size' => 'small', 'show_name' => true, 'book_button' => true],
        public readonly array $colors = ['heading' => null, 'text' => null, 'button' => null, 'button_text' => null],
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
                'options' => static::cleanOptions($type, is_array($raw['options'] ?? null) ? $raw['options'] : []),
            ];
            $seenTypes[$type] = true;
            $seenIds[$id] = true;
        }

        // The booking menu always exists: without it nobody can book.
        if (! isset($seenTypes['services'])) {
            $at = isset($sections[0]) && in_array($sections[0]['type'], ['hero', 'announcement'], true) ? 1 : 0;
            array_splice($sections, $at, 0, [static::newSection('services', $shop, id: isset($seenIds['services']) ? null : 'services')]);
        }

        $fonts = is_array($data['fonts'] ?? null) ? $data['fonts'] : [];
        $seo = is_array($data['seo'] ?? null) ? $data['seo'] : [];
        $header = is_array($data['header'] ?? null) ? $data['header'] : [];
        $colors = is_array($data['colors'] ?? null) ? $data['colors'] : [];

        return new self($shop, $template, $brand, array_values($sections),
            [
                'heading' => static::cleanFont($fonts['heading'] ?? null),
                'body' => static::cleanFont($fonts['body'] ?? null),
            ],
            [
                'title' => static::cleanText($seo['title'] ?? null, self::SEO_TITLE_MAX),
                'description' => static::cleanText($seo['description'] ?? null, self::SEO_DESCRIPTION_MAX),
                'image' => static::cleanImagePath($seo['image'] ?? null, $shop),
                'favicon' => static::cleanImagePath($seo['favicon'] ?? null, $shop),
            ],
            [
                'logo_size' => isset(self::LOGO_SIZES[$header['logo_size'] ?? null]) ? $header['logo_size'] : 'small',
                'show_name' => (bool) ($header['show_name'] ?? true),
                'book_button' => (bool) ($header['book_button'] ?? true),
            ],
            [
                'heading' => static::cleanColor($colors['heading'] ?? null),
                'text' => static::cleanColor($colors['text'] ?? null),
                'button' => static::cleanColor($colors['button'] ?? null),
                'button_text' => static::cleanColor($colors['button_text'] ?? null),
            ],
        );
    }

    /** What a shop gets before it has used the builder: the chosen template's sections. */
    public static function defaultFor(Shop $shop, string $template = self::DEFAULT_TEMPLATE): self
    {
        $template = isset(self::TEMPLATES[$template]) ? $template : self::DEFAULT_TEMPLATE;

        // Fixed ids (the type): a shop with nothing saved yet is built afresh on every page, and the
        // builder and its preview must agree on which section is which.
        $sections = array_map(fn ($type) => static::newSection($type, $shop, $template, id: $type), self::TEMPLATES[$template]['sections']);

        return new self($shop, $template, static::cleanColor($shop->brand_color) ?? self::TEMPLATES[$template]['brand'] ?? Shop::DEFAULT_BRAND_COLOR, $sections);
    }

    public static function newSection(string $type, Shop $shop, ?string $template = null, ?string $id = null): array
    {
        $settings = [];
        if ($type === 'hero') {
            $settings['layout'] = self::TEMPLATES[$template ?? self::DEFAULT_TEMPLATE]['hero'];
            // Start from the cover photo uploaded before the builder existed.
            $settings['image'] = $shop->cover_path;
        }

        return [
            'id' => $id ?? static::newId(),
            'type' => $type,
            'enabled' => true,
            'settings' => static::cleanSettings($type, $settings, $shop),
            'options' => static::cleanOptions($type, []),
        ];
    }

    public static function newId(): string
    {
        return Str::lower(Str::random(10));
    }

    public function toArray(): array
    {
        return [
            'template' => $this->template,
            'brand_color' => $this->brandColor,
            'fonts' => $this->fonts,
            'seo' => $this->seo,
            'header' => $this->header,
            'colors' => $this->colors,
            'sections' => $this->sections,
        ];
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

    /** Whether a section is in the header menu: the owner's choice, else the type's default. */
    public static function inMenu(array $section): bool
    {
        return $section['options']['menu'] ?? (self::SECTIONS[$section['type']]['menu'] !== null);
    }

    /** The section's name in the header menu. */
    public static function menuLabel(array $section): string
    {
        return $section['options']['menu_label']
            ?: self::SECTIONS[$section['type']]['menu']
            ?? (filled($section['settings']['heading'] ?? null) ? Str::limit($section['settings']['heading'], 30, '') : self::SECTIONS[$section['type']]['label']);
    }

    /** @return array<string, string> anchor => label, for the site's header menu. */
    public function navLinks(): array
    {
        $links = [];
        foreach ($this->visibleSections() as $section) {
            if (static::inMenu($section) && $this->hasContent($section)) {
                $links[static::anchor($section)] = static::menuLabel($section);
            }
        }

        return $links;
    }

    /** The latest reviews from clients with something to say, for the Reviews section. */
    public function verifiedReviews(int $limit = 6): \Illuminate\Support\Collection
    {
        // The ones the business picked, in the order it picked them; if it hasn't picked any, the latest.
        return $this->verifiedReviews ??= (function () use ($limit) {
            $base = fn () => $this->shop->reviews()->visible()->whereNotNull('comment')->with('staff:id,name');
            $picked = $base()->whereNotNull('featured_at')->orderBy('featured_at')->limit($limit)->get();

            return $picked->isNotEmpty() ? $picked : $base()->latest()->limit($limit)->get();
        })();
    }

    private ?\Illuminate\Support\Collection $verifiedReviews = null;

    /** Sections with nothing to show (an empty gallery, say) are skipped rather than rendered blank. */
    public function hasContent(array $section): bool
    {
        $s = $section['settings'];

        return match ($section['type']) {
            'announcement' => filled($s['text']) && ! $this->announcementExpired($section),
            'about' => filled($this->setting($section, 'body')),
            'gallery' => ! empty($s['images']),
            'reviews' => collect($s['items'])->contains(fn ($r) => filled($r['quote']))
                || (($s['verified'] ?? true) && $this->verifiedReviews()->isNotEmpty()),
            'faq' => collect($s['items'])->contains(fn ($f) => filled($f['question']) && filled($f['answer'])),
            'offers' => $this->offerServices($section)->isNotEmpty(),
            'beforeafter' => collect($s['items'])->contains(fn ($p) => $p['before'] && $p['after']),
            'video' => static::videoEmbedUrl($s['url']) !== null,
            'reels' => static::reels($section) !== [],
            'team' => $this->shop->staff()->bookable()->exists(),
            'text' => filled($s['heading'] ?? null) || filled($s['body'] ?? null),
            'stats' => $this->statsFigures($section) !== [] || $this->awards($section) !== [],
            'enquiry' => filled($this->enquiryEmail()),
            'memberships' => $this->shop->sellsMemberships(),
            'packages' => $this->packagesForSale()->isNotEmpty(),
            'news' => config('booking.news_enabled') && $this->latestPosts()->isNotEmpty(),
            'products' => $this->productsForSale()->isNotEmpty(),
            'freetimes' => $this->freeTimes($section) !== [],
            'instagram' => $this->instagramPosts($section) !== [],
            'loyalty' => filled($this->setting($section, 'reward')),
            'brands' => ! empty($s['images']),
            'contact' => $this->contactButtons($section) !== [],
            'waitlist' => (bool) $this->shop->waitlist_enabled,
            'jobs' => $this->jobRoles($section) !== [],
            default => true,
        };
    }

    /* ---------------------------------------------------------------- newer sections */

    /** The service the Next free times section shows: the owner's pick, else the most booked lately, else the first. */
    public function freeTimesService(array $section): ?\App\Models\Service
    {
        $services = $this->shop->services()->active()->bookableAlone();
        $picked = $section['settings']['service'] ?? null;

        if ($picked && ($service = (clone $services)->whereKey($picked)->first())) {
            return $service;
        }

        return $this->popularService ??= (function () use ($services) {
            $popular = \App\Models\Booking::where('shop_id', $this->shop->id)->where('starts_at', '>=', now()->subDays(90))
                ->selectRaw('service_id, count(*) as c')->groupBy('service_id')->orderByDesc('c')->pluck('service_id');

            return (clone $services)->whereIn('id', $popular)->get()->sortBy(fn ($s) => $popular->search($s->id))->first()
                ?? (clone $services)->orderBy('sort_order')->orderBy('id')->first();
        })();
    }

    private ?\App\Models\Service $popularService = null;

    /**
     * The next free times for the Next free times section, each with a link that opens the booking
     * steps on that time: [['date' => '2027-01-06', 'time' => '14:30', 'label' => 'Today', 'url' => …], …]
     */
    public function freeTimes(array $section): array
    {
        $service = $this->freeTimesService($section);
        if (! $service) {
            return [];
        }

        $count = (int) ($section['settings']['count'] ?? 6);
        $today = \Carbon\CarbonImmutable::now($this->shop->timezone)->startOfDay();

        return array_map(function ($slot) use ($service, $today) {
            $day = \Carbon\CarbonImmutable::parse($slot['date'], $this->shop->timezone);

            return $slot + [
                'label' => match (true) {
                    $day->isSameDay($today) => 'Today',
                    $day->isSameDay($today->addDay()) => 'Tomorrow',
                    default => $day->format('D j M'),
                },
                'url' => $this->shop->serviceUrl($service).'?'.http_build_query(['date' => $slot['date'], 'time' => $slot['time']]),
            ];
        }, app(\App\Services\AvailabilityService::class)->nextFreeTimes($this->shop, $service, $count));
    }

    /** The newest posts from the shop's connected Instagram, for the Instagram feed section. */
    public function instagramPosts(array $section): array
    {
        return array_slice(\App\Services\Instagram::feed($this->shop), 0, (int) ($section['settings']['count'] ?? 8));
    }

    /** The shop's Instagram profile link, for "Follow us": from its business details, else its connected account. */
    public function instagramProfileUrl(): ?string
    {
        $username = static::instagramUsername($this->shop->instagram_url) ?? $this->shop->instagramAccount?->username;

        return $username ? 'https://www.instagram.com/'.$username.'/' : null;
    }

    /** "joes.barbers" from a link like instagram.com/joes.barbers or a typed "@joes.barbers". */
    public static function instagramUsername(?string $link): ?string
    {
        $link = trim((string) $link);
        if (preg_match('~^@?([A-Za-z0-9._]{1,30})$~', $link, $m)
            || preg_match('~instagram\.com/([A-Za-z0-9._]{1,30})/?(?:[?#].*)?$~i', $link, $m)) {
            return in_array(strtolower($m[1]), ['p', 'reel', 'reels', 'explore', 'stories'], true) ? null : $m[1];
        }

        return null;
    }

    /** "joesbarbers" (or a page id) from a facebook.com link, for a Messenger link. */
    public static function facebookPage(?string $link): ?string
    {
        if (preg_match('~facebook\.com/(?:profile\.php\?id=(\d+)|([A-Za-z0-9.\-]{2,80}))/?(?:[?#].*)?$~i', trim((string) $link), $m)) {
            return ($m[1] ?? '') !== '' ? $m[1] : $m[2];
        }

        return null;
    }

    /** A WhatsApp chat link for a number typed the local way ("07700 900123") or with its code. */
    public static function whatsappLink(?string $number, string $country, string $text = ''): ?string
    {
        // "+44 (0)7700 900123": the bracketed 0 is only dialled from inside the country.
        $number = str_replace('(0)', '', (string) $number);
        $digits = preg_replace('/\D/', '', $number);
        if ($digits === '') {
            return null;
        }

        if (str_starts_with(trim($number), '+') || str_starts_with($digits, '00')) {
            $digits = ltrim($digits, '0');
        } elseif (str_starts_with($digits, '0')) {
            $code = ['GB' => '44', 'IE' => '353', 'US' => '1', 'CA' => '1', 'AU' => '61', 'NZ' => '64'][$country] ?? null;
            if (! $code) {
                return null;   // can't tell which country: they'll need to add the code themselves
            }
            $digits = $code.substr($digits, 1);
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15
            ? 'https://wa.me/'.$digits.($text !== '' ? '?text='.rawurlencode($text) : '')
            : null;
    }

    /**
     * The Message us section's buttons, in order: [['key' => 'whatsapp', 'label' => 'WhatsApp', 'url' => …], …].
     * Each needs its detail filled in somewhere (a number, a link) to show.
     */
    public function contactButtons(array $section): array
    {
        $s = $section['settings'];
        $shop = $this->shop;
        $buttons = [];

        if ($url = static::whatsappLink($s['whatsapp'] ?? null, $shop->country ?: 'GB', (string) $this->setting($section, 'whatsapp_text'))) {
            $buttons[] = ['key' => 'whatsapp', 'label' => 'WhatsApp', 'url' => $url];
        }
        if (($s['instagram'] ?? true) && ($username = static::instagramUsername($shop->instagram_url))) {
            $buttons[] = ['key' => 'instagram', 'label' => 'Instagram', 'url' => 'https://ig.me/m/'.$username];
        }
        if (($s['facebook'] ?? true) && ($page = static::facebookPage($shop->facebook_url))) {
            $buttons[] = ['key' => 'facebook', 'label' => 'Messenger', 'url' => 'https://m.me/'.$page];
        }
        if (($s['call'] ?? true) && ($tel = preg_replace('/[^0-9+]/', '', (string) $shop->phone))) {
            $buttons[] = ['key' => 'call', 'label' => 'Call us', 'url' => 'tel:'.$tel];
        }
        if (($s['email'] ?? false) && ($email = $this->enquiryEmail())) {
            $buttons[] = ['key' => 'email', 'label' => 'Email us', 'url' => 'mailto:'.$email];
        }

        return $buttons;
    }

    /** The We're hiring section's roles that have a title. */
    public function jobRoles(array $section): array
    {
        return array_values(array_filter($section['settings']['roles'] ?? [], fn ($r) => filled($r['title'] ?? null)));
    }

    /** Packages on sale for a service that's still offered, cheapest first. */
    public function packagesForSale(): \Illuminate\Support\Collection
    {
        return $this->packages ??= $this->shop->packages()->where('is_active', true)
            ->whereHas('service', fn ($q) => $q->where('is_active', true))
            ->with('service')->orderBy('price')->get();
    }

    private ?\Illuminate\Support\Collection $packages = null;

    /** Products on sale, in the owner's order. */
    public function productsForSale(): \Illuminate\Support\Collection
    {
        return $this->products ??= $this->shop->products()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
    }

    private ?\Illuminate\Support\Collection $products = null;

    /** The three newest published posts, for the "Latest news" section. */
    public function latestPosts(): \Illuminate\Support\Collection
    {
        return $this->posts ??= $this->shop->posts()->published()->latest('published_at')->limit(3)->get();
    }

    private ?\Illuminate\Support\Collection $posts = null;

    /**
     * Numbers & awards: the owner's figures, with the star rating first when it's on and there are
     * enough reviews. [['value' => '4.9', 'label' => 'from 218 reviews', 'stars' => true], …]
     */
    public function statsFigures(array $section): array
    {
        $figures = [];
        if (($section['settings']['show_rating'] ?? true) && ($rating = $this->shop->rating())['count'] >= self::STATS_MIN_REVIEWS) {
            $figures[] = ['value' => number_format($rating['average'], 1), 'label' => 'from '.number_format($rating['count']).' '.Str::plural('review', $rating['count']), 'stars' => true];
        }
        foreach ($section['settings']['items'] ?? [] as $item) {
            if (filled($item['value']) && filled($item['label'])) {
                $figures[] = ['value' => $item['value'], 'label' => $item['label'], 'stars' => false];
            }
        }

        return $figures;
    }

    /** @return list<string> */
    public function awards(array $section): array
    {
        return array_values(array_filter(array_map(fn ($a) => $a['text'] ?? '', $section['settings']['awards'] ?? []), 'filled'));
    }

    /** Gift voucher amounts typed like "25, 50, £100", in minor units, smallest first. */
    public static function voucherAmounts(array $section): array
    {
        // Commas separate the amounts, so only "." is a decimal point.
        preg_match_all('/\d+(?:\.\d{1,2})?/', (string) ($section['settings']['amounts'] ?? ''), $m);
        $amounts = array_unique(array_filter(array_map(fn ($n) => (int) round((float) $n * 100), $m[0]),
            fn ($minor) => $minor > 0 && $minor <= 1_000_000));
        sort($amounts);

        return array_slice($amounts, 0, self::MAX_VOUCHER_AMOUNTS);
    }

    /** Where enquiries from the website go: the shop's email, or the owner's. */
    public function enquiryEmail(): ?string
    {
        return $this->shop->email ?: $this->shop->owner?->email;
    }

    /** An announcement with an end date stops showing the day after it, in the shop's timezone. */
    public function announcementExpired(array $section): bool
    {
        $until = $section['settings']['until'] ?? '';

        return $until !== '' && now($this->shop->timezone)->toDateString() > $until;
    }

    /** The featured services that can still be booked, in the owner's order, with their badges. */
    public function offerServices(array $section): \Illuminate\Support\Collection
    {
        $items = collect($section['settings']['items'] ?? []);
        if ($items->isEmpty()) {
            return collect();
        }

        $services = $this->shop->services()->active()->bookableAlone()->whereIn('id', $items->pluck('service'))->get()->keyBy('id');

        return $items->filter(fn ($item) => $services->has($item['service']))
            ->map(fn ($item) => ['service' => $services[$item['service']], 'badge' => $item['badge']])
            ->values();
    }

    /** Deposit and cancellation rules in plain words, from the shop's settings. */
    public function policyLines(): array
    {
        $shop = $this->shop;
        $lines = [];

        if ($shop->canTakePayments() && $shop->deposit_type !== \App\Enums\DepositType::None) {
            $lines[] = match ($shop->deposit_type) {
                \App\Enums\DepositType::Fixed => 'A deposit of '.$shop->formatMoney($shop->deposit_value).' is taken when you book online, and comes off your bill.',
                \App\Enums\DepositType::Percent => 'A '.min($shop->deposit_value, 100).'% deposit is taken when you book online, and comes off your bill.',
                \App\Enums\DepositType::Full => 'Online bookings are paid in full when you book.',
                \App\Enums\DepositType::Card => \App\Services\BookingFees::policySentence($shop),
            };
        }

        $hours = (int) $shop->cancellation_notice_hours;
        $lines[] = $hours > 0
            ? 'Need to cancel or move your appointment? Please do it at least '.static::hoursPhrase($hours).' before, using the link in your confirmation email.'
            : 'You can cancel or move your appointment any time before it starts, using the link in your confirmation email.';

        if ($shop->max_advance_days) {
            $lines[] = 'You can book up to '.$shop->max_advance_days.' '.Str::plural('day', $shop->max_advance_days).' ahead.';
        }

        return $lines;
    }

    public static function hoursPhrase(int $hours): string
    {
        return $hours % 24 === 0 && $hours >= 24
            ? ($hours / 24).' '.Str::plural('day', $hours / 24)
            : $hours.' '.Str::plural('hour', $hours);
    }

    /** Most reels in one Reels section. */
    public const MAX_REELS = 6;

    /**
     * An Instagram or TikTok link as something to embed, or null if not recognised.
     * Instagram's own /embed page needs no API key; TikTok's player shows just the video.
     * TikTok's short links (vm.tiktok.com, tiktok.com/t/…) hide the video id, so aren't accepted.
     *
     * @return array{platform: string, src: string, link: string}|null
     */
    public static function reelEmbed(?string $url): ?array
    {
        $url = trim((string) $url);

        if (preg_match('~^(?:https?://)?(?:www\.)?instagram\.com/(?:[A-Za-z0-9._]+/)?(reels?|p|tv)/([A-Za-z0-9_-]{5,40})~', $url, $m)) {
            $kind = str_starts_with($m[1], 'reel') ? 'reel' : $m[1];

            return ['platform' => 'instagram', 'src' => "https://www.instagram.com/$kind/{$m[2]}/embed/", 'link' => "https://www.instagram.com/$kind/{$m[2]}/"];
        }
        if (preg_match('~^(?:https?://)?(?:www\.|m\.)?tiktok\.com/@([A-Za-z0-9._-]{1,40})/video/(\d{8,25})~', $url, $m)) {
            return ['platform' => 'tiktok', 'src' => "https://www.tiktok.com/player/v1/{$m[2]}?rel=0&autoplay=1", 'link' => "https://www.tiktok.com/@{$m[1]}/video/{$m[2]}"];
        }

        return null;
    }

    /**
     * The recognised reels of a Reels section, in order, with their cover photo's URL if any.
     * A reel chosen from the shop's connected Instagram also gets 'video' and 'poster' (fresh CDN
     * URLs) when Instagram can provide them; otherwise it plays as an embed of its link.
     *
     * @return array<int, array{platform: string, src: string, link: string, cover: ?string, video: ?string, poster: ?string}>
     */
    public static function reels(array $section, ?Shop $shop = null): array
    {
        $items = $section['settings']['urls'] ?? [];
        $media = $shop && collect($items)->contains(fn ($r) => ! empty($r['media'])) ? \App\Services\Instagram::media($shop) : [];

        return array_values(array_filter(array_map(function ($reel) use ($media) {
            $embed = static::reelEmbed($reel['url'] ?? null);
            if (! $embed) {
                return null;
            }
            $own = $media[$reel['media'] ?? ''] ?? null;

            return $embed + [
                'cover' => static::imageUrl($reel['cover'] ?? null),
                'video' => $own['video'] ?? null,
                'poster' => $own['poster'] ?? null,
            ];
        }, $items)));
    }

    /** A YouTube or Vimeo link as an embeddable player URL (privacy-enhanced YouTube); null if not recognised. */
    public static function videoEmbedUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        if (preg_match('~^(?:https?://)?(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1];
        }
        if (preg_match('~^(?:https?://)?(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d{5,12})~', $url, $m)) {
            return 'https://player.vimeo.com/video/'.$m[1];
        }

        return null;
    }

    /** Where "Get directions" goes: the map pin if one's been dropped (exact), else a search for the shop. */
    public function directionsUrl(): ?string
    {
        $visit = collect($this->sections)->firstWhere('type', 'visit');
        $pin = $visit ? static::pin($visit) : null;

        return $pin ? 'https://www.google.com/maps/dir/?api=1&destination='.implode(',', $pin) : $this->shop->mapsUrl();
    }

    /** The map pin as [latitude, longitude], or null if none has been dropped. */
    public static function pin(array $section): ?array
    {
        $pin = $section['settings']['pin'] ?? '';

        return $pin === '' ? null : array_map('floatval', explode(',', $pin));
    }

    /** "53.349805,-6.26031", or '' if it isn't a real position. */
    private static function cleanPin(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^\s*(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', $value, $m)) {
            return '';
        }

        [$lat, $lng] = [(float) $m[1], (float) $m[2]];

        return abs($lat) <= 90 && abs($lng) <= 180 ? round($lat, 6).','.round($lng, 6) : '';
    }

    /** "50% 30%": where to anchor the hero photo when it's cropped. */
    public static function focusPosition(array $section): string
    {
        [$x, $y] = explode(',', $section['settings']['focus'] ?? '50,50') + [50, 50];

        return ((int) $x).'% '.((int) $y).'%';
    }

    /**
     * Attributes for the wrapper around each section: the chosen background as CSS variables.
     * The brand background recolours the section's text, borders and buttons to suit it.
     */
    public function sectionStyle(array $section): string
    {
        $p = $this->templateConfig()['palette'];

        return match ($section['options']['background']) {
            'plain' => "--section-bg: {$p['bg']};",
            'tinted' => "--section-bg: {$p['alt']};",
            'brand' => (function () {
                $bg = $this->accentColor();
                $fg = Color::readableOn($bg);

                return "--section-bg: $bg; color: $fg; --site-text: $fg; --site-muted: color-mix(in srgb, $fg 78%, $bg);"
                    ." --site-border: color-mix(in srgb, $fg 22%, $bg); --site-surface: color-mix(in srgb, $fg 8%, $bg);"
                    ." --site-alt: color-mix(in srgb, $fg 8%, $bg); --brand: $fg; --brand-fg: $bg; --site-heading: currentColor;"
                    // Buttons flip to stand out on the brand colour, unless the owner's own button colour already does.
                    .(Color::contrast($this->buttonColor(), $bg) >= 1.5 ? '' : " --btn: $fg; --btn-fg: $bg;");
            })(),
            default => '',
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

    /* ---------------------------------------------------------------- search & sharing */

    /** The browser tab and Google result title. */
    public function pageTitle(): string
    {
        return $this->seo['title'] ?: $this->shop->name.' – '.($this->shop->tagline ?: 'Book online');
    }

    /** The snippet under the title in Google, and in link previews. */
    public function pageDescription(): string
    {
        return $this->seo['description']
            ?: ($this->shop->tagline ?: Str::limit((string) $this->shop->description, self::SEO_DESCRIPTION_MAX - 5) ?: 'Book online with '.$this->shop->name.'.');
    }

    /** The picture shown when the link is shared on WhatsApp, Facebook and so on. */
    public function shareImageUrl(): ?string
    {
        return static::imageUrl($this->seo['image']) ?? $this->heroImageUrl() ?? $this->shop->logoUrl();
    }

    /** The little picture in the browser tab (and on a phone's home screen): their own, else the logo. */
    public function faviconUrl(): ?string
    {
        return static::imageUrl($this->seo['favicon'] ?? null) ?? $this->shop->logoUrl();
    }

    /* ---------------------------------------------------------------- style */

    /** Font stylesheets to load: the template's, plus any the owner swapped in. */
    public function fontUrls(): array
    {
        $families = [];
        foreach (['heading', 'body'] as $role) {
            if (($key = $this->fonts[$role]) && (self::FONTS[$key][1] ?? null)) {
                $families[] = self::FONTS[$key][1];
            }
        }

        $urls = $this->templateConfig()['font_url'] ? [$this->templateConfig()['font_url']] : [];
        if ($families) {
            $urls[] = 'https://fonts.bunny.net/css?family='.implode('|', array_unique($families));
        }

        return $urls;
    }

    public function fontName(string $role): string
    {
        return $this->fonts[$role] ? self::FONTS[$this->fonts[$role]][0] : $this->templateConfig()['fonts'][$role];
    }

    /** Whether the header shows the business name: always, unless there's a logo to show instead. */
    public function showsNameInHeader(): bool
    {
        return $this->header['show_name'] || ! $this->shop->logoUrl();
    }

    /** The square badge (small), or the whole logo at a bigger size. */
    public function logoIsBadge(): bool
    {
        return $this->header['logo_size'] === 'small';
    }

    /** CSS custom properties for the template and brand colour. */
    public function cssVariables(): string
    {
        $t = $this->templateConfig();
        $p = $t['palette'];
        $accent = $this->accentColor();
        $logo = self::LOGO_SIZES[$this->header['logo_size']];

        $vars = [
            '--brand' => $accent,
            '--brand-fg' => Color::readableOn($accent),
            '--site-bg' => $p['bg'],
            '--site-surface' => $p['surface'],
            '--site-alt' => $p['alt'],
            '--site-text' => $this->textColor(),
            // A custom text colour brings its own softer shade for secondary text.
            '--site-muted' => $this->colors['text'] ? "color-mix(in srgb, {$this->colors['text']} 72%, {$p['bg']})" : $p['muted'],
            '--site-border' => $p['border'],
            '--site-radius' => $t['radius'],
            '--font-heading' => "'{$this->fontName('heading')}', ui-sans-serif, system-ui, sans-serif",
            '--font-body' => "'{$this->fontName('body')}', ui-sans-serif, system-ui, sans-serif",
            '--heading-transform' => $t['heading_transform'],
            '--heading-tracking' => $t['heading_tracking'],
            // The header grows with the logo; sections leave room for it when jumped to.
            '--site-logo-h' => $logo[1].'px',
            '--site-logo-h-sm' => $logo[2].'px',
            '--site-header-h' => max(64, $logo[1] + 24).'px',
            '--site-header-h-sm' => max(64, $logo[2] + 20).'px',
            // Buttons: the owner's colours, or the brand colour with readable text.
            '--btn' => $this->buttonColor(),
            '--btn-fg' => $this->buttonTextColor(),
            // Flux buttons follow them.
            '--color-accent' => 'var(--btn)',
            '--color-accent-content' => 'var(--btn)',
            '--color-accent-foreground' => 'var(--btn-fg)',
        ];

        if ($this->colors['heading']) {
            $vars['--site-heading'] = $this->colors['heading'];
        }

        return collect($vars)->map(fn ($v, $k) => "$k: $v;")->implode(' ');
    }

    /** Button background: the owner's, or the brand colour. */
    public function buttonColor(): string
    {
        return $this->colors['button'] ?? $this->accentColor();
    }

    /** Text on buttons: the owner's, or black or white, whichever reads better. */
    public function buttonTextColor(): string
    {
        return $this->colors['button_text'] ?? Color::readableOn($this->buttonColor());
    }

    /** Body text colour: the owner's, or the template's. */
    public function textColor(): string
    {
        return $this->colors['text'] ?? $this->templateConfig()['palette']['text'];
    }

    /** Heading colour: the owner's, or the body text colour. */
    public function headingColor(): string
    {
        return $this->colors['heading'] ?? $this->textColor();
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
            $items = is_array($value) ? array_values(array_filter($value, 'is_array')) : [];

            $clean[$key] = match ($field['type']) {
                'text', 'textarea' => static::cleanText($value, $field['max']),
                'select' => is_string($value) && isset($field['options'][$value]) ? $value : array_key_first($field['options']),
                'toggle' => (bool) ($value ?? $field['default'] ?? false),
                'date' => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) ? $value : '',
                'pin' => static::cleanPin($value),
                'focus' => is_string($value) && preg_match('/^(\d{1,3}),(\d{1,3})$/', $value, $m) && $m[1] <= 100 && $m[2] <= 100 ? "{$m[1]},{$m[2]}" : '50,50',
                // Kept as typed (so a half-pasted link isn't wiped); only a recognised link is ever embedded.
                'video' => static::cleanText($value, 255),
                // Kept as typed, like video links; only a real web link is ever shown (see webLink()).
                'url' => static::cleanText($value, 255),
                // Links as typed (a blank one is a row not filled in yet), each with an optional cover photo.
                // Older drafts stored bare links.
                'reels' => array_slice(array_values(array_map(fn ($reel) => [
                    'url' => static::cleanText(is_array($reel) ? ($reel['url'] ?? null) : $reel, 255),
                    'cover' => is_array($reel) ? static::cleanImagePath($reel['cover'] ?? null, $shop) : null,
                    // Chosen from the shop's connected Instagram: played in our own player (see App\Services\Instagram).
                    'media' => is_array($reel) && is_scalar($reel['media'] ?? null) && preg_match('/^\d{5,30}$/', (string) $reel['media']) ? (string) $reel['media'] : null,
                ], is_array($value) ? $value : preg_split('/\R/', (string) (is_scalar($value) ? $value : '')))), 0, $field['max']),
                'image' => static::cleanImagePath($value, $shop),
                // Photos with captions. Older drafts stored bare paths.
                'gallery' => array_values(array_slice(array_filter(array_map(fn ($img) => ($path = static::cleanImagePath(is_array($img) ? ($img['path'] ?? null) : $img, $shop))
                    ? ['path' => $path, 'caption' => static::cleanText(is_array($img) ? ($img['caption'] ?? null) : null, 120)]
                    : null, is_array($value) ? $value : [])), 0, $field['max'])),
                'reviews' => array_slice(array_map(fn ($r) => [
                    'quote' => static::cleanText($r['quote'] ?? null, 400),
                    'name' => static::cleanText($r['name'] ?? null, 60),
                ], $items), 0, $field['max']),
                'faq' => array_slice(array_map(fn ($f) => [
                    'question' => static::cleanText($f['question'] ?? null, 160),
                    'answer' => static::cleanText($f['answer'] ?? null, 1000),
                ], $items), 0, $field['max']),
                'offers' => static::cleanOffers($items, $shop, $field['max']),
                'stats' => array_slice(array_map(fn ($s) => [
                    'value' => static::cleanText($s['value'] ?? null, 12),
                    'label' => static::cleanText($s['label'] ?? null, 40),
                ], $items), 0, $field['max']),
                'awards' => array_slice(array_map(fn ($a) => ['text' => static::cleanText($a['text'] ?? null, 80)], $items), 0, $field['max']),
                // One of this shop's services; null means "work it out" (see freeTimesService()).
                'service' => is_numeric($value) && $shop->services()->whereKey((int) $value)->exists() ? (int) $value : null,
                'phone' => static::cleanText(preg_replace('/[^0-9+() -]/', '', (string) (is_scalar($value) ? $value : '')), 24),
                'jobs' => array_slice(array_map(fn ($j) => [
                    'title' => static::cleanText($j['title'] ?? null, 80),
                    'kind' => static::cleanText($j['kind'] ?? null, 40),
                    'details' => static::cleanText($j['details'] ?? null, 600),
                ], $items), 0, $field['max']),
                'pairs' => array_slice(array_map(fn ($pair) => [
                    'before' => static::cleanImagePath($pair['before'] ?? null, $shop),
                    'after' => static::cleanImagePath($pair['after'] ?? null, $shop),
                    'caption' => static::cleanText($pair['caption'] ?? null, 120),
                ], $items), 0, $field['max']),
            };
        }

        return $clean;
    }

    /** Featured services: only this shop's, each once. */
    private static function cleanOffers(array $items, Shop $shop, int $max): array
    {
        if (! $items) {
            return [];
        }

        $ids = $shop->services()->pluck('id')->all();
        $seen = [];
        $clean = [];
        foreach ($items as $item) {
            $id = (int) ($item['service'] ?? 0);
            if (! in_array($id, $ids, true) || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $clean[] = ['service' => $id, 'badge' => static::cleanText($item['badge'] ?? null, 24)];
        }

        return array_slice($clean, 0, $max);
    }

    /** Per-section choices shared by every type: background and header-menu entry. */
    private static function cleanOptions(string $type, array $raw): array
    {
        $backgrounds = self::SECTIONS[$type]['backgrounds'];
        $background = $raw['background'] ?? 'auto';
        $menu = $raw['menu'] ?? null;

        return [
            'background' => in_array($background, $backgrounds, true) ? $background : 'auto',
            'menu' => is_bool($menu) ? $menu : null,
            'menu_label' => static::cleanText($raw['menu_label'] ?? null, 24),
        ];
    }

    /** A typed link as a safe web address ("shop.com/vouchers" gets https://), or null. */
    public static function webLink(mixed $value): ?string
    {
        $url = static::cleanText($value, 255);
        if ($url !== '' && ! preg_match('#^https?://#i', $url) && preg_match('#^[a-z0-9-]+(\.[a-z0-9-]+)+(/|$)#i', $url)) {
            $url = 'https://'.$url;   // "shop.com/vouchers" typed without https://
        }

        return filter_var($url, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $url) ? $url : null;
    }

    private static function cleanText(mixed $value, int $max): string
    {
        return is_scalar($value) ? Str::limit(trim((string) $value), $max, '') : '';
    }

    private static function cleanFont(mixed $key): string
    {
        return is_string($key) && isset(self::FONTS[$key]) ? $key : '';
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
