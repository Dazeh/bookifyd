@props(['shop'])

{{-- How to put a "Book online" button on the shop's Google listing. Visits from the link count as "Google listing" in Insights. --}}
@php($googleLink = $shop->bookingUrl(['ref' => 'gbp']))
<div {{ $attributes->class('space-y-3') }}>
    <div class="flex items-center gap-2">
        <flux:input readonly :value="$googleLink" aria-label="Your booking link for Google" class="flex-1" />
        <x-copy-button icon="clipboard" :text="$googleLink" />
    </div>
    <ol class="list-decimal space-y-1.5 pl-5 text-sm text-zinc-600 dark:text-zinc-300">
        <li>Open your <flux:link href="https://business.google.com/" target="_blank" rel="noopener">Google Business Profile</flux:link>, or search Google for your business name while signed in.</li>
        <li>Choose <strong>Edit profile</strong>, then <strong>Booking</strong> (on some screens it's under <strong>Contact → Appointment links</strong>).</li>
        <li>Paste the link above and save. Google can take a few days to show the button.</li>
    </ol>
    <flux:text class="text-sm">Visits from it show as <strong>Google listing</strong> in Insights, so you can see how many bookings it brings.</flux:text>
    @unless ($shop->is_published)
        <flux:callout icon="information-circle" variant="warning" heading="Make your website live first, so the link works for clients." />
    @endunless
</div>
