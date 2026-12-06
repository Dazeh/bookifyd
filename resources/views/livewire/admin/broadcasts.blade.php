<?php

use App\Models\ActivityLog;
use App\Models\Broadcast;
use App\Notifications\PlatformUpdate;
use Flux\Flux;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('Email owners')] class extends Component {
    public string $subject = '';
    public string $body = '';
    public string $audience = 'all';

    private function rules(): array
    {
        return [
            'subject' => 'required|string|max:150',
            'body' => 'required|string|max:10000',
            'audience' => ['required', Rule::in(array_keys(Broadcast::AUDIENCES))],
        ];
    }

    /** Send it to yourself first, to see how it looks. */
    public function sendTest(): void
    {
        $this->validate($this->rules());
        auth()->user()->notifyNow(new PlatformUpdate(new Broadcast(['subject' => '[Test] '.$this->subject, 'body' => $this->body])));
        Flux::toast('Test sent to '.auth()->user()->email.'.', variant: 'success');
    }

    public function send(): void
    {
        $this->validate($this->rules());

        $recipients = Broadcast::recipients($this->audience)->get();
        if ($recipients->isEmpty()) {
            Flux::toast('Nobody to send to in that group.', variant: 'danger');

            return;
        }

        $broadcast = Broadcast::create([
            'subject' => $this->subject, 'body' => $this->body, 'audience' => $this->audience,
            'recipients' => $recipients->count(), 'created_by' => auth()->id(), 'sent_at' => now(),
        ]);
        Notification::send($recipients, new PlatformUpdate($broadcast));
        ActivityLog::record('admin.broadcast', "Emailed \"{$broadcast->subject}\" to {$broadcast->recipients} owners (".Broadcast::AUDIENCES[$this->audience].')');

        $this->reset('subject', 'body');
        Flux::modal('confirm-send')->close();
        Flux::toast("Sending to {$broadcast->recipients} owners. It goes out over the next few minutes.", variant: 'success');
    }

    public function with(): array
    {
        return [
            'count' => Broadcast::recipients($this->audience)->count(),
            'optedOut' => \App\Models\User::whereNotNull('email_opt_out_at')->count(),
            'history' => Broadcast::with('author')->latest()->take(20)->get(),
        ];
    }
}; ?>

<div class="max-w-4xl space-y-8">
    <div>
        <flux:heading size="xl">Email owners</flux:heading>
        <flux:subheading>Send news and updates to shop owners. Each email has an unsubscribe link, and anyone who unsubscribed is skipped.</flux:subheading>
    </div>

    <form wire:submit.prevent class="space-y-5 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700">
        <flux:select wire:model.live="audience" label="Send to">
            @foreach (\App\Models\Broadcast::AUDIENCES as $value => $label)
                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:text class="-mt-3 text-sm">{{ number_format($count) }} {{ Str::plural('owner', $count) }}{{ $optedOut ? " ($optedOut unsubscribed in total, not counted)" : '' }}</flux:text>

        <flux:input wire:model="subject" label="Subject" placeholder="What's new in {{ config('app.name') }}" />
        <flux:textarea wire:model="body" label="Message" rows="10" description="Plain text, or Markdown: **bold**, [link text](https://…), and lines starting with - for a list." />

        <flux:callout icon="scale" variant="secondary">
            <flux:callout.text>
                Use this for service news and updates about {{ config('app.name') }}. For anything promotional, UK rules (PECR) mean people need a clear way to opt out,
                which the unsubscribe link gives them. Don't use it to email shops' clients.
            </flux:callout.text>
        </flux:callout>

        <div class="flex flex-wrap gap-2">
            <flux:button wire:click="sendTest" icon="beaker">Send me a test</flux:button>
            <flux:modal.trigger name="confirm-send">
                <flux:button variant="primary" icon="paper-airplane" :disabled="! $count">Send to {{ number_format($count) }}</flux:button>
            </flux:modal.trigger>
        </div>
    </form>

    <section>
        <flux:heading size="lg">Sent</flux:heading>
        <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @forelse ($history as $b)
                <details class="group px-4 py-3 text-sm" wire:key="b-{{ $b->id }}">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-3">
                        <span>
                            <span class="font-medium">{{ $b->subject }}</span>
                            <span class="block text-xs text-zinc-500">{{ \App\Models\Broadcast::AUDIENCES[$b->audience] ?? $b->audience }} · {{ $b->recipients }} sent</span>
                        </span>
                        <span class="text-xs text-zinc-500">{{ $b->sent_at?->format('j M Y, H:i') }}{{ $b->author ? ' · '.$b->author->name : '' }}</span>
                    </summary>
                    <div class="mt-3 whitespace-pre-line rounded-lg bg-zinc-50 p-3 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $b->body }}</div>
                </details>
            @empty
                <div class="px-4 py-6 text-center text-sm text-zinc-500">Nothing sent yet.</div>
            @endforelse
        </div>
    </section>

    <flux:modal name="confirm-send" class="w-full max-w-md">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Send to {{ number_format($count) }} {{ Str::plural('owner', $count) }}?</flux:heading>
                <flux:text class="mt-2">"{{ $subject ?: 'No subject yet' }}" goes to {{ strtolower(\App\Models\Broadcast::AUDIENCES[$audience]) }}. This can't be undone.</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" wire:click="send">Send now</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
