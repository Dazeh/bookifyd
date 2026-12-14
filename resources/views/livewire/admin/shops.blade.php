<?php

use App\Models\ActivityLog;
use App\Models\Shop;
use App\Services\InsightsExport;
use App\Support\Impersonation;
use App\Support\TextMessages;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use App\Support\Presence;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.admin'), Title('Shops')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $state = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    /** The shops matching the search and filter. */
    private function query()
    {
        $term = trim($this->search);

        return Shop::with('owner')
                ->withCount([
                    'staff as barbers_count' => fn ($q) => $q->bookable(),
                    'bookings as recent_bookings_count' => fn ($q) => $q->where('created_at', '>=', now()->subDays(30)),
                ])
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('slug', 'like', "%{$term}%")
                    ->orWhere('city', 'like', "%{$term}%")
                    ->orWhereHas('owner', fn ($o) => $o->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"))))
                ->when(array_key_exists($this->state, Shop::BILLING_STATES), fn ($q) => $q->inBillingState($this->state))
                // Someone at the shop has the app open (App\Support\Presence).
                ->when($this->state === 'online', fn ($q) => $q->where(fn ($w) => $w
                    ->whereHas('owner', fn ($o) => $o->where('last_seen_at', '>', Presence::cutoff()))
                    ->orWhereHas('staff', fn ($t) => $t->where('is_active', true)->whereHas('user', fn ($u) => $u->where('last_seen_at', '>', Presence::cutoff())))))
                ->latest();
    }

    /** The shops in the list, as a spreadsheet. */
    public function export(InsightsExport $export)
    {
        $shops = $this->query()->get();
        ActivityLog::record('admin.shops_export', "Downloaded the shop list ({$shops->count()} shops)");

        $rows = [['Shop', 'Web address', 'Type', 'Town', 'Owner', 'Owner email', 'Phone', 'Status', 'Published', 'Team', 'Bookings (30 days)', 'Joined']];
        foreach ($shops as $shop) {
            $rows[] = [
                $shop->name, $shop->bookingUrl(), $shop->typeName(''), $shop->city,
                $shop->owner->name, $shop->owner->email, $shop->phone,
                Shop::BILLING_STATES[$shop->billingState()][0] ?? $shop->billingState(), $shop->is_published ? 'Yes' : 'No',
                $shop->barbers_count, $shop->recent_bookings_count, $shop->created_at->format('Y-m-d'),
            ];
        }

        return $export->download('shops-'.now()->format('Y-m-d').'.csv', $rows);
    }

    public function with(): array
    {
        $shops = $this->query()->paginate(25);

        return [
            'shops' => $shops,
            'lastSeen' => Presence::lastSeenForShops($shops->pluck('id')),
            'textsOn' => TextMessages::mode() !== 'off',
        ];
    }
}; ?>

{{-- Re-checks every minute so the online dots stay current. --}}
<div class="space-y-6" wire:poll.60s>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <flux:heading size="xl">Shops</flux:heading>
        <div class="flex gap-2">
            <flux:button size="sm" icon="arrow-down-tray" wire:click="export">Export CSV</flux:button>
            <flux:button size="sm" variant="primary" icon="plus" :href="route('shop.create')" wire:navigate>Add shop</flux:button>
        </div>
    </div>

    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
    @endif

    <div class="flex flex-wrap gap-3">
        <div class="w-full sm:w-72">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Name, web address, town or owner" />
        </div>
        <div class="w-full sm:w-56">
            <flux:select wire:model.live="state">
                <flux:select.option value="">All shops</flux:select.option>
                <flux:select.option value="online">Online now</flux:select.option>
                @foreach (\App\Models\Shop::BILLING_STATES as $value => [$label])
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                <tr>
                    <th class="px-4 py-3">Shop</th>
                    <th class="px-4 py-3">Owner</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Team</th>
                    <th class="px-4 py-3 text-right">Bookings (30 days)</th>
                    <th class="px-4 py-3">Joined</th>
                    <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($shops as $shop)
                    <tr wire:key="shop-{{ $shop->id }}">
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <a href="{{ route('admin.shops.show', $shop->id) }}" class="font-medium hover:underline" wire:navigate>{{ $shop->name }}</a>
                                <x-presence :at="$lastSeen[$shop->id] ?? null" short />
                            </div>
                            <div class="text-xs text-zinc-500">{{ $shop->slug }}{{ $shop->city ? ' · '.$shop->city : '' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            {{ $shop->owner->name }}
                            <div class="text-xs text-zinc-500">{{ $shop->owner->email }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-center gap-1">
                                <x-admin.state-badge :shop="$shop" />
                                @unless ($shop->is_published)
                                    <flux:badge size="sm" color="zinc">Unpublished</flux:badge>
                                @endunless
                                @if ($shop->is_demo)
                                    <flux:badge size="sm" color="purple">Demo</flux:badge>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $shop->barbers_count }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $shop->recent_bookings_count }}</td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $shop->created_at->format('j M Y') }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1">
                                <flux:tooltip content="View website">
                                    <flux:button size="sm" variant="ghost" icon="arrow-top-right-on-square" :href="$shop->bookingUrl()" target="_blank" aria-label="View website" />
                                </flux:tooltip>
                                <flux:tooltip content="Open their dashboard">
                                    <form method="POST" action="{{ route('shop.switch', $shop->id) }}">
                                        @csrf
                                        <flux:button size="sm" variant="ghost" type="submit" icon="arrow-right-end-on-rectangle" aria-label="Open their dashboard" />
                                    </form>
                                </flux:tooltip>
                                <flux:dropdown align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="More actions" />
                                    <flux:menu>
                                        <flux:menu.item icon="building-storefront" :href="route('admin.shops.show', $shop->id)" wire:navigate>Shop details</flux:menu.item>
                                        @if (Impersonation::canImpersonate(auth()->user(), $shop->owner))
                                            <form method="POST" action="{{ route('admin.impersonate', $shop->owner) }}">
                                                @csrf
                                                <flux:menu.item as="button" type="submit" icon="user-circle" class="w-full">Log in as owner</flux:menu.item>
                                            </form>
                                        @endif
                                        <flux:menu.item icon="user" :href="route('admin.users.show', $shop->owner)" wire:navigate>Owner's account</flux:menu.item>
                                        <flux:menu.item icon="paper-airplane" href="mailto:{{ $shop->owner->email }}">Email the owner</flux:menu.item>
                                        @if ($shop->phone)
                                            <flux:menu.item icon="phone" href="tel:{{ preg_replace('/[^\d+]/', '', $shop->phone) }}">Call {{ $shop->phone }}</flux:menu.item>
                                        @endif
                                        <flux:menu.separator />
                                        <flux:menu.item icon="envelope" :href="route('admin.emails', ['shop' => $shop->id])" wire:navigate>Emails sent</flux:menu.item>
                                        @if ($textsOn)
                                            <flux:menu.item icon="chat-bubble-left" :href="route('admin.texts', ['shop' => $shop->id])" wire:navigate>Texts sent</flux:menu.item>
                                        @endif
                                        <flux:menu.item icon="clock" :href="route('admin.activity', ['scope' => 'all', 'search' => $shop->name])" wire:navigate>Activity</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-zinc-500">No shops match.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $shops->links() }}
</div>
