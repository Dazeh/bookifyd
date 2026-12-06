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

    public string $smsMode = 'off';
    public int $smsAllowance = 100;
    public string $smsSender = 'shop';
    public string $smsPartCost = '4';

    public function mount(): void
    {
        $this->smsMode = TextMessages::mode();
        $this->smsAllowance = TextMessages::allowance();
        $this->smsSender = config('platform.sms_sender') === 'platform' ? 'platform' : 'shop';
        $this->smsPartCost = (string) TextMessages::partCost();

        $this->signupsOpen = (bool) config('platform.signups_open');
        $this->nudges = (bool) config('platform.nudges');
        $this->supportEmail = (string) config('platform.support_email');
    }

    public function save(): void
    {
        $this->validate([
            'supportEmail' => 'nullable|email|max:255',
            'smsMode' => ['required', Rule::in(array_keys(TextMessages::MODES))],
            'smsAllowance' => 'required|integer|min:0|max:10000',
            'smsSender' => ['required', Rule::in(array_keys(TextMessages::SENDERS))],
            'smsPartCost' => ['required', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
        ], ['smsPartCost.regex' => 'Enter the cost in pence, like 4 or 3.5.']);

        $before = [config('platform.signups_open'), config('platform.nudges'), config('platform.support_email'), TextMessages::mode(), TextMessages::allowance(), config('platform.sms_sender')];
        PlatformSettings::set([
            'platform.signups_open' => $this->signupsOpen,
            'platform.nudges' => $this->nudges,
            'platform.support_email' => trim($this->supportEmail),
            'platform.sms' => $this->smsMode,
            'platform.sms_allowance' => $this->smsAllowance,
            'platform.sms_sender' => $this->smsSender,
            'platform.sms_part_cost' => $this->smsPartCost,
        ]);

        $changes = array_filter([
            $before[0] != $this->signupsOpen ? 'new business sign-ups '.($this->signupsOpen ? 'opened' : 'closed') : null,
            $before[1] != $this->nudges ? 'setup reminders '.($this->nudges ? 'on' : 'off') : null,
            $before[2] !== trim($this->supportEmail) ? 'support email changed' : null,
            $before[3] !== $this->smsMode ? 'text reminders: '.strtolower(TextMessages::MODES[$this->smsMode]) : null,
            $before[4] !== $this->smsAllowance ? "texts per shop: {$this->smsAllowance} a month" : null,
            $before[5] !== $this->smsSender ? 'texts sent from: '.strtolower(TextMessages::SENDERS[$this->smsSender]) : null,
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

        <flux:button type="submit" variant="primary">Save</flux:button>
    </form>

    <flux:callout icon="currency-pound" variant="secondary">
        <flux:callout.text>Trial length, grace period and prices are in <flux:link :href="route('admin.pricing')" wire:navigate>Plans &amp; pricing</flux:link>.</flux:callout.text>
    </flux:callout>
</div>
