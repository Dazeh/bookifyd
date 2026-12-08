<?php

use App\Models\Review;
use App\Support\CurrentShop;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Title('Reviews')] class extends Component {
    use WithPagination;

    /** The review being replied to, and the reply. */
    public ?int $replyingTo = null;

    public string $reply = '';

    private function review(int $id): Review
    {
        return Review::where('shop_id', CurrentShop::getOrFail()->id)->findOrFail($id);
    }

    public function startReply(int $id): void
    {
        $this->replyingTo = $id;
        $this->reply = (string) $this->review($id)->reply;
        $this->resetErrorBag();
    }

    public function saveReply(): void
    {
        $review = $this->review($this->replyingTo ?? 0);
        $this->validate(['reply' => ['nullable', 'string', 'max:1000']]);

        $review->update(['reply' => trim($this->reply) ?: null, 'replied_at' => trim($this->reply) ? now() : null]);
        $this->replyingTo = null;
        Flux::toast(variant: 'success', text: trim($this->reply) ? 'Reply posted.' : 'Reply removed.');
    }

    public function toggleHidden(int $id): void
    {
        $review = $this->review($id);
        $review->update($review->hidden_at ? ['hidden_at' => null] : ['hidden_at' => now(), 'featured_at' => null]);
        Flux::toast(text: $review->hidden_at ? 'Hidden from your website. It still counts towards your rating.' : 'Shown on your website again.');
    }

    /** Pick a review for the website. Once any are picked, only picked ones show there. */
    public function toggleFeatured(int $id): void
    {
        $review = $this->review($id);

        if (! $review->featured_at) {
            if (! $review->comment) {
                Flux::toast(variant: 'danger', text: 'Only reviews with a comment can show on your website.');

                return;
            }
            if (Review::where('shop_id', $review->shop_id)->whereNotNull('featured_at')->count() >= Review::MAX_FEATURED) {
                Flux::toast(variant: 'danger', text: 'You can feature up to '.Review::MAX_FEATURED.'. Stop featuring one first.');

                return;
            }
        }

        $review->update(['featured_at' => $review->featured_at ? null : now(), 'hidden_at' => null]);
        Flux::toast(variant: 'success', text: $review->featured_at ? 'Featured on your website.' : 'No longer featured.');
    }

    public function with(): array
    {
        $shop = CurrentShop::getOrFail();
        $spread = $shop->reviews()->toBase()->selectRaw('rating, count(*) as total')->groupBy('rating')->pluck('total', 'rating');

        return [
            'shop' => $shop,
            'rating' => $shop->rating(),
            'spread' => $spread,
            'reviews' => $shop->reviews()->with('customer', 'staff', 'booking.service')->latest()->paginate(20),
            'featuredCount' => $shop->reviews()->whereNotNull('featured_at')->count(),
        ];
    }
}; ?>

<div class="max-w-4xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Reviews</flux:heading>
            <flux:subheading>From clients after their visit. Only people who booked can leave one, so every review is real.</flux:subheading>
        </div>
        @if ($rating['count'] > 0)
            <flux:button icon="arrow-top-right-on-square" :href="$shop->bookingUrl().'#reviews'" target="_blank">See them on your website</flux:button>
        @endif
    </div>

    @unless ($shop->review_requests)
        <flux:callout icon="information-circle" variant="warning" heading="Review requests are switched off">
            <flux:callout.text>Clients aren't being asked for reviews after their visit. <flux:link :href="route('dashboard.settings').'#follow-ups'" wire:navigate>Switch them on in Settings</flux:link>.</flux:callout.text>
        </flux:callout>
    @endunless

    @if ($rating['count'] > 0)
        <div class="grid gap-6 rounded-xl border border-zinc-200 p-5 sm:grid-cols-[auto_1fr] dark:border-zinc-700">
            <div class="text-center sm:pr-6">
                <div class="text-5xl font-semibold tabular-nums">{{ number_format($rating['average'], 1) }}</div>
                <x-stars :rating="$rating['average']" class="mt-1 justify-center" />
                <div class="mt-1 text-sm text-zinc-500">{{ $rating['count'] }} {{ Str::plural('review', $rating['count']) }}</div>
            </div>
            <div class="space-y-1.5 self-center">
                @foreach ([5, 4, 3, 2, 1] as $n)
                    @php($count = (int) ($spread[$n] ?? 0))
                    <div class="flex items-center gap-3 text-sm">
                        <span class="w-3 tabular-nums text-zinc-500">{{ $n }}</span>
                        <div class="h-2 flex-1 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                            <div class="h-full rounded-full bg-amber-400" style="width: {{ $rating['count'] ? round($count / $rating['count'] * 100) : 0 }}%"></div>
                        </div>
                        <span class="w-8 text-right tabular-nums text-zinc-500">{{ $count }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <flux:callout icon="star" :variant="$featuredCount ? 'success' : 'secondary'">
        <flux:callout.text>
            @if ($featuredCount)
                Your website shows the {{ $featuredCount }} {{ Str::plural('review', $featuredCount) }} you've featured. Stop featuring them all to show the latest instead.
            @else
                Your website shows your latest reviews. To choose which appear, use <strong>Feature on website</strong> on up to {{ \App\Models\Review::MAX_FEATURED }}.
            @endif
        </flux:callout.text>
    </flux:callout>

    <div class="space-y-4">
        @forelse ($reviews as $review)
            <div wire:key="review-{{ $review->id }}" @class(['rounded-xl border border-zinc-200 p-5 dark:border-zinc-700', 'opacity-60' => $review->hidden_at])>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <x-stars :rating="$review->rating" />
                        <div class="mt-1 text-sm">
                            @if ($review->customer)
                                <a href="{{ route('dashboard.customers.show', $review->customer) }}" class="font-medium hover:underline" wire:navigate>{{ $review->customer->name }}</a>
                            @else
                                <span class="font-medium">{{ $review->reviewer_name }}</span>
                            @endif
                            <span class="text-zinc-500">· {{ $review->booking?->service?->name }}{{ $review->staff ? ' with '.$review->staff->name : '' }} · {{ $review->created_at->setTimezone($shop->timezone)->format('j M Y') }}</span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($review->featured_at)
                            <flux:badge size="sm" color="amber" icon="star">Featured</flux:badge>
                        @elseif ($review->hidden_at)
                            <flux:badge size="sm" color="zinc">Hidden</flux:badge>
                        @endif
                        <flux:dropdown align="end">
                            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Review actions" />
                            <flux:menu>
                                <flux:menu.item icon="chat-bubble-left" wire:click="startReply({{ $review->id }})">{{ $review->reply ? 'Edit reply' : 'Reply' }}</flux:menu.item>
                                @if ($review->comment || $review->featured_at)
                                    <flux:menu.item icon="star" wire:click="toggleFeatured({{ $review->id }})">{{ $review->featured_at ? 'Stop featuring' : 'Feature on website' }}</flux:menu.item>
                                @endif
                                <flux:menu.item :icon="$review->hidden_at ? 'eye' : 'eye-slash'" wire:click="toggleHidden({{ $review->id }})">{{ $review->hidden_at ? 'Show on website' : 'Hide from website' }}</flux:menu.item>
                            </flux:menu>
                        </flux:dropdown>
                    </div>
                </div>

                @if ($review->comment)
                    <p class="mt-3 whitespace-pre-line">{{ $review->comment }}</p>
                @endif

                @if ($replyingTo === $review->id)
                    <form wire:submit="saveReply" class="mt-4 space-y-3 border-l-2 border-violet-400 pl-4">
                        <flux:textarea wire:model="reply" rows="3" label="Your reply" description="Shown under the review on your website. Leave it empty to remove your reply." autofocus />
                        <div class="flex gap-2">
                            <flux:button type="submit" size="sm" variant="primary">Post reply</flux:button>
                            <flux:button size="sm" variant="ghost" wire:click="$set('replyingTo', null)">Cancel</flux:button>
                        </div>
                    </form>
                @elseif ($review->reply)
                    <div class="mt-4 border-l-2 border-zinc-300 pl-4 text-sm dark:border-zinc-600">
                        <div class="font-medium">Your reply</div>
                        <p class="mt-1 whitespace-pre-line text-zinc-600 dark:text-zinc-300">{{ $review->reply }}</p>
                    </div>
                @endif
            </div>
        @empty
            <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700">
                <flux:icon.star class="mx-auto size-8 text-zinc-400" />
                <flux:heading class="mt-3">No reviews yet</flux:heading>
                <flux:text class="mx-auto mt-1 max-w-md">A few hours after each appointment, clients get an email asking how it went. Their reviews appear here, on your website and in {{ config('app.name') }}'s search.</flux:text>
            </div>
        @endforelse
    </div>

    {{ $reviews->links() }}
</div>
