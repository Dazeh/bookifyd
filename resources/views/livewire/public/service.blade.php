<?php

use App\Models\Review;
use App\Models\Service;
use App\Models\Shop;
use App\Services\AvailabilityService;
use App\Support\ShopPageAccess;
use App\Support\StructuredData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/**
 * A service's own page on the shop's website (/services/skin-fade): photos, price, what's included,
 * who does it, its reviews and questions. Every button leads into the usual booking steps.
 */
new class extends Component {
    #[Locked]
    public Shop $shop;

    #[Locked]
    public Service $service;

    public function mount(Shop $shop, string $serviceSlug): void
    {
        ShopPageAccess::check($shop);
        $this->shop = $shop;
        $this->service = $shop->serviceForSlug($serviceSlug) ?? abort(404);
    }

    public function rendering($view): void
    {
        $shop = $this->shop;
        $service = $this->service;

        $view->layout('components.layouts.shop', [
            'shop' => $shop,
            'site' => $shop->site(),
            'preview' => false,
            'indexed' => true,
            'canonical' => $shop->servicePageUrl($service),
            'description' => $service->description ?: ($service->details ?: null),
            'structured' => array_values(array_filter([
                StructuredData::service($shop, $service),
                $service->faqItems() ? StructuredData::faq(collect($service->faqItems())->pluck('answer', 'question')->all()) : null,
            ])),
        ])->title($service->name.($shop->city ? ' in '.$shop->city : '').' · '.$service->formattedPrice().' · '.$shop->name);
    }

    /**
     * The next few free times (anyone), and each person's soonest, in the next fortnight.
     * Worked out at most every five minutes, as it checks day by day.
     *
     * @return array{times: array<int, array{date: string, time: string}>, staff: array<int, int>}
     */
    #[Computed]
    public function availability(): array
    {
        return Cache::remember("service-page:{$this->service->id}", now()->addMinutes(5), function () {
            $availability = app(AvailabilityService::class);
            $today = CarbonImmutable::now($this->shop->timezone)->startOfDay();
            $times = [];
            $staff = [];

            for ($i = 0; $i < min(14, $this->shop->max_advance_days + 1); $i++) {
                $day = $today->addDays($i);
                foreach ($availability->slots($this->shop, $this->service, $day) as $time => $staffIds) {
                    if (count($times) < 6) {
                        $times[] = ['date' => $day->format('Y-m-d'), 'time' => $time];
                    }
                    foreach ($staffIds as $id) {
                        $staff[$id] ??= $day->setTimeFromTimeString($time)->getTimestamp();
                    }
                }
                if (count($times) >= 6 && $i >= 6) {
                    break;
                }
            }

            return ['times' => $times, 'staff' => $staff];
        });
    }

    /** "Today", "Tomorrow" or "Thu 9 Jan", with the time: for the time buttons and team list. */
    public function dayLabel(string $date): string
    {
        $day = CarbonImmutable::parse($date, $this->shop->timezone);
        $today = CarbonImmutable::now($this->shop->timezone)->startOfDay();

        return match (true) {
            $day->isSameDay($today) => 'Today',
            $day->isSameDay($today->addDay()) => 'Tomorrow',
            default => $day->format('D j M'),
        };
    }

    /** "today, 14:30", "tomorrow, 09:00" or "Thu 9 Jan, 11:15". */
    public function nextLabel(string $date, string $time): string
    {
        $label = $this->dayLabel($date);

        return (in_array($label, ['Today', 'Tomorrow'], true) ? lcfirst($label) : $label).', '.$time;
    }

    #[Computed]
    public function team()
    {
        return app(AvailabilityService::class)->eligibleStaff($this->shop, $this->service);
    }

    /** Reviews from clients who booked this service. */
    #[Computed]
    public function reviews()
    {
        return $this->reviewsQuery()->whereNotNull('comment')->with('staff:id,name')->latest()->limit(6)->get();
    }

    #[Computed]
    public function rating(): array
    {
        $row = $this->reviewsQuery()->selectRaw('count(*) as c, avg(rating) as a')->first();

        return ['count' => (int) $row->c, 'average' => round((float) $row->a, 1)];
    }

    private function reviewsQuery()
    {
        return Review::where('shop_id', $this->shop->id)->visible()
            ->whereHas('booking', fn ($q) => $q->where('service_id', $this->service->id));
    }

    /** More from the same category (or the menu, if it has none). */
    #[Computed]
    public function others()
    {
        return $this->shop->services()->active()->bookableAlone()->whereKeyNot($this->service->id)
            ->when($this->service->service_category_id, fn ($q, $id) => $q->where('service_category_id', $id))
            ->orderBy('sort_order')->limit(3)->get();
    }

    /** Link into the booking steps for this service, optionally with a person or a time. */
    public function bookUrl(array $query = []): string
    {
        return $this->shop->serviceUrl($this->service).($query ? '?'.http_build_query($query) : '');
    }
}; ?>

@php
    $shop = $this->shop;
    $service = $this->service;
    $photos = $service->photoUrls();
    $deposit = $shop->canTakePayments() ? $shop->depositFor($service) : 0;
    $nextAny = $this->availability['times'][0] ?? null;
@endphp

<div x-data="{ shot: null }" x-on:keydown.escape.window="shot = null">
    <div class="mx-auto max-w-6xl px-4 pb-20 pt-6">
        <nav aria-label="Breadcrumb" class="flex flex-wrap gap-2 text-sm text-(--site-muted)">
            <a href="{{ $shop->bookingUrl() }}" class="hover:text-(--site-text)">Home</a><span aria-hidden="true">/</span>
            <a href="{{ $shop->bookingUrl() }}#services" class="hover:text-(--site-text)">Services</a><span aria-hidden="true">/</span>
            <span class="text-(--site-text)">{{ $service->name }}</span>
        </nav>

        <div @class(['mt-6 grid items-start gap-10', 'lg:grid-cols-2' => $photos])>
            @if ($photos)
                <div class="space-y-3">
                    <button type="button" x-on:click="shot = @js($photos[0])" class="block w-full overflow-hidden rounded-(--site-radius)" aria-label="See the photo full size">
                        <img src="{{ $photos[0] }}" alt="{{ $service->name }}" class="aspect-[4/3] w-full object-cover" />
                    </button>
                    @if (count($photos) > 1)
                        <div class="grid grid-cols-4 gap-3">
                            @foreach (array_slice($photos, 1, 4) as $n => $url)
                                <button type="button" x-on:click="shot = @js($url)" class="overflow-hidden rounded-[calc(var(--site-radius)/1.5)]" aria-label="See photo {{ $n + 2 }} full size">
                                    <img src="{{ $url }}" alt="" loading="lazy" class="aspect-square w-full object-cover transition duration-300 hover:scale-105" />
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif

            <div @class(['flex flex-col gap-5', 'mx-auto max-w-2xl' => ! $photos])>
                @if ($service->category)
                    <p class="text-sm font-semibold uppercase tracking-widest text-(--site-muted)">{{ $service->category->name }}</p>
                @endif
                <h1 class="site-heading text-4xl font-bold sm:text-5xl">{{ $service->name }}</h1>
                <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-(--site-muted)">
                    <span class="text-2xl font-bold text-(--site-text)">{{ $service->formattedPrice() }}</span>
                    <span class="flex items-center gap-1.5"><flux:icon.clock variant="mini" /> {{ $service->formattedDuration() }}</span>
                    @if ($this->rating['count'] > 0)
                        <span class="flex items-center gap-1.5"><x-stars :rating="$this->rating['average']" /> {{ number_format($this->rating['average'], 1) }} · {{ $this->rating['count'] }} {{ Str::plural('review', $this->rating['count']) }}</span>
                    @endif
                </div>
                @if ($service->details || $service->description)
                    <div class="space-y-3 text-lg leading-relaxed">
                        @foreach (preg_split('/\n\s*\n/', trim($service->details ?: $service->description)) as $paragraph)
                            <p class="whitespace-pre-line">{{ $paragraph }}</p>
                        @endforeach
                    </div>
                @endif

                <div class="rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-5">
                    @if ($this->availability['times'])
                        <p class="font-semibold">Next free times</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach ($this->availability['times'] as $slot)
                                <a href="{{ $this->bookUrl(['date' => $slot['date'], 'time' => $slot['time']]) }}" rel="nofollow"
                                    class="rounded-[calc(var(--site-radius)/1.5)] border border-(--site-border) px-3 py-2 text-center leading-tight transition hover:border-(--btn)">
                                    <span class="block text-xs text-(--site-muted)">{{ $this->dayLabel($slot['date']) }}</span>
                                    <span class="font-semibold">{{ $slot['time'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                    <a href="{{ $this->bookUrl() }}" @class(['block rounded-(--site-radius) bg-(--btn) px-4 py-3 text-center font-semibold text-(--btn-fg) hover:opacity-90', 'mt-4' => $this->availability['times']])>Book now</a>
                    @if ($deposit > 0 || $shop->cancellation_notice_hours)
                        <p class="mt-3 text-center text-sm text-(--site-muted)">
                            {{ ucfirst(collect([
                                $deposit > 0 ? $shop->formatMoney($deposit).' deposit to book' : null,
                                $shop->cancellation_notice_hours ? 'free to cancel up to '.$shop->cancellation_notice_hours.' '.Str::plural('hour', $shop->cancellation_notice_hours).' before' : null,
                            ])->filter()->implode(' · ')) }}
                        </p>
                    @endif
                </div>
            </div>
        </div>

        @if ($service->includedItems() || $this->team->isNotEmpty())
            <div class="mt-16 grid gap-12 lg:grid-cols-2">
                @if ($service->includedItems())
                    <section>
                        <h2 class="site-heading text-2xl font-bold">What's included</h2>
                        <ul class="mt-5 space-y-3 text-lg">
                            @foreach ($service->includedItems() as $line)
                                <li class="flex gap-3"><flux:icon.check class="mt-1 size-5 shrink-0 text-(--brand)" /> {{ $line }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif
                @if ($this->team->isNotEmpty())
                    <section>
                        <h2 class="site-heading text-2xl font-bold">Who does it</h2>
                        <div class="mt-5 space-y-3">
                            @foreach ($this->team as $member)
                                @php($next = ($ts = $this->availability['staff'][$member->id] ?? null) ? \Carbon\CarbonImmutable::createFromTimestamp($ts, $shop->timezone) : null)
                                <div wire:key="staff-{{ $member->id }}" class="flex items-center gap-4 rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-3">
                                    @if ($avatar = $member->avatarUrl())
                                        <img src="{{ $avatar }}" alt="" class="size-12 shrink-0 rounded-full object-cover" />
                                    @else
                                        <span class="flex size-12 shrink-0 items-center justify-center rounded-full font-semibold text-white" style="background: {{ $member->color }}">{{ $member->initials() }}</span>
                                    @endif
                                    <div class="min-w-0 flex-1">
                                        <p class="font-semibold">{{ $member->name }}</p>
                                        <p class="text-sm text-(--site-muted)">
                                            @if ($next)
                                                Next free: {{ $this->nextLabel($next->format('Y-m-d'), $next->format('H:i')) }}
                                            @else
                                                {{ $member->title ?: 'No free times in the next two weeks' }}
                                            @endif
                                        </p>
                                    </div>
                                    @if ($shop->allow_staff_selection && $this->team->count() > 1)
                                        <a href="{{ $this->bookUrl(['staff' => $member->id]) }}" rel="nofollow" class="shrink-0 rounded-(--site-radius) border border-(--site-border) px-3 py-2 text-sm font-semibold hover:border-(--btn)">Book with {{ Str::before($member->name, ' ') }}</a>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif
            </div>
        @endif

        @if ($this->reviews->isNotEmpty())
            <section class="mt-16">
                <h2 class="site-heading text-2xl font-bold">What clients say</h2>
                <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($this->reviews as $review)
                        <figure wire:key="review-{{ $review->id }}" class="flex flex-col gap-3 rounded-(--site-radius) bg-(--site-alt) p-5">
                            <x-stars :rating="$review->rating" />
                            <blockquote class="flex-1 leading-relaxed">{{ $review->comment }}</blockquote>
                            <figcaption class="text-sm text-(--site-muted)">{{ $review->reviewer_name }}{{ $review->staff ? ' · with '.$review->staff->name : '' }} · {{ $review->created_at->format('M Y') }}</figcaption>
                        </figure>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($service->faqItems())
            <section class="mt-16 max-w-3xl">
                <h2 class="site-heading text-2xl font-bold">Questions</h2>
                <div class="mt-3 divide-y divide-(--site-border)">
                    @foreach ($service->faqItems() as $item)
                        <details class="group py-4">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-lg font-semibold">
                                {{ $item['question'] }}
                                <flux:icon.chevron-down class="size-5 shrink-0 text-(--site-muted) transition group-open:rotate-180" />
                            </summary>
                            <p class="mt-3 whitespace-pre-line leading-relaxed text-(--site-muted)">{{ $item['answer'] }}</p>
                        </details>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($this->others->isNotEmpty())
            <section class="mt-16">
                <h2 class="site-heading text-2xl font-bold">{{ $service->category ? 'More '.Str::lower($service->category->name) : 'More services' }}</h2>
                <div class="mt-5 grid gap-4 sm:grid-cols-3">
                    @foreach ($this->others as $other)
                        <a href="{{ $shop->servicePageUrl($other) }}" wire:key="other-{{ $other->id }}" class="flex flex-col gap-1 rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-5 transition hover:border-(--btn)">
                            <span class="font-semibold">{{ $other->name }}</span>
                            <span class="text-sm text-(--site-muted)">{{ $other->formattedPrice() }} · {{ $other->formattedDuration() }}</span>
                            <span class="mt-2 text-sm font-semibold">See details →</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
    </div>

    {{-- On phones the price and the book button stay in reach. --}}
    <div class="sticky bottom-0 z-20 flex items-center gap-4 border-t border-(--site-border) bg-(--site-bg) px-4 py-3 sm:hidden">
        <div class="min-w-0 flex-1">
            <p class="font-bold">{{ $service->formattedPrice() }} · {{ $service->formattedDuration() }}</p>
            @if ($nextAny)
                <p class="truncate text-sm text-(--site-muted)">Next free: {{ $this->nextLabel($nextAny['date'], $nextAny['time']) }}</p>
            @endif
        </div>
        <a href="{{ $this->bookUrl() }}" class="shrink-0 rounded-(--site-radius) bg-(--btn) px-5 py-3 font-semibold text-(--btn-fg) hover:opacity-90">Book now</a>
    </div>

    <template x-teleport="body">
        <div x-show="shot" x-cloak x-transition.opacity x-on:click="shot = null" class="fixed inset-0 z-50 flex items-center justify-center bg-black/90 p-4">
            <img x-bind:src="shot" alt="{{ $service->name }}" class="max-h-[85vh] max-w-full rounded-lg object-contain" />
        </div>
    </template>
</div>
