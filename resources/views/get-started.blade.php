<x-layouts.app :title="'Welcome'">
    <div class="mx-auto max-w-3xl py-8">
        <flux:heading size="xl">Welcome, {{ auth()->user()->name }}</flux:heading>
        <flux:subheading>What would you like to do?</flux:subheading>

        <div class="mt-8 grid gap-4 sm:grid-cols-2">
            <a href="{{ route('explore') }}" wire:navigate class="rounded-xl border border-zinc-200 p-6 hover:border-zinc-400 dark:border-zinc-700">
                <flux:icon.magnifying-glass class="size-8 text-violet-500" />
                <h2 class="mt-4 text-lg font-semibold">Book an appointment</h2>
                <p class="mt-1 text-sm text-zinc-500">Find a barber, hair or nail salon and book a time that suits you.</p>
            </a>
            <a href="{{ route('shop.create') }}" wire:navigate class="rounded-xl border border-zinc-200 p-6 hover:border-zinc-400 dark:border-zinc-700">
                <flux:icon.building-storefront class="size-8 text-violet-500" />
                <h2 class="mt-4 text-lg font-semibold">Set up my business</h2>
                <p class="mt-1 text-sm text-zinc-500">Create your shop, add your team and services, and start taking bookings.</p>
            </a>
        </div>

        <div class="mt-6">
            <flux:button variant="ghost" icon="calendar" :href="route('my-bookings')" wire:navigate>View my bookings</flux:button>
        </div>
    </div>
</x-layouts.app>
