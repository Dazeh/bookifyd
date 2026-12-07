<?php

use App\Models\User;
use App\Notifications\ContactMessage;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.public'), Title('Contact us')] class extends Component {
    public string $name = '';
    public string $email = '';

    #[Url]
    public string $topic = '';

    public string $message = '';

    /** Left empty by people; bots fill it in. */
    public string $website = '';

    public bool $sent = false;

    public function mount(): void
    {
        $this->name = (string) auth()->user()?->name;
        $this->email = (string) auth()->user()?->email;
        if (! isset(ContactMessage::TOPICS[$this->topic])) {
            $this->topic = '';
        }
    }

    public function send(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'topic' => ['required', Rule::in(array_keys(ContactMessage::TOPICS))],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ], [
            'topic.required' => 'Choose what your message is about.',
            'message.min' => 'Tell us a little more, so we can help.',
        ]);

        $key = 'contact:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['message' => 'Too many messages from here. Please try again in an hour, or email us.']);
        }
        RateLimiter::hit($key, 3600);

        if ($this->website === '') {
            $note = new ContactMessage(trim($this->name), strtolower(trim($this->email)), $this->topic, trim($this->message));

            // The support inbox (admin → Settings); without one, the platform admins.
            if ($inbox = config('platform.support_email')) {
                Notification::route('mail', $inbox)->notify($note);
            } elseif (($admins = User::where('is_admin', true)->get())->isNotEmpty()) {
                Notification::send($admins, $note);
            }
        }

        $this->sent = true;
    }

    public function with(): array
    {
        return ['topics' => ContactMessage::TOPICS, 'inbox' => config('platform.support_email')];
    }
}; ?>

<div>
    <section class="bg-mist text-ink dark:bg-ink dark:text-white">
        <div class="mx-auto max-w-5xl px-4 py-14 sm:py-16">
            <p class="text-sm font-semibold text-brand dark:text-brand-light">Contact</p>
            <h1 class="mt-2 text-4xl font-extrabold tracking-tight sm:text-5xl">Get in touch</h1>
            <p class="mt-4 max-w-2xl text-lg text-ink/70 dark:text-white/70">Questions about {{ config('app.name') }}, setting up your business, or your account? Send us a message and we'll get back to you, usually within a working day.</p>
        </div>
    </section>

    <div class="mx-auto grid max-w-5xl gap-10 px-4 py-14 lg:grid-cols-[1fr_20rem]">
        <div>
            @if ($sent)
                <div class="rounded-2xl border border-brand/20 bg-mist p-8 text-center dark:border-white/10 dark:bg-white/5">
                    <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-brand text-white"><flux:icon.check class="size-6" /></span>
                    <h2 class="mt-4 text-2xl font-bold">Message sent</h2>
                    <p class="mt-2 text-zinc-600 dark:text-zinc-300">Thanks, {{ Str::before($name, ' ') }}. We'll reply to <strong>{{ $email }}</strong>.</p>
                    <flux:button class="mt-6" :href="\App\Support\MainSite::url()">Back to the homepage</flux:button>
                </div>
            @else
                <form wire:submit="send" class="space-y-5">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <flux:input wire:model="name" label="Your name" required autocomplete="name" />
                        <flux:input wire:model="email" label="Email" type="email" required autocomplete="email" />
                    </div>

                    <flux:radio.group wire:model.live="topic" label="What's it about?" variant="cards" class="grid gap-3 sm:grid-cols-2">
                        @foreach ($topics as $value => $label)
                            <flux:radio :value="$value" :label="$label" />
                        @endforeach
                    </flux:radio.group>

                    @if ($topic === 'booking')
                        <flux:callout icon="information-circle" variant="secondary">
                            <flux:callout.text>
                                To change or cancel an appointment, use the link in your confirmation email.
                                @auth
                                    You can also do it in <flux:link :href="\App\Support\MainSite::route('my-bookings')">My bookings</flux:link>.
                                @endauth
                                For questions about the appointment itself, the salon can help best: their phone number is on their booking page.
                            </flux:callout.text>
                        </flux:callout>
                    @endif

                    <flux:textarea wire:model="message" label="Message" rows="6" required />

                    {{-- Honeypot: hidden from people, tempting to bots --}}
                    <div class="hidden" aria-hidden="true">
                        <label>Website <input type="text" wire:model="website" tabindex="-1" autocomplete="off"></label>
                    </div>

                    <div class="flex flex-wrap items-center gap-4">
                        <flux:button type="submit" variant="primary">Send message</flux:button>
                        <flux:text class="text-sm">We only use your details to reply. See our <flux:link :href="\App\Support\MainSite::route('privacy')">privacy policy</flux:link>.</flux:text>
                    </div>
                </form>
            @endif
        </div>

        <aside class="space-y-4">
            @if ($inbox)
                <div class="rounded-2xl border border-zinc-200 p-5 dark:border-zinc-700">
                    <flux:icon.envelope class="size-5 text-brand dark:text-brand-light" />
                    <h2 class="mt-3 font-semibold">Email us</h2>
                    <flux:link class="mt-1 block break-all text-sm" href="mailto:{{ $inbox }}">{{ $inbox }}</flux:link>
                </div>
            @endif
            <div class="rounded-2xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:icon.building-storefront class="size-5 text-brand dark:text-brand-light" />
                <h2 class="mt-3 font-semibold">Thinking of joining?</h2>
                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">See what's included and what it costs.</p>
                <flux:link class="mt-2 inline-block text-sm" :href="\App\Support\MainSite::url('/#pricing')">Pricing</flux:link>
            </div>
            <div class="rounded-2xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:icon.calendar-days class="size-5 text-brand dark:text-brand-light" />
                <h2 class="mt-3 font-semibold">Booked an appointment?</h2>
                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Change or cancel it from your confirmation email, or in My bookings.</p>
                <flux:link class="mt-2 inline-block text-sm" :href="\App\Support\MainSite::route('my-bookings')">My bookings</flux:link>
            </div>
        </aside>
    </div>
</div>
