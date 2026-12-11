<?php

use App\Models\ActivityLog;
use App\Services\Sms;
use App\Support\PlatformSettings;
use App\Support\TextMessages;
use Illuminate\Validation\Rule;
use Flux\Flux;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('Settings')] class extends Component {
    public bool $signupsOpen = true;
    public bool $nudges = false;
    public string $supportEmail = '';
    public string $signupAlerts = 'all';

    public string $smsMode = 'off';
    public int $smsAllowance = 100;
    public string $smsSender = 'shop';
    public string $smsPartCost = '4';
    public string $instagramMode = 'chosen';
    public bool $vouchers = false;

    public string $homeTitle = '';
    public string $homeDescription = '';
    public string $exploreTitle = '';
    public string $exploreDescription = '';

    public function mount(): void
    {
        $this->smsMode = TextMessages::mode();
        $this->smsAllowance = TextMessages::allowance();
        $this->smsSender = config('platform.sms_sender') === 'platform' ? 'platform' : 'shop';
        $this->smsPartCost = (string) TextMessages::partCost();
        $this->instagramMode = \App\Services\Instagram::mode();
        $this->vouchers = \App\Services\GiftVouchers::enabled();

        $this->signupsOpen = (bool) config('platform.signups_open');
        $this->nudges = (bool) config('platform.nudges');
        $this->supportEmail = (string) config('platform.support_email');
        $this->signupAlerts = array_key_exists((string) config('platform.signup_alerts'), \App\Support\SignupAlerts::MODES) ? config('platform.signup_alerts') : 'all';

        $this->homeTitle = (string) config('seo.home_title');
        $this->homeDescription = (string) config('seo.home_description');
        $this->exploreTitle = (string) config('seo.explore_title');
        $this->exploreDescription = (string) config('seo.explore_description');
    }

    /** Search engine titles and descriptions. Blank ones go back to the built-in wording. */
    public function saveSeo(): void
    {
        $this->validate([
            'homeTitle' => 'nullable|string|max:120',
            'homeDescription' => 'nullable|string|max:300',
            'exploreTitle' => 'nullable|string|max:120',
            'exploreDescription' => 'nullable|string|max:300',
        ]);

        foreach (['homeTitle', 'homeDescription', 'exploreTitle', 'exploreDescription'] as $field) {
            $this->{$field} = trim(preg_replace('/\s+/', ' ', $this->{$field}));
        }
        PlatformSettings::set([
            'seo.home_title' => $this->homeTitle,
            'seo.home_description' => $this->homeDescription,
            'seo.explore_title' => $this->exploreTitle,
            'seo.explore_description' => $this->exploreDescription,
        ]);
        ActivityLog::record('admin.settings', 'Search engine titles and descriptions changed');

        Flux::toast('Saved. Search engines pick up changes the next time they visit.', variant: 'success');
    }

    public function save(): void
    {
        $this->validate([
            'supportEmail' => 'nullable|email|max:255',
            'signupAlerts' => ['required', Rule::in(array_keys(\App\Support\SignupAlerts::MODES))],
            'smsMode' => ['required', Rule::in(array_keys(TextMessages::MODES))],
            'smsAllowance' => 'required|integer|min:0|max:10000',
            'smsSender' => ['required', Rule::in(array_keys(TextMessages::SENDERS))],
            'smsPartCost' => ['required', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            'instagramMode' => ['required', Rule::in(array_keys(\App\Services\Instagram::MODES))],
        ], ['smsPartCost.regex' => 'Enter the cost in pence, like 4 or 3.5.']);

        $before = [config('platform.signups_open'), config('platform.nudges'), config('platform.support_email'), TextMessages::mode(), TextMessages::allowance(), config('platform.sms_sender'), \App\Services\Instagram::mode(), \App\Services\GiftVouchers::enabled(), config('platform.signup_alerts')];
        PlatformSettings::set([
            'platform.signups_open' => $this->signupsOpen,
            'platform.nudges' => $this->nudges,
            'platform.support_email' => trim($this->supportEmail),
            'platform.signup_alerts' => $this->signupAlerts,
            'platform.sms' => $this->smsMode,
            'platform.sms_allowance' => $this->smsAllowance,
            'platform.sms_sender' => $this->smsSender,
            'platform.sms_part_cost' => $this->smsPartCost,
            'platform.instagram' => $this->instagramMode,
            'platform.vouchers' => $this->vouchers,
        ]);

        $changes = array_filter([
            $before[0] != $this->signupsOpen ? 'new business sign-ups '.($this->signupsOpen ? 'opened' : 'closed') : null,
            $before[1] != $this->nudges ? 'setup reminders '.($this->nudges ? 'on' : 'off') : null,
            $before[2] !== trim($this->supportEmail) ? 'support email changed' : null,
            $before[3] !== $this->smsMode ? 'text reminders: '.strtolower(TextMessages::MODES[$this->smsMode]) : null,
            $before[4] !== $this->smsAllowance ? "texts per shop: {$this->smsAllowance} a month" : null,
            $before[5] !== $this->smsSender ? 'texts sent from: '.strtolower(TextMessages::SENDERS[$this->smsSender]) : null,
            $before[6] !== $this->instagramMode ? 'connecting Instagram: '.strtolower(\App\Services\Instagram::MODES[$this->instagramMode]) : null,
            $before[7] !== $this->vouchers ? 'gift vouchers '.($this->vouchers ? 'on' : 'off') : null,
            $before[8] !== $this->signupAlerts ? 'sign-up emails: '.strtolower(\App\Support\SignupAlerts::MODES[$this->signupAlerts]) : null,
        ]);
        if ($changes) {
            ActivityLog::record('admin.settings', 'Platform settings: '.implode(', ', $changes));
        }

        Flux::toast('Settings saved.', variant: 'success');
    }

    public function with(Sms $sms): array
    {
        return ['twilioReady' => $sms->configured() && filled(config('services.twilio.from'))];
    }
}; ?>

<div class="max-w-2xl space-y-8">
    <div>
        <flux:heading size="xl">Settings</flux:heading>
        <flux:subheading>Platform-wide switches. They take effect straight away, without editing the server's .env file.</flux:subheading>
    </div>

    <form wire:submit="save" class="space-y-6 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700">
        <flux:switch wire:model="signupsOpen" label="New businesses can sign up"
            description="Switch off to stop new shops being created, for example while you fix something. People can still create an account and book; existing shops aren't affected." />

        <flux:separator variant="subtle" />

        <flux:switch wire:model="nudges" label="Send setup reminders"
            description="Owners of shops that still aren't published 3 days after signing up get one email listing what's left to do. Sent at 10am. Owners who unsubscribed from updates don't get it." />

        <flux:separator variant="subtle" />

        <flux:input wire:model="supportEmail" type="email" label="Support email" description="Where shops can get help. Shown to suspended shops." placeholder="help@example.com" />

        <flux:separator variant="subtle" />

        <flux:radio.group wire:model="signupAlerts" label="Email me when someone signs up" description="Sent to owner admins, with their name, email and how they signed up.">
            @foreach (\App\Support\SignupAlerts::MODES as $value => $label)
                <flux:radio :value="$value" :label="$label" />
            @endforeach
        </flux:radio.group>

        <flux:separator variant="subtle" />

        <div class="space-y-4">
            <div>
                <flux:heading>Text message reminders</flux:heading>
                <flux:text class="mt-1 text-sm">A text the day before each appointment, as well as the email, sent through Twilio. Clients can untick it when they book. See what's sent, and roughly what it costs, in <flux:link :href="route('admin.texts')" wire:navigate>Texts</flux:link>.</flux:text>
            </div>

            @unless ($twilioReady)
                <flux:callout variant="warning" icon="exclamation-triangle" heading="Twilio isn't set up yet">
                    <flux:callout.text>Add TWILIO_SID, TWILIO_TOKEN and TWILIO_FROM to the server's .env file. Until then no texts are sent, whatever this says.</flux:callout.text>
                </flux:callout>
            @endunless

            <flux:radio.group wire:model.live="smsMode" label="Who can send them">
                @foreach (TextMessages::MODES as $value => $label)
                    <flux:radio :value="$value" :label="$label"
                        :description="match ($value) { 'off' => 'No texts are sent.', 'chosen' => 'Turn them on for a shop from its page (Shops → the shop → Controls). Good for trying it with a few shops first.', 'all' => 'Every shop gets them. Owners can still switch them off in their settings.' }" />
                @endforeach
            </flux:radio.group>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input type="number" min="0" wire:model="smsAllowance" label="Texts per shop each month" description="Included in the plan. Past it, reminders go by email only." />
                <flux:input wire:model="smsPartCost" label="Cost of one text, in pence" description="Only for the cost estimates in Texts. Check Twilio's price for the UK." />
            </div>

            <flux:select wire:model="smsSender" label="Texts come from">
                @foreach (TextMessages::SENDERS as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:text class="text-sm">With each shop's name, clients see "CutMe" rather than a number, and can't reply. Owners can change the name in their settings. Some countries, including Ireland, need sender names registered first, or texts may be flagged as spam.</flux:text>
        </div>

        <flux:separator variant="subtle" />

        <flux:switch wire:model="vouchers" label="Gift vouchers"
            description="Shops with Stripe connected can sell gift vouchers on their website, and clients can use them when booking. Turned off, nothing new is sold or used online; vouchers already sold can still be marked off in the shop." />

        <flux:separator variant="subtle" />

        <flux:radio.group wire:model="instagramMode" label="Who can connect Instagram for reels">
            @foreach (\App\Services\Instagram::MODES as $value => $label)
                <flux:radio :value="$value" :label="$label"
                    :description="$value === 'chosen' ? 'Turn it on for a shop from its page (Shops → the shop → Controls). Until Meta approves the app, only people with a role on it can log in.' : 'Every shop sees Connect Instagram in the website builder. Choose this once Meta has approved the app and it is Live.'" />
            @endforeach
        </flux:radio.group>

        <flux:button type="submit" variant="primary">Save</flux:button>
    </form>

    {{-- Search engines --}}
    @php
        $app = config('app.name');
        $defaults = [
            'homeTitle' => $app.' – Book local appointments online',
            'homeDescription' => \App\Support\StructuredData::DEFAULT_DESCRIPTION,
            'exploreTitle' => 'Explore local businesses · '.$app,
            'exploreDescription' => "Find barbers, hair and nail salons, beauty studios and personal trainers near you, and book online with $app.",
        ];
        $pages = [
            ['Homepage', 'homeTitle', 'homeDescription', \App\Support\MainSite::url('/')],
            ['Explore page', 'exploreTitle', 'exploreDescription', \App\Support\MainSite::route('explore')],
        ];
    @endphp
    <form wire:submit="saveSeo" class="space-y-6 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700">
        <div>
            <flux:heading>Search engines</flux:heading>
            <flux:text class="mt-1 text-sm">The title and description Google shows for your main pages, also used when a link is shared. Leave a box empty to use the wording shown in it. Shops set their own in their website settings.</flux:text>
        </div>

        @foreach ($pages as [$label, $titleField, $descField, $url])
            <div class="space-y-3" wire:key="seo-{{ $titleField }}">
                <flux:heading size="sm">{{ $label }}</flux:heading>
                <flux:field>
                    <flux:label badge="{{ mb_strlen($this->{$titleField}) }}/60">Title</flux:label>
                    <flux:input wire:model.live.debounce.300ms="{{ $titleField }}" :placeholder="$defaults[$titleField]" />
                    <flux:error :name="$titleField" />
                </flux:field>
                <flux:field>
                    <flux:label badge="{{ mb_strlen($this->{$descField}) }}/160">Description</flux:label>
                    <flux:textarea wire:model.live.debounce.300ms="{{ $descField }}" rows="2" :placeholder="$defaults[$descField]" />
                    <flux:error :name="$descField" />
                </flux:field>

                {{-- Roughly how it looks in Google --}}
                <div class="rounded-lg border border-zinc-200 bg-white p-4 font-sans dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="truncate text-xs text-zinc-500">{{ preg_replace('#^https?://#', '', rtrim($url, '/')) }}</div>
                    <div class="mt-1 truncate text-lg leading-snug text-[#1a0dab] dark:text-[#8ab4f8]">{{ Str::limit($this->{$titleField} ?: $defaults[$titleField], 62) }}</div>
                    <div class="mt-1 line-clamp-2 text-sm text-zinc-600 dark:text-zinc-400">{{ Str::limit($this->{$descField} ?: $defaults[$descField], 162) }}</div>
                </div>
            </div>
            @unless ($loop->last)<flux:separator variant="subtle" />@endunless
        @endforeach

        <flux:button type="submit" variant="primary">Save</flux:button>
    </form>

    <flux:callout icon="currency-pound" variant="secondary">
        <flux:callout.text>Trial length, grace period and prices are in <flux:link :href="route('admin.pricing')" wire:navigate>Plans &amp; pricing</flux:link>.</flux:callout.text>
    </flux:callout>
</div>
