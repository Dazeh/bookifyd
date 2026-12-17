<?php

use App\Models\Shop;
use App\Notifications\ShopJobApplication;
use App\Support\Alerts;
use App\Support\ShopSite;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Livewire\Volt\Component;

/** The application form in the "We're hiring" section of a shop's website: emailed to the shop, and under its bell. */
new class extends Component {
    #[Locked]
    public Shop $shop;

    /** The open roles' titles, to choose from. */
    #[Reactive]
    public array $roles = [];

    #[Reactive]
    public string $button = 'Send application';

    /** In the website builder's preview: the form shows but sends nothing. */
    #[Locked]
    public bool $preview = false;

    public string $role = '';
    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public string $portfolio = '';
    public string $message = '';

    /** Left empty by people; bots fill it in. */
    public string $website = '';

    public bool $sent = false;

    public function mount(): void
    {
        $this->role = count($this->roles) === 1 ? $this->roles[0] : '';
        $this->name = (string) auth()->user()?->name;
        $this->email = (string) auth()->user()?->email;
    }

    public function send(): void
    {
        if ($this->preview) {
            return;
        }

        $this->validate([
            'role' => [count($this->roles) > 1 ? 'required' : 'nullable', Rule::in($this->roles)],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'portfolio' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string', 'min:20', 'max:3000'],
        ], [
            'role.required' => 'Choose the role you\'re applying for.',
            'message.min' => 'Tell them a little more about yourself and your experience.',
        ]);

        $key = 'job-application:'.$this->shop->id.':'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw ValidationException::withMessages(['message' => 'Too many applications from here. Please try again later, or contact them directly.']);
        }
        RateLimiter::hit($key, 3600);

        $to = $this->shop->email ?: $this->shop->owner?->email;   // as ShopSite::enquiryEmail()
        if ($this->website === '' && $to && ! $this->shop->is_demo) {
            $name = trim($this->name);
            // Only a real web link (their Instagram, say) goes in the email as one.
            $portfolio = ShopSite::webLink($this->portfolio) ?? (ShopSite::instagramUsername($this->portfolio) ? 'https://www.instagram.com/'.ShopSite::instagramUsername($this->portfolio).'/' : null);
            Notification::route('mail', $to)->notify(new ShopJobApplication(
                $this->shop, $name, strtolower(trim($this->email)), trim($this->phone) ?: null,
                $this->role ?: null, $portfolio, trim($this->message),
            ));
            Alerts::forShop($this->shop, "Job application from $name", $this->role ?: null, null, 'briefcase');
        }

        $this->sent = true;
    }
}; ?>

<div>
    @if ($sent)
        <div class="rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-6 text-center text-(--site-text)" role="status">
            <flux:icon.check-circle class="mx-auto size-10 text-(--btn)" />
            <p class="mt-3 text-lg font-semibold">Thanks, {{ Str::before(trim($name), ' ') ?: 'your application is on its way' }}!</p>
            <p class="mt-1 text-(--site-muted)">{{ $shop->name }} will reply to {{ $email }}.</p>
        </div>
    @else
        <form wire:submit="send" class="space-y-5">
            @if (count($roles) > 1)
                <flux:select wire:model="role" label="Applying for" placeholder="Choose a role…">
                    @foreach ($roles as $title)
                        <flux:select.option :value="$title">{{ $title }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="name" label="Your name" autocomplete="name" required maxlength="120" />
                <flux:input wire:model="email" type="email" label="Email" autocomplete="email" required maxlength="255" />
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="phone" type="tel" label="Phone (optional)" autocomplete="tel" maxlength="40" />
                <flux:input wire:model="portfolio" label="Your Instagram or portfolio (optional)" placeholder="@yourname or a link" maxlength="255" />
            </div>
            <flux:textarea wire:model="message" label="About you" rows="5" required maxlength="3000"
                placeholder="Your experience, what you're great at, and when you could start." />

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
                <p class="text-xs text-(--site-muted)">Your application goes to {{ $shop->name }}, who will reply by email. See our <a href="{{ \App\Support\MainSite::route('privacy') }}" class="underline" target="_blank" rel="noopener">privacy policy</a>.</p>
            @endif
        </form>
    @endif
</div>
