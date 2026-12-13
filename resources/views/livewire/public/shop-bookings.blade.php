<?php

use App\Models\Shop;
use App\Services\BookingService;
use App\Support\MainSite;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/** The signed-in client's bookings with one shop, on that shop's website. */
new class extends Component {
    #[Locked]
    public Shop $shop;

    /** The booking being asked "are you sure?" about. */
    public ?int $confirming = null;

    public ?string $message = null;

    public function mount(Shop $shop): void
    {
        // Like the site itself: public once published, and the shop's own team can use it before then.
        abort_unless($shop->is_published || Auth::user()?->canAccessShop($shop), 404);
        $this->shop = $shop;

        if (! Auth::check()) {
            $this->redirect($shop->loginUrl());

            return;
        }

        $this->favouriteStaffId = $this->customer()?->favourite_staff_id;
    }

    public function rendering($view): void
    {
        $view->layout('components.layouts.shop', ['shop' => $this->shop, 'site' => $this->shop->site(), 'preview' => false])
            ->title('My bookings – '.$this->shop->name);
    }

    public function cancel(int $id, BookingService $bookings): void
    {
        // Only this client's own bookings with this shop.
        $booking = Auth::user()->bookings()->where('shop_id', $this->shop->id)->with('shop')->findOrFail($id);
        abort_unless($booking->canBeCancelledBy(Auth::user()), 403);

        $bookings->cancel($booking, 'customer', 'Cancelled by customer online');

        $this->confirming = null;
        $this->message = 'Your '.$booking->localStart()->format('D j M, H:i').' booking is cancelled.'
            .($booking->deposit_paid_at ? ' Your deposit will be refunded to your card within 5–10 working days.' : '');
    }

    /** Their favourite team member here: shown first, and picked for them, when they book. */
    public ?int $favouriteStaffId = null;

    /** Their client record with this shop (one per shop), if they've booked before. */
    private function customer(): ?\App\Models\Customer
    {
        return Auth::check() ? $this->shop->customers()->where('user_id', Auth::id())->first() : null;
    }

    public function saveFavourite(): void
    {
        $customer = $this->customer() ?? abort(404);
        abort_unless($this->favouriteStaffId === null || $this->shop->staff()->bookable()->whereKey($this->favouriteStaffId)->exists(), 422);

        $customer->update(['favourite_staff_id' => $this->favouriteStaffId]);
        $this->message = $this->favouriteStaffId
            ? $customer->fresh()->favouriteStaff->name.' is now your favourite. We\'ll pick them for you when you book.'
            : 'Favourite cleared.';
    }

    public function with(): array
    {
        if (! Auth::check()) {
            return ['upcoming' => collect(), 'past' => collect(), 'elsewhere' => false, 'canFavourite' => false, 'team' => collect()];
        }

        $mine = fn () => Auth::user()->bookings()->where('shop_id', $this->shop->id)->with('shop', 'service', 'extras', 'staff');
        $active = ['confirmed', 'pending_payment'];

        return [
            'upcoming' => $mine()->where('starts_at', '>=', now())->whereIn('status', $active)->orderBy('starts_at')->get(),
            'past' => $mine()->where(fn ($q) => $q->where('starts_at', '<', now())->orWhereNotIn('status', $active))->orderByDesc('starts_at')->limit(20)->get(),
            'elsewhere' => Auth::user()->bookings()->where('shop_id', '!=', $this->shop->id)->exists(),
            'canFavourite' => $this->shop->allow_staff_selection && $this->customer() !== null,
            'team' => $this->shop->staff()->bookable()->get(),
        ];
    }
}; ?>

<div class="mx-auto max-w-2xl px-4 py-12 sm:py-16">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="site-heading text-3xl font-bold">My bookings</h1>
            <p class="mt-1 text-(--site-muted)">Hi {{ auth()->user()?->name }}, here are your appointments with {{ $shop->name }}.</p>
        </div>
        <a href="{{ $shop->bookingUrl() }}#services" class="rounded-(--site-radius) bg-(--btn) px-4 py-2 text-sm font-semibold text-(--btn-fg) hover:opacity-90">Book again</a>
    </div>

    @if ($message)
        <div class="mt-6 flex items-start gap-3 rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-4 text-sm" role="status">
            <flux:icon.check-circle class="size-5 shrink-0 text-(--brand)" />
            <span class="flex-1">{{ $message }}</span>
            <button type="button" wire:click="$set('message', null)" class="text-(--site-muted) hover:text-(--site-text)" aria-label="Dismiss"><flux:icon.x-mark class="size-4" /></button>
        </div>
    @endif

    @foreach (['Upcoming' => $upcoming, 'Past & cancelled' => $past] as $heading => $bookings)
        @if ($heading === 'Upcoming' || $bookings->isNotEmpty())
            <h2 class="site-heading mt-10 mb-3 text-lg font-semibold">{{ $heading }}</h2>
            <div class="space-y-3">
                @forelse ($bookings as $booking)
                    <div wire:key="b-{{ $booking->id }}" class="rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) transition hover:border-(--brand)">
                        <a href="{{ $booking->manageUrl() }}" class="flex items-center gap-4 p-4">
                            <div class="w-14 shrink-0 text-center">
                                <div class="text-xs uppercase text-(--site-muted)">{{ $booking->localStart()->format('M') }}</div>
                                <div class="site-heading text-2xl font-bold">{{ $booking->localStart()->format('j') }}</div>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="font-medium">{{ $booking->serviceSummary() }}</div>
                                <div class="text-sm text-(--site-muted)">{{ $booking->localStart()->format('D j M Y, H:i') }} with {{ $booking->staff->name }}</div>
                            </div>
                            <flux:badge size="sm" :color="$booking->status->color()">{{ $booking->status->label() }}</flux:badge>
                        </a>

                        @if ($heading !== 'Upcoming' && $loop->index < 5)
                            <div class="flex justify-end border-t border-(--site-border) px-4 py-2.5 text-sm">
                                <a href="{{ $booking->bookAgainUrl() }}" class="font-medium text-(--site-text) hover:underline">Book this again →</a>
                            </div>
                        @endif

                        @if ($heading === 'Upcoming')
                            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-(--site-border) px-4 py-2.5 text-sm">
                                @if (! $booking->customerCanCancel())
                                    <span class="mr-auto text-(--site-muted)">
                                        Too close to cancel online.
                                        @if ($shop->phone) Call <a href="tel:{{ $shop->phone }}" class="underline">{{ $shop->phone }}</a>. @endif
                                    </span>
                                @elseif ($confirming === $booking->id)
                                    <span class="mr-auto">Cancel this booking?{{ $booking->deposit_paid_at ? ' Your deposit will be refunded.' : '' }}</span>
                                    <button type="button" wire:click="$set('confirming', null)" class="font-medium text-(--site-muted) hover:text-(--site-text)">Keep it</button>
                                    <button type="button" wire:click="cancel({{ $booking->id }})" wire:loading.attr="disabled" class="rounded-(--site-radius) bg-red-600 px-3 py-1.5 font-semibold text-white hover:bg-red-700">Yes, cancel</button>
                                @else
                                    @if ($booking->canBeMovedBy(auth()->user()))
                                        <a href="{{ $booking->manageUrl() }}" class="font-medium text-(--site-text) hover:underline">Change time</a>
                                    @endif
                                    <span class="mr-auto order-first text-(--site-muted)">Free cancellation until {{ $booking->starts_at->copy()->subHours($shop->cancellation_notice_hours)->setTimezone($shop->timezone)->format('D j M, H:i') }}</span>
                                    <button type="button" wire:click="$set('confirming', {{ $booking->id }})" class="font-medium text-(--site-muted) hover:text-red-600">Cancel booking</button>
                                @endif
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="rounded-(--site-radius) border border-dashed border-(--site-border) p-8 text-center text-(--site-muted)">
                        No upcoming appointments.
                    </div>
                @endforelse
            </div>
        @endif
    @endforeach

    @if ($shop->sellsMemberships())
        <a href="{{ $shop->membershipsUrl() }}" class="mt-10 flex items-center justify-between gap-3 rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-4 hover:border-(--brand)">
            <span><span class="font-semibold">Memberships</span><br><span class="text-sm text-(--site-muted)">Join, or manage yours.</span></span>
            <flux:icon.chevron-right class="size-5 text-(--site-muted)" />
        </a>
    @endif

    @if ($canFavourite && $team->count() > 1)
        <form wire:submit="saveFavourite" class="mt-10 rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-4">
            <label for="favourite" class="font-semibold">Your favourite {{ $shop->staffNoun() }}</label>
            <p class="text-sm text-(--site-muted)">We'll pick them for you when you book, and show them first.</p>
            <div class="mt-3 flex gap-2">
                <select id="favourite" wire:model="favouriteStaffId" class="min-w-0 flex-1 rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) px-3 py-2 text-sm">
                    <option value="">No favourite</option>
                    @foreach ($team as $member)
                        <option value="{{ $member->id }}">{{ $member->name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="rounded-(--site-radius) bg-(--btn) px-4 py-2 text-sm font-semibold text-(--btn-fg) hover:opacity-90">Save</button>
            </div>
        </form>
    @endif

    <div class="mt-10 flex flex-wrap items-center justify-between gap-4 border-t border-(--site-border) pt-6 text-sm text-(--site-muted)">
        <span>
            Booked as a guest and can't see it? Open the link in your confirmation email while logged in and it'll be added here.
            @if ($elsewhere)
                <br><a href="{{ MainSite::route('my-bookings') }}" class="font-medium text-(--site-text) hover:underline">See bookings with other businesses</a>
            @endif
        </span>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="font-medium text-(--site-text) hover:underline">Log out</button>
        </form>
    </div>
</div>
