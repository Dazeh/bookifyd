<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** A news post on a shop's website (/news/{slug}): an offer, an aftercare guide, shop news. */
class Post extends Model
{
    protected $guarded = ['id', 'shop_id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (Post $post) => $post->cover_path && Storage::disk('public')->delete($post->cover_path));
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** Live on the website: published, and not set for later. */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && $this->published_at->lte(now());
    }

    public function url(): string
    {
        return config('booking.shop_domain')
            ? route('shop.post', ['shop' => $this->shop->slug, 'postSlug' => $this->slug])
            : route('shop.post.main', ['shop' => $this->shop->slug, 'postSlug' => $this->slug]);
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    /** The line under the title in lists and in Google: the owner's, or the start of the post. */
    public function summary(int $limit = 160): string
    {
        return $this->excerpt ?: Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags(Str::markdown($this->body)))), $limit);
    }

    /**
     * The post as HTML. Written in simple Markdown (**bold**, lists, links, ## headings);
     * any HTML typed in is stripped, and links can only go to web or email addresses.
     */
    public function bodyHtml(): string
    {
        return Str::markdown($this->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    /** About how long it takes to read, in minutes. */
    public function readingMinutes(): int
    {
        return max(1, (int) round(str_word_count(strip_tags($this->body)) / 200));
    }

    /** A slug from the title that no other post of the shop has. */
    public static function uniqueSlug(int $shopId, string $title, ?int $ignoreId = null): string
    {
        $base = Str::limit(Str::slug($title), 80, '') ?: 'post';
        $slug = $base;
        for ($n = 2; static::where('shop_id', $shopId)->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }
}
