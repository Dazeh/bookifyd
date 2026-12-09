<?php

use App\Support\CurrentShop;
use Livewire\Volt\Component;

/**
 * New notifications popping up in the bottom right while the dashboard is open.
 * Checks every 20 seconds (paused by the browser while the tab is in the
 * background), and keeps the bell's count up to date as it goes.
 */
new class extends Component {
    /** Everything up to here has been seen (as a popup, or was there when the page opened). */
    public string $since = '';

    /** Ids from the last check, so one created in the same second isn't shown twice. */
    public array $seen = [];

    public function mount(): void
    {
        $this->since = now()->toDateTimeString();
    }

    public function check(): void
    {
        $shop = CurrentShop::get();
        if (! $shop || ! auth()->check()) {
            return;
        }

        $mine = fn () => auth()->user()->notifications()
            ->where(fn ($q) => $q->where('data->shop_id', $shop->id)->orWhereNull('data->shop_id'));

        $new = $mine()->whereNull('read_at')
            ->where('created_at', '>=', $this->since)
            ->whereNotIn('id', $this->seen)
            ->reorder('created_at')->limit(5)->get();

        if ($new->isNotEmpty()) {
            $this->since = $new->last()->created_at->toDateTimeString();
            $this->seen = $new->where('created_at', $new->last()->created_at)->pluck('id')->values()->all();

            foreach ($new as $notification) {
                $this->dispatch('live-alert',
                    id: $notification->id,
                    title: $notification->data['title'] ?? 'Notification',
                    body: $notification->data['body'] ?? null,
                    url: $notification->data['url'] ?? route('dashboard.notifications'),
                );
            }
        }

        $this->dispatch('alerts-count', count: $mine()->whereNull('read_at')->count());
    }

    /** Clicking a popup reads it. */
    public function read(string $id): void
    {
        auth()->user()->notifications()->whereKey($id)->update(['read_at' => now()]);
    }
}; ?>

<div wire:poll.20s="check"
    x-data="{
        alerts: [],
        add(alert) {
            this.alerts.push(alert);
            if (this.alerts.length > 3) this.alerts.shift();
            setTimeout(() => this.dismiss(alert.id), 10000);
        },
        dismiss(id) { this.alerts = this.alerts.filter(a => a.id !== id) },
        open(alert) {
            $wire.read(alert.id);
            this.dismiss(alert.id);
            Livewire.navigate(alert.url);
        },
    }"
    x-on:live-alert.window="add($event.detail)"
    class="pointer-events-none fixed bottom-24 right-4 z-50 flex w-[22rem] max-w-[calc(100vw-2rem)] flex-col gap-2 lg:bottom-6 lg:right-6"
    aria-live="polite">
    <template x-for="alert in alerts" :key="alert.id">
        <div x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-y-2 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
            x-transition:leave="transition ease-in duration-150" x-transition:leave-end="opacity-0"
            class="pointer-events-auto flex items-start gap-3 rounded-xl border border-zinc-200 bg-white p-3 shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
            <span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-brand/15 text-brand dark:text-brand-light">
                <flux:icon.bell variant="mini" class="size-4" />
            </span>
            <button type="button" x-on:click="open(alert)" class="min-w-0 flex-1 text-left">
                <span class="block text-sm font-semibold text-zinc-900 dark:text-white" x-text="alert.title"></span>
                <span class="mt-0.5 block line-clamp-2 text-sm text-zinc-500" x-show="alert.body" x-text="alert.body"></span>
            </button>
            <button type="button" x-on:click="dismiss(alert.id)" class="shrink-0 rounded p-0.5 text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200" aria-label="Dismiss">
                <flux:icon.x-mark variant="micro" class="size-4" />
            </button>
        </div>
    </template>
</div>
