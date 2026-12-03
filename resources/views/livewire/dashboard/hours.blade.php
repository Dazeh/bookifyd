<?php

use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Title('Opening hours')] class extends Component {}; ?>

<div class="grid gap-10 xl:grid-cols-[1fr_420px]">
    <section>
        <flux:heading size="xl">Opening hours</flux:heading>
        <flux:subheading class="mb-6">Team members follow these hours unless you give them their own rota.</flux:subheading>
        <livewire:dashboard.hours-editor />
    </section>

    <section>
        <flux:heading size="lg">Closures & bank holidays</flux:heading>
        <flux:subheading class="mb-6">No one can be booked while the shop is closed.</flux:subheading>
        <livewire:dashboard.time-off />
    </section>
</div>
