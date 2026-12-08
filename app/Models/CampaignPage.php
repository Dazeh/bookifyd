<?php

namespace App\Models;

use App\Support\MainSite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A landing page for businesses in one town or region, at /in/{slug}, made in Admin → Campaign pages.
 * Businesses that sign up within COOKIE_DAYS of visiting one are counted against it (shops.campaign_page_id).
 */
class CampaignPage extends Model
{
    public const COOKIE = 'campaign';

    public const COOKIE_DAYS = 30;

    protected $fillable = ['slug', 'area', 'headline', 'intro', 'body', 'seo_title', 'seo_description', 'is_published'];

    protected $casts = ['is_published' => 'boolean', 'views' => 'integer'];

    /** The sitemap is cached for an hour; publishing, unpublishing or deleting a page updates it straight away. */
    protected static function booted(): void
    {
        static::saved(fn () => \Illuminate\Support\Facades\Cache::forget('sitemap'));
        static::deleted(fn () => \Illuminate\Support\Facades\Cache::forget('sitemap'));
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    public function shops(): HasMany
    {
        return $this->hasMany(Shop::class);
    }

    public function url(array $query = []): string
    {
        return MainSite::route('campaign', [$this->slug] + $query);
    }

    public function title(): string
    {
        return $this->seo_title ?: "Online booking for barbers and salons in {$this->area} · ".config('app.name');
    }

    public function description(): string
    {
        return $this->seo_description
            ?: "Online booking for barbers, hair and nail salons and beauty studios in {$this->area}. Your own booking website, reminders and card deposits, priced in pounds. Try ".config('app.name').' free.';
    }

    /** The admin's extra text, as paragraphs. A line starting "## " is a subheading. */
    public function bodyBlocks(): array
    {
        return collect(preg_split("/\n\s*\n/", trim((string) $this->body)))
            ->map(fn ($block) => trim($block))
            ->filter()
            ->map(fn ($block) => str_starts_with($block, '## ')
                ? ['heading', trim(substr($block, 3))]
                : ['text', $block])
            ->values()->all();
    }

    /** Ready-made drafts for Northern Ireland, so there's something to start from. */
    public static function northernIrelandStarters(): array
    {
        $towns = [
            'northern-ireland' => 'Northern Ireland', 'belfast' => 'Belfast', 'derry' => 'Derry~Londonderry',
            'lisburn' => 'Lisburn', 'newry' => 'Newry', 'bangor' => 'Bangor', 'armagh' => 'Armagh',
            'craigavon' => 'Craigavon', 'ballymena' => 'Ballymena', 'coleraine' => 'Coleraine',
            'newtownards' => 'Newtownards', 'enniskillen' => 'Enniskillen', 'omagh' => 'Omagh',
            'antrim' => 'Antrim', 'dungannon' => 'Dungannon', 'cookstown' => 'Cookstown',
            'magherafelt' => 'Magherafelt', 'portadown' => 'Portadown', 'lurgan' => 'Lurgan',
            'banbridge' => 'Banbridge', 'newtownabbey' => 'Newtownabbey', 'carrickfergus' => 'Carrickfergus',
            'larne' => 'Larne', 'ballymoney' => 'Ballymoney', 'limavady' => 'Limavady',
            'strabane' => 'Strabane', 'downpatrick' => 'Downpatrick', 'holywood' => 'Holywood',
            'portrush' => 'Portrush',
        ];

        return collect($towns)->map(fn ($area, $slug) => [
            'slug' => $slug,
            'area' => $area,
            'headline' => $slug === 'northern-ireland'
                ? 'Online booking for salons and barbers across Northern Ireland'
                : "Online booking for salons and barbers in $area",
            'intro' => $slug === 'northern-ireland'
                ? 'From Belfast to Enniskillen, let clients book themselves in day or night. Your own booking website, a diary for your team and card deposits that stop no-shows, all priced in pounds.'
                : "Let clients in $area book themselves in, day or night. Your own booking website, a diary for your whole team and card deposits that stop no-shows, all priced in pounds.",
        ])->values()->all();
    }
}
