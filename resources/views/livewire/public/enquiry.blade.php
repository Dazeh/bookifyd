<?php

use App\Models\Shop;
use App\Notifications\ShopEnquiry;
use App\Support\Alerts;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Livewire\Volt\Component;

/** The enquiry form on a shop's website (the "Enquiry form" section): emailed to the shop, and under its bell. */
new class extends Component {
    #[Locked]
    public Shop $shop;

    #[Reactive]
    public bool $askDate = true;

    #[Reactive]
    public string $button = 'Send enquiry';

    /** In the website builder's preview: the form shows but sends nothing. */
    #[Locked]
    public bool $preview = false;

    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public string $date = '';
    public string $message = '';

    /** Left empty by people; bots fill it in. */
    public string $website = '';

    public bool $sent = false;

    public function mount(): void
    {
        $this->name = (string) auth()->user()?->name;
        $this->email = (string) auth()->user()?->email;
    }

    public function send(): void
    {
        if ($this->preview) {
            return;
        }

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'date' => ['nullable', 'date', 'after_or_equal:today'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ], [
            'message.min' => 'Tell them a little more, so they can help.',
            'date.after_or_equal' => 'Choose a date from today on.',
        ]);

        $key = 'enquiry:'.$this->shop->id.':'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['message' => 'Too many messages from here. Please try again later, or contact them directly.']);
        }
        RateLimiter::hit($key, 3600);

        $to = $this->shop->email ?: $this->shop->owner?->email;   // as ShopSite::enquiryEmail()
        if ($this->website === '' && $to && ! $this->shop->is_demo) {
            $name = trim($this->name);
            Notification::route('mail', $to)->notify(new ShopEnquiry(
                $this->shop, $name, strtolower(trim($this->email)), trim($this->phone) ?: null,
                $this->askDate && $this->date !== '' ? $this->date : null, trim($this->message),
            ));
            Alerts::forShop($this->shop, "New enquiry from $name", Str::limit(trim($this->message), 160), null, 'envelope');
        }

        $this->sent = true;
    }
}; ?>

<div>
    @if ($sent)
        <div class="rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-6 text-center" role="status">
            <flux:icon.check-circle class="mx-auto size-10 text-(--btn)" />
            <p class="mt-3 text-lg font-semibold">Thanks, {{ Str::before(trim($name), ' ') ?: 'your message is on its way' }}!</p>
            <p class="mt-1 text-(--site-muted)">{{ $shop->name }} will reply to {{ $email }}.</p>
        </div>
    @else
        <form wire:submit="send" class="space-y-5">
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="name" label="Your name" autocomplete="name" required maxlength="120" />
                <flux:input wire:model="email" type="email" label="Email" autocomplete="email" required maxlength="255" />
            </div>
            <div @class(['grid gap-5', 'sm:grid-cols-2' => $askDate])>
                <flux:input wire:model="phone" type="tel" label="Phone (optional)" autocomplete="tel" maxlength="40" />
                @if ($askDate)
                    <flux:input wire:model="date" type="date" label="Date (optional)" :min="now($shop->timezone)->toDateString()" />
                @endif
            </div>
            <flux:textarea wire:model="message" label="Your message" rows="5" required maxlength="3000"
                placeholder="e.g. Bridal hair and make-up for me and three bridesmaids, ready by 11am." />

            {{-- Honeypot: hidden from people. --}}
            <div class="hidden" aria-hidden="true">
                <label>Website <input type="text" wire:model="website" tabindex="-1" autocomplete="off" /></label>
            </div>

            <button type="submit" class="w-full rounded-(--site-radius) bg-(--btn) px-4 py-3 text-sm font-semibold text-(--btn-fg) transition hover:opacity-90 disabled:opacity-60 sm:w-auto sm:px-6"
                wire:loading.attr="disabled" wire:target="send" @disabled($preview)>
                {{ $button }}
            </button>
            @if ($preview)
                <p class="text-xs text-(--site-muted)">This is a preview: the form works on your live website.</p>
            @else
                <p class="text-xs text-(--site-muted)">Your message goes to {{ $shop->name }}, who will reply by email. See our <a href="{{ \App\Support\MainSite::route('privacy') }}" class="underline" target="_blank" rel="noopener">privacy policy</a>.</p>
            @endif
        </form>
    @endif
</div>
