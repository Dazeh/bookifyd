<?php

use App\Models\Booking;
use App\Models\Customer;
use App\Support\CurrentShop;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

/**
 * The dashboard's quick search (Ctrl/⌘ K): clients, bookings, services,
 * team members and pages. Staff who only see their own clients only find theirs.
 */
new class extends Component {
    public string $q = '';

    public const LIMIT = 5;

    #[Computed]
    public function results(): array
    {
        $term = trim($this->q);
        if (mb_strlen($term) < 2) {
            return [];
        }

        $shop = CurrentShop::getOrFail();
        $only = CurrentShop::onlyStaffId();
        $manage = CurrentShop::canManage();
        $like = '%'.addcslashes($term, '%_\\').'%';
        $digits = preg_replace('/\D/', '', $term);
        $tz = $shop->timezone;
        $groups = [];

        $pages = collect($this->pages($manage, $shop))
            ->filter(fn ($p) => str_contains(mb_strtolower($p['label'].' '.$p['words']), mb_strtolower($term)))
            ->take(self::LIMIT)
            ->map(fn ($p) => ['label' => $p['label'], 'detail' => null, 'url' => $p['url'], 'icon' => $p['icon']])
            ->values()->all();

        $clients = Customer::where('shop_id', $shop->id)
            ->when($only !== null, fn ($q) => $q->whereHas('bookings', fn ($b) => $b->where('staff_id', $only)))
            ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)
                ->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('phone', 'like', '%'.$digits.'%')->orWhereRaw("replace(replace(phone, ' ', ''), '-', '') like ?", ['%'.$digits.'%'])))
            ->orderByRaw('case when name like ? then 0 else 1 end', [addcslashes($term, '%_\\').'%'])
            ->orderBy('name')
            ->limit(self::LIMIT)->get()
            ->map(fn ($c) => ['label' => $c->name, 'detail' => $c->phone ?: $c->email, 'url' => route('dashboard.customers.show', $c), 'icon' => 'user'])
            ->all();

        $bookings = Booking::with('customer', 'service', 'staff')->where('shop_id', $shop->id)
            ->when($only !== null, fn ($q) => $q->where('staff_id', $only))
            ->where(fn ($w) => $w->where('reference', 'like', $like)->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)))
            // Upcoming first (soonest), then the most recent past ones.
            ->orderByRaw('case when starts_at >= ? then 0 else 1 end', [now()])
            ->orderByRaw('case when starts_at >= ? then starts_at end asc', [now()])
            ->orderByDesc('starts_at')
            ->limit(self::LIMIT)->get()
            ->map(fn ($b) => [
                'label' => $b->customer->name.' · '.$b->service->name,
                'detail' => $b->starts_at->setTimezone($tz)->format('D j M Y, H:i').' with '.$b->staff->name
                    .($b->status->value !== 'confirmed' && $b->status->value !== 'completed' ? ' · '.str_replace('_', ' ', $b->status->value) : ''),
                'url' => route('dashboard.calendar', ['booking' => $b->id]),
                'icon' => 'calendar',
            ])->all();

        $groups['Clients'] = $clients;
        $groups['Bookings'] = $bookings;

        if ($manage) {
            $groups['Services'] = $shop->services()->where('name', 'like', $like)->orderBy('name')->limit(self::LIMIT)->get()
                ->map(fn ($s) => ['label' => $s->name, 'detail' => $s->is_active ? null : 'Hidden', 'url' => route('dashboard.services'), 'icon' => 'scissors'])->all();
            $groups['Team'] = $shop->staff()->where('name', 'like', $like)->orderBy('name')->limit(self::LIMIT)->get()
                ->map(fn ($s) => ['label' => $s->name, 'detail' => $s->is_active ? null : 'Switched off', 'url' => route('dashboard.staff.edit', $s), 'icon' => 'user-group'])->all();
        }

        $groups['Pages'] = $pages;

        return array_filter($groups);
    }

    /** Places in the dashboard, with other words people might type for them. */
    private function pages(bool $manage, $shop): array
    {
        $pages = [
            ['Overview', 'home', route('dashboard'), 'today home dashboard'],
            ['Calendar', 'calendar-days', route('dashboard.calendar'), 'diary schedule day appointments'],
            ['Bookings', 'queue-list', route('dashboard.bookings'), 'appointments list upcoming past cancelled'],
            ['Clients', 'users', route('dashboard.customers'), 'customers people'],
            ['Notifications', 'bell', route('dashboard.notifications'), 'alerts updates bell'],
            ['Help & support', 'lifebuoy', route('dashboard.support'), 'ticket problem question contact us bug'],
        ];
        if ($manage) {
            $pages = array_merge($pages, [
                ['Import clients and bookings', 'arrow-up-tray', route('dashboard.import'), 'csv upload move switch fresha booksy'],
                ['Insights', 'chart-bar', route('dashboard.insights'), 'reports stats revenue takings numbers'],
                ['Reviews', 'star', route('dashboard.reviews'), 'ratings feedback'],
                ['Services', 'scissors', route('dashboard.services'), 'prices menu treatments add-ons extras'],
                ['Packages', 'ticket', route('dashboard.services', ['tab' => 'packages']), 'bundles prepaid courses sessions'],
                ['Products', 'shopping-bag', route('dashboard.services', ['tab' => 'products']), 'retail stock sell pomade aftercare'],
                ['Memberships', 'arrow-path-rounded-square', route('dashboard.services', ['tab' => 'memberships']), 'subscriptions monthly plans'],
                ...(config('booking.news_enabled') ? [['News', 'newspaper', route('dashboard.posts'), 'blog posts articles updates']] : []),
                ['Team', 'user-group', route('dashboard.staff'), 'staff barbers stylists employees'],
                ['Opening hours', 'clock', route('dashboard.hours'), 'times holidays time off closed'],
                ['Website', 'paint-brush', route('dashboard.website'), 'site builder design theme pages'],
                ['Settings', 'cog-6-tooth', route('dashboard.settings'), 'deposits payouts stripe cancellation logo address texts sms'],
            ]);
            if ($shop->owner_id === auth()->id() && $shop->billingState() !== 'free') {
                $pages[] = ['Billing', 'credit-card', route('dashboard.billing'), 'plan subscription invoices card payment'];
            }
        }

        return array_map(fn ($p) => ['label' => $p[0], 'icon' => $p[1], 'url' => $p[2], 'words' => $p[3]], $pages);
    }
}; ?>

<div x-data="{
        open: false,
        active: 0,
        links() { return [...this.$refs.list?.querySelectorAll('a[data-result]') ?? []] },
        show() { this.open = true; this.active = 0; this.$nextTick(() => this.$refs.input.focus()) },
        move(step) {
            const links = this.links();
            if (! links.length) return;
            this.active = (this.active + step + links.length) % links.length;
            links[this.active].scrollIntoView({ block: 'nearest' });
        },
        go() { const link = this.links()[this.active]; if (link) link.click() },
    }"
    x-on:keydown.window.prevent.cmd.k="show()"
    x-on:keydown.window.prevent.ctrl.k="show()"
    x-on:open-search.window="show()">

    <button type="button" x-on:click="show()"
        class="flex w-full items-center gap-2 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-left text-sm text-zinc-500 transition hover:border-zinc-300 hover:bg-white dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-400">
        <flux:icon.magnifying-glass variant="mini" class="size-4 text-zinc-400" />
        <span class="flex-1 truncate">Search clients, bookings, services…</span>
        <kbd class="rounded border border-zinc-200 bg-white px-1.5 text-[11px] font-sans text-zinc-400 dark:border-zinc-600 dark:bg-zinc-700" x-text="navigator.platform.includes('Mac') ? '⌘K' : 'Ctrl K'">Ctrl K</kbd>
    </button>

    <template x-teleport="body">
        <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-start justify-center bg-zinc-900/50 px-4 pt-[12vh] backdrop-blur-sm"
            x-on:keydown.escape.window="open = false" x-on:click.self="open = false" role="dialog" aria-modal="true" aria-label="Search">
            <div class="w-full max-w-xl overflow-hidden rounded-2xl bg-white shadow-2xl ring-1 ring-black/5 dark:bg-zinc-900 dark:ring-white/10" x-on:click.outside="open = false">
                <div class="flex items-center gap-3 border-b border-zinc-200 px-4 dark:border-zinc-700">
                    <flux:icon.magnifying-glass class="size-5 text-zinc-400" />
                    <input x-ref="input" type="search" wire:model.live.debounce.200ms="q" placeholder="Search clients, bookings, services…"
                        x-on:keydown.down.prevent="move(1)" x-on:keydown.up.prevent="move(-1)" x-on:keydown.enter.prevent="go()"
                        x-on:input="active = 0" autocomplete="off" spellcheck="false"
                        class="h-14 w-full border-0 bg-transparent text-base text-zinc-900 placeholder:text-zinc-400 focus:outline-none focus:ring-0 dark:text-white" />
                    <span wire:loading wire:target="q"><flux:icon.loading class="size-4 text-zinc-400" /></span>
                    <kbd class="hidden rounded border border-zinc-200 px-1.5 text-[11px] text-zinc-400 sm:block dark:border-zinc-700">Esc</kbd>
                </div>

                <div x-ref="list" class="max-h-[60vh] overflow-y-auto p-2">
                    @php
                        $results = $this->results;
                        $n = 0;
                    @endphp
                    @if (mb_strlen(trim($q)) < 2)
                        <p class="px-3 py-6 text-center text-sm text-zinc-500">Type a client's name, phone or email, a booking reference, a service or a page.</p>
                    @elseif ($results === [])
                        <p class="px-3 py-6 text-center text-sm text-zinc-500">Nothing found for "{{ $q }}".</p>
                    @else
                        @foreach ($results as $group => $items)
                            <div class="px-3 pb-1 pt-3 text-xs font-medium uppercase tracking-wide text-zinc-400">{{ $group }}</div>
                            @foreach ($items as $item)
                                @php
                                    $index = $n++;
                                @endphp
                                <a href="{{ $item['url'] }}" wire:navigate data-result wire:key="r-{{ $group }}-{{ $index }}"
                                    x-on:click="open = false" x-on:mouseenter="active = {{ $index }}"
                                    :class="active === {{ $index }} ? 'bg-zinc-100 dark:bg-zinc-800' : ''"
                                    class="flex items-center gap-3 rounded-lg px-3 py-2">
                                    <flux:icon :name="$item['icon']" variant="mini" class="size-4 shrink-0 text-zinc-400" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $item['label'] }}</span>
                                        @if ($item['detail'])
                                            <span class="block truncate text-xs text-zinc-500">{{ $item['detail'] }}</span>
                                        @endif
                                    </span>
                                    <flux:icon.arrow-turn-down-left variant="micro" class="size-3.5 text-zinc-400" x-show="active === {{ $index }}" />
                                </a>
                            @endforeach
                        @endforeach
                    @endif
                </div>
            </div>
        </div>
    </template>
</div>
