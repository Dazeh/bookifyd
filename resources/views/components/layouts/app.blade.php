<x-layouts.app.sidebar>
    <flux:main>
        @php($billingShop = \App\Support\CurrentShop::get())
        @if ($billingShop)
            @include('partials.dashboard-topbar', ['shop' => $billingShop])
            {{-- Kept alive across pages, so it keeps checking for new notifications. --}}
            @persist('live-alerts-'.$billingShop->id)
                <livewire:dashboard.live-alerts />
            @endpersist
        @endif
        @if ($billingShop && auth()->user()->is_admin && ! auth()->user()->accessibleShops()->whereKey($billingShop->id)->exists())
            <flux:callout icon="shield-check" variant="secondary" class="mb-6">
                <flux:callout.heading>You're in {{ $billingShop->name }} as a platform admin</flux:callout.heading>
                <flux:callout.text>
                    Anything you change here is changed for the shop.
                    <flux:link :href="route('admin.shops.show', $billingShop->id)">Back to admin</flux:link>
                </flux:callout.text>
            </flux:callout>
        @endif
        @if ($billingShop?->billingState() === 'grace')
            <flux:callout icon="exclamation-triangle" variant="warning" class="mb-6">
                <flux:callout.heading>Your last payment failed</flux:callout.heading>
                <flux:callout.text>
                    Please update your card by {{ $billingShop->graceEndsAt()->format('j F') }} or your website will be paused.
                    @if ($billingShop->owner_id === auth()->id())
                        <flux:link :href="route('dashboard.billing')" wire:navigate>Update card</flux:link>
                    @else
                        Let the owner know.
                    @endif
                </flux:callout.text>
            </flux:callout>
        @endif

        @include('partials.announcements')

        {{ $slot }}

        {{-- Room for the phone tab bar (see app/sidebar). --}}
        @if ($billingShop)
            <div class="h-20 lg:hidden" aria-hidden="true"></div>
        @endif
    </flux:main>
</x-layouts.app.sidebar>
