<?php

use App\Support\CurrentShop;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Title('Notifications')] class extends Component {
    use WithPagination;

    #[Url(except: 'all')]
    public string $show = 'all';

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    /** Open one: it's read, and you go to whatever it's about. */
    public function open(string $id): void
    {
        $notification = $this->query()->findOrFail($id);
        $notification->markAsRead();

        if ($url = $notification->data['url'] ?? null) {
            $this->redirect($url, navigate: true);
        }
    }

    public function markAllRead(): void
    {
        $this->query()->whereNull('read_at')->update(['read_at' => now()]);
    }

    /** This business's notifications (and any not tied to one business). */
    private function query()
    {
        $shop = CurrentShop::getOrFail();

        return auth()->user()->notifications()
            ->where(fn ($q) => $q->where('data->shop_id', $shop->id)->orWhereNull('data->shop_id'));
    }

    public function with(): array
    {
        $tz = CurrentShop::getOrFail()->timezone;

        return [
            'notifications' => $this->query()->when($this->show === 'unread', fn ($q) => $q->whereNull('read_at'))->paginate(25),
            'unread' => $this->query()->whereNull('read_at')->count(),
            'tz' => $tz,
        ];
    }
}; ?>

<div class="mx-auto max-w-3xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl">Notifications</flux:heading>
            <flux:text class="mt-1">New bookings, cancellations, reviews and replies from us.</flux:text>
        </div>
        @if ($unread)
            <flux:button size="sm" icon="check" wire:click="markAllRead">Mark all as read</flux:button>
        @endif
    </div>

    <flux:radio.group wire:model.live="show" variant="segmented" size="sm" class="max-w-xs">
        <flux:radio value="all" label="All" />
        <flux:radio value="unread" :label="'Unread'.($unread ? ' ('.$unread.')' : '')" />
    </flux:radio.group>

    <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
        @forelse ($notifications as $notification)
            @php
                $data = $notification->data;
                $new = $notification->read_at === null;
            @endphp
            <button type="button" wire:click="open('{{ $notification->id }}')" wire:key="n-{{ $notification->id }}"
                @class(['flex w-full items-start gap-3 border-b border-zinc-200 px-4 py-3 text-left last:border-0 hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800/50',
                    'bg-brand/5 dark:bg-brand/10' => $new])>
                <span @class(['mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full',
                    'bg-brand/15 text-brand dark:text-brand-light' => $new, 'bg-zinc-100 text-zinc-400 dark:bg-zinc-800' => ! $new])>
                    <flux:icon :name="$data['icon'] ?? 'bell'" variant="mini" class="size-4" />
                </span>
                <span class="min-w-0 flex-1">
                    <span @class(['block text-sm', 'font-semibold text-zinc-900 dark:text-white' => $new, 'text-zinc-700 dark:text-zinc-300' => ! $new])>{{ $data['title'] ?? 'Notification' }}</span>
                    @if (! empty($data['body']))
                        <span class="mt-0.5 block truncate text-sm text-zinc-500">{{ $data['body'] }}</span>
                    @endif
                </span>
                <span class="shrink-0 text-xs text-zinc-500" title="{{ $notification->created_at->setTimezone($tz)->format('j M Y, H:i') }}">{{ $notification->created_at->diffForHumans(short: true) }}</span>
                @if ($new)
                    <span class="mt-1.5 size-2 shrink-0 rounded-full bg-brand" aria-label="Unread"></span>
                @endif
            </button>
        @empty
            <div class="px-6 py-14 text-center">
                <flux:icon.bell class="mx-auto size-10 text-zinc-300" />
                <flux:heading class="mt-3">{{ $show === 'unread' ? 'All caught up' : 'Nothing yet' }}</flux:heading>
                <flux:text class="mt-1">New online bookings, cancellations, reviews and replies to your tickets show up here.</flux:text>
            </div>
        @endforelse
    </div>

    {{ $notifications->links() }}
</div>
