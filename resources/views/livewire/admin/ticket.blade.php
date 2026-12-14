<?php

use App\Models\ActivityLog;
use App\Models\SupportTicket;
use Flux\Flux;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('Ticket')] class extends Component {
    public SupportTicket $ticket;

    public string $body = '';

    public bool $closeAfter = false;

    public function reply(): void
    {
        $this->validate(['body' => ['required', 'string', 'max:10000']], [], ['body' => 'reply']);

        $this->ticket->addMessage(auth()->user(), trim($this->body), fromAdmin: true);
        if ($this->closeAfter) {
            $this->ticket->update(['status' => 'closed']);
        }
        ActivityLog::record('ticket.replied', 'Replied to '.$this->ticket->label().': '.$this->ticket->subject, $this->ticket->shop, $this->ticket->user);

        $this->reset('body', 'closeAfter');
        Flux::toast('Reply sent.', variant: 'success');
    }

    public function setStatus(string $status): void
    {
        abort_unless(array_key_exists($status, SupportTicket::STATUSES), 422);
        $this->ticket->update(['status' => $status]);
    }

    public function with(): array
    {
        $this->ticket->loadMissing('shop', 'user');

        return [
            'messages' => $this->ticket->messages()->with('author')->get(),
            'people' => $this->ticket->shop ? \App\Support\Presence::shopPeople($this->ticket->shop) : collect([$this->ticket->user])->filter(),
            'others' => SupportTicket::where('id', '!=', $this->ticket->id)
                ->where(fn ($q) => $q->where('user_id', $this->ticket->user_id)->when($this->ticket->shop_id, fn ($q) => $q->orWhere('shop_id', $this->ticket->shop_id)))
                ->latest('last_message_at')->limit(5)->get(),
        ];
    }
}; ?>

{{-- Checks for new messages every 5 seconds, so it works as a live chat. --}}
<div class="grid gap-8 lg:grid-cols-[1fr_280px]" wire:poll.5s>
    <div class="min-w-0 space-y-6">
        <div>
            <flux:link :href="route('admin.tickets')" wire:navigate class="text-sm">&larr; Tickets</flux:link>
            <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <flux:heading size="xl" class="break-words">{{ $ticket->subject }}</flux:heading>
                    <flux:text class="mt-1">#{{ $ticket->id }} · {{ \App\Models\SupportTicket::CATEGORIES[$ticket->category] ?? $ticket->category }} · opened {{ $ticket->created_at->format('j M Y, H:i') }}</flux:text>
                </div>
                <flux:dropdown>
                    <flux:button size="sm" icon-trailing="chevron-down">{{ \App\Models\SupportTicket::STATUSES[$ticket->status] }}</flux:button>
                    <flux:menu>
                        @foreach (\App\Models\SupportTicket::STATUSES as $value => $label)
                            <flux:menu.item wire:click="setStatus('{{ $value }}')" :icon="$ticket->status === $value ? 'check' : null">{{ $label }}</flux:menu.item>
                        @endforeach
                    </flux:menu>
                </flux:dropdown>
            </div>
        </div>

        <div class="space-y-4">
            @foreach ($messages as $message)
                <div wire:key="m-{{ $message->id }}" @class(['flex', 'justify-end' => $message->from_admin, 'justify-start' => ! $message->from_admin])>
                    <div @class(['max-w-[85%] rounded-2xl px-4 py-3',
                        'rounded-tr-sm bg-brand/10 dark:bg-brand/20' => $message->from_admin,
                        'rounded-tl-sm bg-zinc-100 dark:bg-zinc-800' => ! $message->from_admin])>
                        <div class="mb-1 flex items-center gap-2 text-xs text-zinc-500">
                            <span class="font-semibold text-zinc-700 dark:text-zinc-300">{{ $message->author?->name ?? 'Someone' }}{{ $message->from_admin ? ' (support)' : '' }}</span>
                            <span title="{{ $message->created_at->format('j M Y, H:i') }}">{{ $message->created_at->diffForHumans() }}</span>
                        </div>
                        <div class="whitespace-pre-line break-words text-sm text-zinc-800 dark:text-zinc-200">{{ $message->body }}</div>
                    </div>
                </div>
            @endforeach
        </div>

        <form wire:submit="reply" class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:textarea wire:model="body" :placeholder="$ticket->user?->isOnline() ? 'Write a reply. They\'re online, so it\'ll pop up for them straight away.' : 'Write a reply. They\'ll get it by email and in their notifications.'" rows="5" />
            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:checkbox wire:model="closeAfter" label="Close the ticket after sending" />
                <flux:button type="submit" variant="primary" icon="paper-airplane">Send reply</flux:button>
            </div>
        </form>
    </div>

    <aside class="space-y-4">
        <div class="space-y-3 rounded-xl border border-zinc-200 p-4 text-sm dark:border-zinc-700">
            <div>
                <div class="text-xs uppercase tracking-wide text-zinc-500">From</div>
                @if ($ticket->user)
                    <div class="flex items-center justify-between gap-2">
                        <a href="{{ route('admin.users.show', $ticket->user) }}" wire:navigate class="font-medium hover:underline">{{ $ticket->user->name }}</a>
                        <x-presence :at="$ticket->user->last_seen_at" />
                    </div>
                    <div class="break-all text-zinc-500">{{ $ticket->user->email }}</div>
                @endif
            </div>
            @if ($ticket->shop)
                <div>
                    <div class="text-xs uppercase tracking-wide text-zinc-500">Business</div>
                    <a href="{{ route('admin.shops.show', $ticket->shop->id) }}" wire:navigate class="font-medium hover:underline">{{ $ticket->shop->name }}</a>
                    <div class="text-zinc-500">{{ ucfirst($ticket->shop->billingState()) }}</div>
                </div>
            @endif
        </div>

        @if ($ticket->shop && $people->count() > 1)
            <div class="rounded-xl border border-zinc-200 p-4 text-sm dark:border-zinc-700">
                <div class="mb-2 text-xs uppercase tracking-wide text-zinc-500">Their team</div>
                <ul class="space-y-2">
                    @foreach ($people->where('id', '!=', $ticket->user_id) as $person)
                        <li class="flex items-center justify-between gap-2"><span class="truncate">{{ $person->name }}</span><x-presence :at="$person->last_seen_at" /></li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($others->isNotEmpty())
            <div class="rounded-xl border border-zinc-200 p-4 text-sm dark:border-zinc-700">
                <div class="mb-2 text-xs uppercase tracking-wide text-zinc-500">Their other tickets</div>
                <ul class="space-y-2">
                    @foreach ($others as $other)
                        <li><a href="{{ route('admin.tickets.show', $other) }}" wire:navigate class="hover:underline">{{ Str::limit($other->subject, 40) }}</a>
                            <span class="text-xs text-zinc-500">· {{ \App\Models\SupportTicket::STATUSES[$other->status] }}</span></li>
                    @endforeach
                </ul>
            </div>
        @endif
    </aside>
</div>
