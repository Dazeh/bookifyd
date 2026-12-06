<?php

use App\Models\Shop;
use App\Models\ShopReport;
use App\Models\User;
use App\Notifications\ShopReported;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.public'), Title('Report a business')] class extends Component {
    #[Locked]
    public Shop $shop;

    public string $reason = '';
    public string $details = '';
    public string $name = '';
    public string $email = '';

    /** Left empty by people; bots fill it in. */
    public string $website = '';

    public bool $sent = false;

    public function mount(Shop $shop): void
    {
        $this->shop = $shop;
        $this->name = (string) auth()->user()?->name;
        $this->email = (string) auth()->user()?->email;
    }

    public function send(): void
    {
        $this->validate([
            'reason' => ['required', 'in:'.implode(',', array_keys(ShopReport::REASONS))],
            'details' => ['required', 'string', 'min:10', 'max:3000'],
            'name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
        ], ['reason.required' => 'Choose what the problem is.', 'details.min' => 'Tell us a little more, so we can look into it.']);

        $key = 'report-shop:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['details' => 'Too many reports from here. Please try again later.']);
        }
        RateLimiter::hit($key, 3600);

        if ($this->website === '') {
            $report = ShopReport::create([
                'shop_id' => $this->shop->id,
                'reason' => $this->reason,
                'details' => trim($this->details),
                'reporter_name' => trim($this->name) ?: null,
                'reporter_email' => trim($this->email) ?: null,
            ]);

            $admins = User::where('is_admin', true)->get();
            if ($admins->isNotEmpty()) {
                Notification::send($admins, new ShopReported($report));
            }
        }

        $this->sent = true;
    }

    public function with(): array
    {
        return ['reasons' => ShopReport::REASONS];
    }
}; ?>

<div class="mx-auto max-w-xl px-4 py-16">
    <flux:heading size="xl">Report {{ $shop->name }}</flux:heading>

    @if ($sent)
        <flux:callout icon="check-circle" variant="success" class="mt-6" heading="Thanks, we've got your report">
            <flux:callout.text>We'll look into it. If you left an email address, we may contact you for more details.</flux:callout.text>
        </flux:callout>
        <flux:button class="mt-6" :href="$shop->bookingUrl()" icon="arrow-left">Back to {{ $shop->name }}</flux:button>
    @else
        <flux:text class="mt-2">
            Tell {{ config('app.name') }} about a problem with this business's page, such as a fake business, a scam or content that shouldn't be there.
            For a problem with an appointment, please contact the business first.
        </flux:text>

        <form wire:submit="send" class="mt-8 space-y-5">
            <flux:radio.group wire:model="reason" label="What's the problem?">
                @foreach ($reasons as $value => $label)
                    <flux:radio :value="$value" :label="$label" />
                @endforeach
            </flux:radio.group>
            <flux:textarea wire:model="details" label="Details" rows="5" placeholder="What did you see? Links or dates help." />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="name" label="Your name (optional)" autocomplete="name" />
                <flux:input wire:model="email" label="Your email (optional)" type="email" autocomplete="email" />
            </div>
            <div class="hidden" aria-hidden="true">
                <input type="text" wire:model="website" tabindex="-1" autocomplete="off">
            </div>
            <flux:text class="text-xs">We use these details only to look into your report. See our <flux:link :href="\App\Support\MainSite::route('privacy')">privacy policy</flux:link>.</flux:text>
            <flux:button type="submit" variant="primary">Send report</flux:button>
        </form>
    @endif
</div>
