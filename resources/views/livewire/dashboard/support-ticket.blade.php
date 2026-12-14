<?php

use App\Models\SupportTicket;
use App\Support\CurrentShop;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Title('Support ticket')] class extends Component {
    public SupportTicket $ticket;

    public string $body = '';

    public function mount(SupportTicket $ticket): void
    {
        $this->authorizeTicket($ticket);
        $this->ticket = $ticket;
        $this->markRead();
    }

    public function reply(): void
    {
        $this->authorizeTicket($this->ticket);
        $this->validate(['body' => ['required', 'string', 'max:5000']], [], ['body' => 'reply']);

        $this->ticket->addMessage(auth()->user(), trim($this->body), fromAdmin: false);
        $this->reset('body');
    }

    /** Every few seconds while they're looking: new replies show, and they count as read. */
    public function refreshMessages(): void
    {
        $this->authorizeTicket($this->ticket);
        $this->markRead();
    }

    public function close(): void
    {
        $this->authorizeTicket($this->ticket);
        $this->ticket->update(['status' => 'closed']);
    }

    /** The bell's "we replied" lines for this ticket are read once you're looking at it. */
    private function markRead(): void
    {
        auth()->user()->unreadNotifications()
            ->where('type', \App\Notifications\InAppAlert::class)
            ->where('data->ticket_id', $this->ticket->id)
            ->update(['read_at' => now()]);
    }

    private function authorizeTicket(SupportTicket $ticket): void
    {
        $shop = CurrentShop::getOrFail();
        abort_unless($ticket->shop_id === $shop->id && ($ticket->user_id === auth()->id() || CurrentShop::canManage()), 404);
    }

    public function with(): array
    {
        return [
            'messages' => $this->ticket->messages()->with('author')->get(),
            'supportOnline' => \App\Support\Presence::supportOnline(),
        ];
    }
}; ?>

<div class="mx-auto max-w-3xl space-y-6" wire:poll.5s="refreshMessages">
    <div>
        <flux:link :href="route('dashboard.support')" wire:navigate class="text-sm">&larr; Help & support</flux:link>
        <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <flux:heading size="xl" class="break-words">{{ $ticket->subject }}</flux:heading>
                <flux:text class="mt-1">{{ $ticket->label() }} · {{ \App\Models\SupportTicket::CATEGORIES[$ticket->category] ?? $ticket->category }} · opened {{ $ticket->created_at->format('j M Y') }}</flux:text>
            </div>
            <div class="flex items-center gap-3">
                @if ($supportOnline)
                    <span class="inline-flex items-center gap-1.5 text-xs text-green-700 dark:text-green-400"><span class="size-2 rounded-full bg-green-500"></span>Support is online</span>
                @endif
            <flux:badge :color="$ticket->statusColor()">{{ $ticket->status === 'open' ? 'Waiting for us' : ($ticket->status === 'answered' ? 'Replied' : 'Closed') }}</flux:badge>
            </div>
        </div>
    </div>

    <div class="space-y-4">
        @foreach ($messages as $message)
            <div wire:key="m-{{ $message->id }}" @class(['flex', 'justify-start' => $message->from_admin, 'justify-end' => ! $message->from_admin])>
                <div @class(['max-w-[85%] rounded-2xl px-4 py-3',
                    'rounded-tl-sm bg-brand/10 dark:bg-brand/20' => $message->from_admin,
                    'rounded-tr-sm bg-zinc-100 dark:bg-zinc-800' => ! $message->from_admin])>
                    <div class="mb-1 flex items-center gap-2 text-xs text-zinc-500">
                        @if ($message->from_admin)
                            <span class="font-semibold text-brand dark:text-brand-light">{{ config('app.name') }} support</span>
                        @else
                            <span class="font-semibold text-zinc-700 dark:text-zinc-300">{{ $message->author?->name ?? 'You' }}</span>
                        @endif
                        <span>{{ $message->created_at->diffForHumans() }}</span>
                    </div>
                    <div class="whitespace-pre-line break-words text-sm text-zinc-800 dark:text-zinc-200">{{ $message->body }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <form wire:submit="reply" class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:textarea wire:model="body" :placeholder="$ticket->status === 'closed' ? 'Write here to reopen this ticket' : 'Write a reply'" rows="4" maxlength="5000" />
        <div class="flex items-center justify-between gap-2">
            @if ($ticket->status !== 'closed')
                <flux:button variant="ghost" size="sm" wire:click="close" wire:confirm="Close this ticket? You can reopen it by replying.">Mark as solved</flux:button>
            @else
                <span></span>
            @endif
            <flux:button type="submit" variant="primary">{{ $ticket->status === 'closed' ? 'Reopen and send' : 'Send reply' }}</flux:button>
        </div>
    </form>
</div>
