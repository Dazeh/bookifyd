<?php

use App\Models\SupportTicket;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.admin'), Title('Tickets')] class extends Component {
    use WithPagination;

    #[Url(except: 'open')]
    public string $status = 'open';

    #[Url(except: '')]
    public string $search = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        $term = trim($this->search);

        return [
            'counts' => SupportTicket::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'tickets' => SupportTicket::with('shop', 'user')
                ->when($this->status !== 'all', fn ($q) => $q->where('status', $this->status))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->where('subject', 'like', "%{$term}%")
                    ->orWhere('id', ltrim($term, '#'))
                    ->orWhereHas('shop', fn ($s) => $s->where('name', 'like', "%{$term}%"))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"))))
                // Longest-waiting first when they're waiting on us.
                ->when($this->status === 'open', fn ($q) => $q->orderBy('last_message_at'), fn ($q) => $q->orderByDesc('last_message_at'))
                ->paginate(30),
        ];
    }
}; ?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl">Tickets</flux:heading>
        <flux:text class="mt-1">Help requests from businesses. "Waiting for us" are oldest first.</flux:text>
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <flux:radio.group wire:model.live="status" variant="segmented" size="sm">
            <flux:radio value="open" :label="'Waiting for us ('.($counts['open'] ?? 0).')'" />
            <flux:radio value="answered" :label="'Answered ('.($counts['answered'] ?? 0).')'" />
            <flux:radio value="closed" label="Closed" />
            <flux:radio value="all" label="All" />
        </flux:radio.group>
        <div class="w-64">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" size="sm" placeholder="Subject, business, person, #id" />
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                <tr>
                    <th class="px-4 py-3">Ticket</th>
                    <th class="px-4 py-3">From</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Last message</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($tickets as $ticket)
                    <tr wire:key="t-{{ $ticket->id }}" class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.tickets.show', $ticket) }}" wire:navigate class="font-medium hover:underline">{{ $ticket->subject }}</a>
                            <div class="text-xs text-zinc-500">#{{ $ticket->id }} · {{ \App\Models\SupportTicket::CATEGORIES[$ticket->category] ?? $ticket->category }}</div>
                        </td>
                        <td class="px-4 py-3">
                            {{ $ticket->shop?->name ?? '–' }}
                            <div class="text-xs text-zinc-500">{{ $ticket->user?->name }}</div>
                        </td>
                        <td class="px-4 py-3"><flux:badge size="sm" :color="$ticket->statusColor()">{{ \App\Models\SupportTicket::STATUSES[$ticket->status] ?? $ticket->status }}</flux:badge></td>
                        <td class="px-4 py-3 text-zinc-500">{{ $ticket->last_message_at?->diffForHumans() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-10 text-center text-zinc-500">No tickets here.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $tickets->links() }}
</div>
