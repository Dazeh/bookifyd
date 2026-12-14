<?php

use App\Models\SupportTicketMessage;
use Illuminate\Support\Str;
use Livewire\Volt\Component;

/**
 * New messages from shops popping up in the bottom right while admin is open. Checks every
 * 20 seconds, which also keeps you showing as online ("Support is online" on their side).
 * Not on the ticket you're already looking at: that one updates by itself.
 */
new class extends Component {
    /** The newest shop message there was when admin opened, or that's been shown since. */
    public int $after = 0;

    public function mount(): void
    {
        $this->after = (int) SupportTicketMessage::max('id');
    }

    public function check(?int $viewing = null): void
    {
        $new = SupportTicketMessage::with('ticket.shop', 'author')
            ->where('id', '>', $this->after)->where('from_admin', false)
            ->orderBy('id')->limit(5)->get();
        if ($new->isEmpty()) {
            return;
        }
        $this->after = $new->last()->id;

        foreach ($new->where('support_ticket_id', '!=', $viewing) as $message) {
            $this->dispatch('live-alert',
                id: 'm'.$message->id,
                title: ($message->ticket?->shop?->name ?? $message->author?->name ?? 'A business').': '.Str::limit($message->ticket?->subject, 40),
                body: Str::limit($message->body, 140),
                url: route('admin.tickets.show', $message->support_ticket_id),
            );
        }
    }
}; ?>

<div x-data="{
        alerts: [],
        viewing() { const m = location.pathname.match(/\/admin\/tickets\/(\d+)/); return m ? Number(m[1]) : null },
        add(alert) {
            this.alerts.push(alert);
            if (this.alerts.length > 3) this.alerts.shift();
            setTimeout(() => this.dismiss(alert.id), 15000);
        },
        dismiss(id) { this.alerts = this.alerts.filter(a => a.id !== id) },
        open(alert) { this.dismiss(alert.id); Livewire.navigate(alert.url) },
    }"
    x-init="setInterval(() => { if (! document.hidden) $wire.check(viewing()) }, 20000)"
    x-on:live-alert.window="add($event.detail)"
    class="pointer-events-none fixed bottom-6 right-6 z-50 flex w-[22rem] max-w-[calc(100vw-2rem)] flex-col gap-2"
    aria-live="polite">
    <template x-for="alert in alerts" :key="alert.id">
        <div class="pointer-events-auto flex items-start gap-3 rounded-xl border border-zinc-200 bg-white p-3 shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
            <span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-brand/15 text-brand dark:text-brand-light">
                <flux:icon.chat-bubble-left-right variant="mini" class="size-4" />
            </span>
            <button type="button" x-on:click="open(alert)" class="min-w-0 flex-1 text-left">
                <span class="block text-sm font-semibold text-zinc-900 dark:text-white" x-text="alert.title"></span>
                <span class="mt-0.5 block line-clamp-2 text-sm text-zinc-500" x-text="alert.body"></span>
            </button>
            <button type="button" x-on:click="dismiss(alert.id)" class="shrink-0 rounded p-0.5 text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200" aria-label="Dismiss">
                <flux:icon.x-mark variant="micro" class="size-4" />
            </button>
        </div>
    </template>
</div>
