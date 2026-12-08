<?php

use App\Enums\DepositType;
use App\Models\Shop;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('Shop health')] class extends Component {
    #[Url(except: 'stuck')]
    public string $tab = 'stuck';

    public function with(): array
    {
        $base = fn () => Shop::real()->with('owner')->whereNull('suspended_at');

        $groups = [
            'unpublished' => [
                'Never published', 'Signed up more than 2 days ago and still not live.',
                $base()->where('is_published', false)->where('created_at', '<', now()->subDays(2))->latest()->take(50)->get(),
            ],
            'no-services' => [
                'No services', "Clients can't book anything.",
                $base()->whereDoesntHave('services', fn ($q) => $q->where('is_active', true))->latest()->take(50)->get(),
            ],
            'no-team' => [
                'No bookable team member', 'Nobody clients can book with.',
                $base()->whereDoesntHave('staff', fn ($q) => $q->where('is_active', true)->where('is_bookable', true))->latest()->take(50)->get(),
            ],
            'quiet' => [
                'Live but no bookings in 30 days', "They're published, but nobody has booked online lately.",
                $base()->where('is_published', true)->where('created_at', '<', now()->subDays(30))
                    ->whereDoesntHave('bookings', fn ($q) => $q->where('created_at', '>=', now()->subDays(30)))->latest()->take(50)->get(),
            ],
        ];

        return [
            'groups' => $groups,
            'stripe' => $base()->where('deposit_type', '!=', DepositType::None->value)
                ->where(fn ($q) => $q->whereNull('stripe_account_id')->orWhere('stripe_charges_enabled', false))->latest()->get(),
            'quality' => $this->tab === 'quality'
                ? Shop::real()->published()->with('owner', 'staff')->orderBy('name')->get()
                    ->map(fn ($shop) => ['shop' => $shop, 'flags' => $shop->qualityFlags()])
                    ->filter(fn ($row) => $row['flags'])->values()
                : collect(),
            'nudgesOn' => (bool) config('platform.nudges'),
        ];
    }
}; ?>

<div class="space-y-8">
    <div>
        <flux:heading size="xl">Shop health</flux:heading>
        <flux:subheading>Shops that are stuck, can't take deposits yet, or whose website is missing the basics.</flux:subheading>
    </div>

    <flux:navbar class="border-b border-zinc-200 dark:border-zinc-700">
        <flux:navbar.item wire:click="$set('tab', 'stuck')" :current="$tab === 'stuck'">Stuck shops</flux:navbar.item>
        <flux:navbar.item wire:click="$set('tab', 'stripe')" :current="$tab === 'stripe'" :badge="$stripe->count() ?: null">Card payments</flux:navbar.item>
        <flux:navbar.item wire:click="$set('tab', 'quality')" :current="$tab === 'quality'">Website quality</flux:navbar.item>
    </flux:navbar>

    @if ($tab === 'stuck')
        <flux:callout icon="envelope" variant="secondary">
            <flux:callout.text>
                Automatic "finish setting up" reminders are <strong>{{ $nudgesOn ? 'on' : 'off' }}</strong>: owners of shops that still aren't published after
                3 days get one email listing what's left.
                @if (auth()->user()->isAdminOwner())
                    <flux:link :href="route('admin.settings')" wire:navigate>Change in Settings</flux:link>
                @endif
            </flux:callout.text>
        </flux:callout>

        <div class="grid gap-8 lg:grid-cols-2">
            @foreach ($groups as $key => [$title, $hint, $shops])
                <section wire:key="group-{{ $key }}">
                    <div class="flex items-center gap-2">
                        <flux:heading size="lg">{{ $title }}</flux:heading>
                        <flux:badge size="sm">{{ $shops->count() }}{{ $shops->count() >= 50 ? '+' : '' }}</flux:badge>
                    </div>
                    <flux:text class="text-sm">{{ $hint }}</flux:text>
                    <div class="mt-3 max-h-96 divide-y divide-zinc-200 overflow-y-auto rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                        @forelse ($shops as $shop)
                            <a href="{{ route('admin.shops.show', $shop->id) }}" class="flex items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700/40" wire:navigate wire:key="{{ $key }}-{{ $shop->id }}">
                                <span class="min-w-0">
                                    <span class="font-medium">{{ $shop->name }}</span>
                                    <span class="block truncate text-xs text-zinc-500">{{ $shop->owner->email }} · joined {{ $shop->created_at->diffForHumans() }}</span>
                                </span>
                                @if ($shop->nudged_at)
                                    <flux:badge size="sm" color="zinc">Reminded {{ $shop->nudged_at->format('j M') }}</flux:badge>
                                @endif
                            </a>
                        @empty
                            <div class="px-4 py-6 text-center text-sm text-zinc-500">None.</div>
                        @endforelse
                    </div>
                </section>
            @endforeach
        </div>
    @elseif ($tab === 'stripe')
        <section>
            <flux:heading size="lg">Deposits switched on, but Stripe isn't connected</flux:heading>
            <flux:text class="text-sm">
                These shops ask for a deposit but haven't finished connecting their own Stripe account, so no deposit is taken: clients can still book,
                they just don't pay anything upfront. Nudge them to finish connecting Stripe (Settings → Payouts).
            </flux:text>
            <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @forelse ($stripe as $shop)
                    <a href="{{ route('admin.shops.show', $shop->id) }}" class="flex items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700/40" wire:navigate wire:key="stripe-{{ $shop->id }}">
                        <span>
                            <span class="font-medium">{{ $shop->name }}</span>
                            <span class="block text-xs text-zinc-500">{{ $shop->owner->email }}</span>
                        </span>
                        <flux:badge size="sm" color="amber">{{ $shop->stripe_account_id ? 'Set-up unfinished' : 'Not connected' }}</flux:badge>
                    </a>
                @empty
                    <div class="px-4 py-6 text-center text-sm text-zinc-500">Every shop that wants deposits has Stripe connected.</div>
                @endforelse
            </div>
        </section>
    @else
        <section>
            <flux:heading size="lg">Live websites missing the basics</flux:heading>
            <flux:text class="text-sm">Logos, photos, a description, an address and a map pin all help clients choose and find them.</flux:text>
            <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @forelse ($quality as $row)
                    <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm" wire:key="quality-{{ $row['shop']->id }}">
                        <span>
                            <flux:link :href="route('admin.shops.show', $row['shop']->id)" wire:navigate class="font-medium">{{ $row['shop']->name }}</flux:link>
                            <a href="{{ $row['shop']->bookingUrl() }}" target="_blank" class="ml-1 text-xs text-zinc-500 hover:underline">View ↗</a>
                        </span>
                        <span class="flex flex-wrap gap-1">
                            @foreach ($row['flags'] as $flag)
                                <flux:badge size="sm" color="amber">{{ $flag }}</flux:badge>
                            @endforeach
                        </span>
                    </div>
                @empty
                    <div class="px-4 py-6 text-center text-sm text-zinc-500">Every live website has the basics.</div>
                @endforelse
            </div>
        </section>
    @endif
</div>
