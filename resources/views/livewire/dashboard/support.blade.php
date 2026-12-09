<?php

use App\Models\SupportTicket;
use App\Support\CurrentShop;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Title('Help & support')] class extends Component {
    use WithPagination;

    public bool $showNew = false;
    public string $subject = '';
    public string $category = 'question';
    public string $body = '';

    public function mount(): void
    {
        $this->showNew = request()->boolean('new');
    }

    public function create(): void
    {
        $data = $this->validate([
            'subject' => ['required', 'string', 'max:150'],
            'category' => ['required', 'in:'.implode(',', array_keys(SupportTicket::CATEGORIES))],
            'body' => ['required', 'string', 'max:5000'],
        ], [], ['body' => 'message']);

        $key = 'ticket:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['body' => 'That\'s a lot of tickets in an hour. Add to an open one instead, or try again later.']);
        }
        RateLimiter::hit($key, 3600);

        $ticket = SupportTicket::open(auth()->user(), CurrentShop::getOrFail(), trim($data['subject']), $data['category'], trim($data['body']));

        $this->redirectRoute('dashboard.support.show', $ticket, navigate: true);
    }

    public function with(): array
    {
        $shop = CurrentShop::getOrFail();

        return [
            'tickets' => SupportTicket::where('shop_id', $shop->id)
                // Managers see the whole business's tickets; others their own.
                ->when(! CurrentShop::canManage(), fn ($q) => $q->where('user_id', auth()->id()))
                ->with('user')
                ->orderByRaw("case when status = 'closed' then 1 else 0 end")
                ->orderByDesc('last_message_at')
                ->paginate(20),
        ];
    }
}; ?>

<div class="mx-auto max-w-4xl space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">Help & support</flux:heading>
            <flux:text class="mt-1">Stuck, spotted a problem, or have an idea? Open a ticket and we'll reply here. You'll get an email too.</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="$set('showNew', true)">New ticket</flux:button>
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
        @forelse ($tickets as $ticket)
            <a href="{{ route('dashboard.support.show', $ticket) }}" wire:navigate wire:key="t-{{ $ticket->id }}"
                class="flex items-center gap-4 border-b border-zinc-200 px-4 py-3 last:border-0 hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800/50">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <span class="truncate font-medium">{{ $ticket->subject }}</span>
                        @if ($ticket->status === 'answered')
                            <span class="size-2 shrink-0 rounded-full bg-brand" title="New reply"></span>
                        @endif
                    </div>
                    <div class="text-sm text-zinc-500">
                        {{ $ticket->label() }} · {{ \App\Models\SupportTicket::CATEGORIES[$ticket->category] ?? $ticket->category }}
                        @if ($ticket->user_id !== auth()->id()) · opened by {{ $ticket->user->name }} @endif
                    </div>
                </div>
                <div class="shrink-0 text-right">
                    <flux:badge size="sm" :color="$ticket->statusColor()">{{ $ticket->status === 'open' ? 'Waiting for us' : ($ticket->status === 'answered' ? 'Replied' : 'Closed') }}</flux:badge>
                    <div class="mt-1 text-xs text-zinc-500">{{ $ticket->last_message_at?->diffForHumans() }}</div>
                </div>
            </a>
        @empty
            <div class="px-6 py-14 text-center">
                <flux:icon.lifebuoy class="mx-auto size-10 text-zinc-300" />
                <flux:heading class="mt-3">No tickets yet</flux:heading>
                <flux:text class="mt-1">When you need a hand, open one and we'll get back to you.</flux:text>
            </div>
        @endforelse
    </div>

    {{ $tickets->links() }}

    <flux:modal wire:model.self="showNew" class="w-full max-w-lg">
        <form wire:submit="create" class="space-y-5">
            <div>
                <flux:heading size="lg">New ticket</flux:heading>
                <flux:text class="mt-1">The more detail the better: what you were doing, what you expected, and what happened.</flux:text>
            </div>
            <flux:select wire:model="category" label="What's it about?">
                @foreach (\App\Models\SupportTicket::CATEGORIES as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="subject" label="Subject" placeholder="e.g. Deposits aren't showing on my booking page" required maxlength="150" />
            <flux:textarea wire:model="body" label="Message" rows="6" required maxlength="5000" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Send</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
