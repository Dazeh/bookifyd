<?php

use App\Models\ActivityLog;
use App\Models\EmailLog;
use Flux\Flux;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.admin'), Title('Email log')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: null)]
    public ?int $booking = null;

    #[Url(except: null)]
    public ?int $shop = null;

    public function updated(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->booking = $this->shop = null;
        $this->resetPage();
    }

    public function resend(int $id): void
    {
        $entry = EmailLog::findOrFail($id);
        abort_unless($entry->canResend(), 422);

        try {
            $entry->resend();
        } catch (\Throwable $e) {
            report($e);
            Flux::toast("Couldn't resend: ".$e->getMessage(), variant: 'danger');

            return;
        }

        ActivityLog::record('admin.resent_email', "Re-sent \"{$entry->subject}\" to {$entry->to}", $entry->shop);
        Flux::toast("Queued to send again to {$entry->to}.", variant: 'success');
    }

    public function with(): array
    {
        $term = trim($this->search);

        return [
            'emails' => EmailLog::with('shop:id,name')
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('to', 'like', "%{$term}%")->orWhere('subject', 'like', "%{$term}%")))
                ->when($this->status, fn ($q) => $q->where('status', $this->status))
                ->when($this->booking, fn ($q) => $q->where('booking_id', $this->booking))
                ->when($this->shop, fn ($q) => $q->where('shop_id', $this->shop))
                ->latest('id')
                ->paginate(30),
            'failedToday' => EmailLog::where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(),
            'keepDays' => EmailLog::KEEP_DAYS,
        ];
    }
}; ?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl">Email log</flux:heading>
        <flux:subheading>Every email the platform sent in the last {{ $keepDays }} days, and any that couldn't be sent.</flux:subheading>
    </div>

    @if ($failedToday)
        <flux:callout icon="exclamation-triangle" variant="danger" heading="{{ $failedToday }} {{ Str::plural('email', $failedToday) }} failed in the last 24 hours">
            <flux:callout.text>They were retried for an hour first. Check the error, fix the cause (often the mail provider's limits or settings), then resend.</flux:callout.text>
        </flux:callout>
    @endif

    <div class="flex flex-wrap items-center gap-3">
        <div class="w-full sm:w-72">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Email address or subject" />
        </div>
        <flux:select wire:model.live="status" class="w-40">
            <flux:select.option value="">All</flux:select.option>
            <flux:select.option value="sent">Sent</flux:select.option>
            <flux:select.option value="failed">Failed</flux:select.option>
        </flux:select>
        @if ($booking || $shop)
            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="clearFilters">
                {{ $booking ? 'Only booking #'.$booking : 'Only one shop' }}
            </flux:button>
        @endif
    </div>

    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                <tr>
                    <th class="px-4 py-3">When</th>
                    <th class="px-4 py-3">To</th>
                    <th class="px-4 py-3">Email</th>
                    <th class="px-4 py-3">Shop</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($emails as $email)
                    <tr wire:key="email-{{ $email->id }}">
                        <td class="whitespace-nowrap px-4 py-3 text-zinc-500">{{ $email->created_at->format('j M, H:i') }}</td>
                        <td class="px-4 py-3">{{ $email->to }}</td>
                        <td class="px-4 py-3">
                            {{ $email->subject ?: $email->typeLabel() }}
                            <span class="block text-xs text-zinc-500">{{ $email->typeLabel() }}</span>
                            @if ($email->error)
                                <span class="mt-1 block max-w-md text-xs text-red-600 dark:text-red-400">{{ Str::limit($email->error, 200) }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @if ($email->shop)
                                <flux:link :href="route('admin.shops.show', $email->shop_id)" wire:navigate>{{ $email->shop->name }}</flux:link>
                            @else
                                <span class="text-zinc-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <flux:badge size="sm" :color="$email->status === 'failed' ? 'red' : 'green'">{{ ucfirst($email->status) }}</flux:badge>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if ($email->canResend())
                                <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="resend({{ $email->id }})" wire:confirm="Send this email to {{ $email->to }} again?">Resend</flux:button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-zinc-500">No emails{{ $search || $status ? ' match' : ' yet' }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $emails->links() }}
</div>
