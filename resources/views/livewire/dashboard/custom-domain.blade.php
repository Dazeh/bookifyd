<?php

use App\Models\Shop;
use App\Services\CustomDomains;
use App\Support\CurrentShop;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

/** The website builder's "Your own domain" card: add a domain, see what DNS record to make, check it. */
new class extends Component {
    public string $domain = '';

    #[Computed]
    public function shop(): Shop
    {
        return CurrentShop::getOrFail();
    }

    public function mount(): void
    {
        $this->domain = (string) $this->shop->custom_domain;
    }

    public function save(CustomDomains $domains): void
    {
        $this->resetErrorBag();
        $domain = CustomDomains::normalise($this->domain);

        if (! $domain) {
            $this->addError('domain', 'Enter a domain you own, like www.yourbusiness.co.uk.');

            return;
        }
        if (CustomDomains::isApex($domain)) {
            $this->addError('domain', 'Use www.'.$domain.' (the www. version). A domain without www. can\'t point here on its own: we\'ll show you how to forward it below.');
            $this->domain = 'www.'.$domain;

            return;
        }
        if (Shop::where('custom_domain', $domain)->whereKeyNot($this->shop->id)->exists()) {
            $this->addError('domain', 'That domain is already used by another business on '.config('app.name').'.');

            return;
        }

        $domains->set($this->shop, $domain);
        $this->domain = $domain;
        unset($this->shop);
        $this->check($domains, quiet: true);
    }

    public function check(CustomDomains $domains, bool $quiet = false): void
    {
        $shop = $this->shop;
        $ok = $domains->check($shop);
        unset($this->shop);

        if ($ok) {
            Flux::toast(variant: 'success', text: 'Your website is live at '.$shop->custom_domain.'.');
        } elseif (! $quiet) {
            Flux::toast(variant: 'warning', text: 'Not ready yet. See the note below.');
        }
    }

    public function remove(CustomDomains $domains): void
    {
        $domains->set($this->shop, null);
        $this->domain = '';
        unset($this->shop);
        Flux::toast(text: 'Removed. Your website is back on '.preg_replace('#^https?://#', '', rtrim($this->shop->bookingUrl(), '/')).'.');
    }
}; ?>

@php
    $shop = $this->shop;
    $target = config('booking.custom_domain_target');
    $host = $shop->custom_domain ? \Illuminate\Support\Str::before($shop->custom_domain, '.') : 'www';
    $apex = $shop->custom_domain ? \Illuminate\Support\Str::after($shop->custom_domain, '.') : null;
@endphp

<div class="space-y-3 rounded-xl bg-zinc-100 p-4 dark:bg-white/5">
    <div>
        <flux:heading size="lg">Your own domain</flux:heading>
        <flux:text class="mt-1 text-sm">Use a web address you own, like <strong>www.yourbusiness.co.uk</strong>, instead of {{ preg_replace('#^https?://#', '', rtrim(\App\Services\CustomDomains::withoutRewriting(fn () => $shop->bookingUrl()), '/')) }}. Links in your emails and texts switch to it too, and the old address forwards there.</flux:text>
    </div>

    @if ($shop->custom_domain_verified_at)
        <flux:callout icon="check-circle" color="green">
            <flux:callout.heading>Live at <a href="https://{{ $shop->custom_domain }}" target="_blank" rel="noopener" class="underline">{{ $shop->custom_domain }}</a></flux:callout.heading>
            @if ($shop->custom_domain_error)
                <flux:callout.text>{{ $shop->custom_domain_error }}</flux:callout.text>
            @endif
        </flux:callout>
        <div class="flex flex-wrap gap-2">
            <flux:button size="sm" wire:click="check" icon="arrow-path">Check again</flux:button>
            <flux:button size="sm" variant="ghost" wire:click="remove" wire:confirm="Stop using {{ $shop->custom_domain }}? Your website goes back to its {{ config('app.name') }} address.">Stop using it</flux:button>
        </div>
    @else
        <form wire:submit="save" class="flex flex-wrap items-start gap-2">
            <div class="min-w-60 flex-1">
                <flux:input wire:model="domain" placeholder="www.yourbusiness.co.uk" aria-label="Your domain" />
                <flux:error name="domain" />
            </div>
            <flux:button type="submit" variant="primary">{{ $shop->custom_domain ? 'Change' : 'Use this domain' }}</flux:button>
        </form>

        @if ($shop->custom_domain)
            <div class="space-y-3 rounded-lg bg-white p-4 text-sm dark:bg-zinc-900">
                <p class="font-medium">Add this record where you bought your domain (GoDaddy, 123 Reg, IONOS, Namecheap…), under DNS settings:</p>
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="text-xs uppercase text-zinc-500"><tr><th class="py-1 pr-4">Type</th><th class="py-1 pr-4">Name / Host</th><th class="py-1">Value / Points to</th></tr></thead>
                        <tbody class="font-mono">
                            <tr>
                                <td class="py-1 pr-4">CNAME</td>
                                <td class="py-1 pr-4">{{ $host }}</td>
                                <td class="py-1"><span class="inline-flex items-center gap-1">{{ $target }} <x-copy-button :text="$target" /></span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="text-zinc-600 dark:text-zinc-400">If there's already a record for <strong>{{ $host }}</strong>, change it to this. To send <strong>{{ $apex }}</strong> (without www.) to your website too, turn on "forwarding" for it to https://{{ $shop->custom_domain }}.</p>
                @if ($shop->custom_domain_error)
                    <flux:callout icon="clock" color="amber" class="text-sm"><flux:callout.text>{{ $shop->custom_domain_error }}</flux:callout.text></flux:callout>
                @endif
                <div class="flex flex-wrap items-center gap-2">
                    <flux:button size="sm" variant="primary" wire:click="check" icon="arrow-path">Check now</flux:button>
                    <flux:button size="sm" variant="ghost" wire:click="remove">Remove</flux:button>
                    <flux:text class="text-xs">We also check every hour, and switch it on as soon as it's ready.</flux:text>
                </div>
            </div>
        @endif
    @endif
</div>
