<?php

use App\Models\Booking;
use App\Models\Review;
use App\Models\Shop;
use App\Notifications\NewReviewForShop;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/**
 * Rating a visit. Reached only from the booking's private link (the review request email), so
 * every review is from someone who really booked. One review per booking; it can be changed for
 * a couple of weeks.
 */
new class extends Component {
    #[Locked]
    public Booking $booking;

    public int $rating = 0;

    public string $comment = '';

    public bool $saved = false;

    public function mount(Booking $booking): void
    {
        // On a shop's subdomain, only that shop's bookings.
        if ($slug = request()->route('shop')) {
            abort_unless(($slug instanceof Shop ? $slug->slug : $slug) === $booking->shop->slug, 404);
        }

        $this->booking = $booking->load('shop', 'service', 'extras', 'staff', 'customer', 'review');

        if ($review = $this->booking->review) {
            $this->rating = $review->rating;
            $this->comment = (string) $review->comment;
        }

        // The star they tapped in the email.
        $picked = (int) request()->query('rating');
        if ($picked >= 1 && $picked <= 5 && (! $review || $review->isEditable())) {
            $this->rating = $picked;
        }
    }

    public function rendering($view): void
    {
        $shop = $this->booking->shop;

        $view->layout('components.layouts.shop', ['shop' => $shop, 'site' => $shop->site(), 'preview' => false])
            ->title('Review your visit – '.$shop->name);
    }

    public function save(): void
    {
        $booking = $this->booking;
        $existing = $booking->review()->first();

        abort_unless($booking->canBeReviewed() || ($existing && $existing->isEditable()), 403);
        abort_if($existing && ! $existing->isEditable(), 403);

        $this->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ], ['rating.min' => 'Choose a star rating.']);

        $key = 'review:'.$booking->id;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('comment', 'Too many changes. Please try again later.');

            return;
        }
        RateLimiter::hit($key, 3600);

        $review = Review::updateOrCreate(['booking_id' => $booking->id], [
            'shop_id' => $booking->shop_id,
            'customer_id' => $booking->customer_id,
            'staff_id' => $booking->staff_id,
            'rating' => $this->rating,
            'comment' => trim($this->comment) ?: null,
            'reviewer_name' => Review::displayName($booking->customer->name),
        ]);

        // Tell the shop about a new review (not every edit).
        if ($review->wasRecentlyCreated) {
            $email = $booking->shop->email ?: $booking->shop->owner?->email;
            if ($email) {
                Notification::route('mail', $email)->notify(new NewReviewForShop($review));
            }
            \App\Support\Alerts::forShop($booking->shop, "New {$review->rating}-star review from {$review->reviewer_name}",
                $review->comment ? \Illuminate\Support\Str::limit($review->comment, 160) : null, route('dashboard.reviews'), 'star', $booking->staff);
        }

        $this->booking->setRelation('review', $review);
        $this->saved = true;
    }
}; ?>

@php
    $shop = $booking->shop;
    $review = $booking->review;
    $locked = $review && ! $review->isEditable();
    $open = $booking->canBeReviewed() || ($review && ! $locked);
    $labels = [1 => 'Poor', 2 => 'Not great', 3 => 'OK', 4 => 'Good', 5 => 'Excellent'];
@endphp

<div class="mx-auto max-w-xl px-4 py-12 sm:py-16">
    <div class="rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-6 shadow-sm sm:p-8">
        @if ($saved)
            <div class="text-center">
                <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-(--brand) text-(--brand-fg)"><flux:icon.check class="size-7" /></div>
                <h1 class="site-heading mt-4 text-2xl font-bold">Thank you!</h1>
                <p class="mt-2 text-(--site-muted)">Your review has been shared with {{ $shop->name }}{{ $rating >= 4 ? ', and will help other people find them' : '' }}.</p>
                <a href="{{ $shop->bookingUrl() }}#services" class="mt-6 inline-flex items-center justify-center rounded-(--site-radius) bg-(--brand) px-5 py-3 text-sm font-semibold text-(--brand-fg) hover:opacity-90">Book your next visit</a>
            </div>
        @elseif (! $open)
            <div class="text-center">
                <h1 class="site-heading text-2xl font-bold">This visit can't be reviewed</h1>
                <p class="mt-2 text-(--site-muted)">
                    {{ $locked ? 'Your review is in, and it can no longer be changed.' : 'Reviews are for appointments that have happened, up to '.Review::OPEN_DAYS.' days afterwards.' }}
                </p>
                <a href="{{ $shop->bookingUrl() }}" class="mt-6 inline-block text-sm font-medium underline">Go to {{ $shop->name }}</a>
            </div>
        @else
            <div class="text-center">
                <h1 class="site-heading text-2xl font-bold">How was your visit?</h1>
                <p class="mt-1 text-(--site-muted)">{{ $booking->serviceSummary() }} with {{ $booking->staff->name }}, {{ $booking->localStart()->format('j F') }}</p>
            </div>

            <form wire:submit="save" class="mt-8 space-y-6" x-data="{ hover: 0, rating: @js($rating), labels: @js($labels) }">
                <div class="text-center">
                    {{-- Picked in the browser; sent with the form. --}}
                    <div class="inline-flex gap-1" role="radiogroup" aria-label="Your rating" x-on:mouseleave="hover = 0">
                        @foreach ($labels as $n => $label)
                            <button type="button" role="radio" aria-label="{{ $n }} star{{ $n > 1 ? 's' : '' }}: {{ $label }}"
                                x-bind:aria-checked="rating === {{ $n }}" x-on:click="rating = {{ $n }}; $wire.rating = {{ $n }}" x-on:mouseenter="hover = {{ $n }}"
                                class="p-1 transition hover:scale-110">
                                <svg viewBox="0 0 24 24" class="size-10" aria-hidden="true" style="color: {{ $rating >= $n ? '#fbbf24' : 'var(--site-border)' }}"
                                    x-bind:style="{ color: (hover || rating) >= {{ $n }} ? '#fbbf24' : 'var(--site-border)' }">
                                    <path fill="currentColor" d="M12 2.5l2.9 6.1 6.6.8-4.9 4.5 1.3 6.6L12 17.2l-5.9 3.3 1.3-6.6-4.9-4.5 6.6-.8z" />
                                </svg>
                            </button>
                        @endforeach
                    </div>
                    <div class="mt-1 h-5 text-sm font-medium text-(--site-muted)" x-text="labels[hover || rating] ?? ''">{{ $labels[$rating] ?? '' }}</div>
                    <flux:error name="rating" />
                </div>

                <flux:textarea wire:model="comment" rows="4" label="Tell others about it (optional)"
                    :placeholder="'What did you like? Would you recommend '.$booking->staff->name.'?'" />

                <p class="text-xs text-(--site-muted)">
                    Shown on the {{ $shop->name }} website as “{{ Review::displayName($booking->customer->name) }}”, marked as a verified visit. {{ $shop->name }} can reply.
                    @if ($review) You can change your review until {{ $review->created_at->addDays(Review::EDITABLE_DAYS)->format('j F') }}. @endif
                </p>

                <button type="submit" class="w-full rounded-(--site-radius) bg-(--brand) px-4 py-3 text-sm font-semibold text-(--brand-fg) transition hover:opacity-90 disabled:opacity-60" wire:loading.attr="disabled" wire:target="save">
                    {{ $review ? 'Update review' : 'Post review' }}
                </button>
            </form>
        @endif
    </div>
</div>
