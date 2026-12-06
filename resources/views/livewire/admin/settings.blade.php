<?php

use App\Models\ActivityLog;
use App\Support\PlatformSettings;
use Flux\Flux;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('Settings')] class extends Component {
    public bool $signupsOpen = true;
    public bool $nudges = false;
    public string $supportEmail = '';

    public function mount(): void
    {
        $this->signupsOpen = (bool) config('platform.signups_open');
        $this->nudges = (bool) config('platform.nudges');
        $this->supportEmail = (string) config('platform.support_email');
    }

    public function save(): void
    {
        $this->validate(['supportEmail' => 'nullable|email|max:255']);

        $before = [config('platform.signups_open'), config('platform.nudges'), config('platform.support_email')];
        PlatformSettings::set([
            'platform.signups_open' => $this->signupsOpen,
            'platform.nudges' => $this->nudges,
            'platform.support_email' => trim($this->supportEmail),
        ]);

        $changes = array_filter([
            $before[0] != $this->signupsOpen ? 'new business sign-ups '.($this->signupsOpen ? 'opened' : 'closed') : null,
            $before[1] != $this->nudges ? 'setup reminders '.($this->nudges ? 'on' : 'off') : null,
            $before[2] !== trim($this->supportEmail) ? 'support email changed' : null,
        ]);
        if ($changes) {
            ActivityLog::record('admin.settings', 'Platform settings: '.implode(', ', $changes));
        }

        Flux::toast('Settings saved.', variant: 'success');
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

        <flux:button type="submit" variant="primary">Save</flux:button>
    </form>

    <flux:callout icon="currency-pound" variant="secondary">
        <flux:callout.text>Trial length, grace period and prices are in <flux:link :href="route('admin.pricing')" wire:navigate>Plans &amp; pricing</flux:link>.</flux:callout.text>
    </flux:callout>
</div>
