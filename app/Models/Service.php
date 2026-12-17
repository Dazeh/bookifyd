<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

class Service extends Model
{
    use HasFactory;

    protected $guarded = ['id', 'shop_id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'price_from' => 'boolean',
            'price_tbc' => 'boolean',
            'is_add_on_only' => 'boolean',
            'photos' => 'array',
            'included' => 'array',
            'faq' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Deleting a service takes its example photos with it.
        static::deleted(fn (Service $service) => $service->photos && Storage::disk('public')->delete($service->photos));
    }

    /** Most example photos a service can have. */
    public const MAX_PHOTOS = 8;

    /** Folder a shop's service photos are stored in, on the public disk. */
    public static function photoFolder(int $shopId): string
    {
        return 'services/'.$shopId;
    }

    /** Public URLs of the example photos, in order. */
    public function photoUrls(): array
    {
        return array_map(fn ($path) => Storage::disk('public')->url($path), $this->photos ?? []);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class);
    }

    /** Extras suggested when this service is booked, in the shop's order. */
    public function addOns(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'service_add_ons', 'service_id', 'add_on_id')
            ->withPivot('sort_order')->orderByPivot('sort_order');
    }

    /** Services clients can book on their own (not "add-on only"). */
    public function scopeBookableAlone($query)
    {
        return $query->where('is_add_on_only', false);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** "£25", "from £25", or "Price TBC" for services priced when the client gets in touch. */
    public function formattedPrice(): string
    {
        if ($this->price_tbc) {
            return 'Price TBC';
        }

        return ($this->price_from ? 'from ' : '').$this->shop->formatMoney($this->price);
    }

    /** As an extra on top of a service: "+£10", "+from £10" or "Price TBC". */
    public function formattedExtraPrice(): string
    {
        return $this->price_tbc ? 'Price TBC' : '+'.$this->formattedPrice();
    }

    public function formattedDuration(): string
    {
        $h = intdiv($this->duration_minutes, 60);
        $m = $this->duration_minutes % 60;

        return trim(($h ? $h.'h ' : '').($m ? $m.'min' : ''));
    }

    /**
     * The service's part of its booking link ("skin-fade" in /book/skin-fade), from its name.
     * If another service in the shop has the same name, its id is added to tell them apart.
     */
    public function urlSlug(): string
    {
        $base = \Illuminate\Support\Str::slug($this->name) ?: 'service';
        $clash = static::where('shop_id', $this->shop_id)->whereKeyNot($this->id)->pluck('name')
            ->contains(fn ($name) => \Illuminate\Support\Str::slug($name) === $base);

        return $clash ? "$base-{$this->id}" : $base;
    }

    /** "What's included" lines for its page, without blanks. */
    public function includedItems(): array
    {
        return array_values(array_filter(array_map('trim', (array) $this->included), 'strlen'));
    }

    /** Questions and answers for its page: [['question' => …, 'answer' => …], …], complete ones only. */
    public function faqItems(): array
    {
        return array_values(array_filter((array) $this->faq, fn ($f) => filled($f['question'] ?? null) && filled($f['answer'] ?? null)));
    }
}
