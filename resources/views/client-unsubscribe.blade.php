<x-layouts.public :title="'Email preferences – '.$customer->shop->name" noindex>
    <div class="mx-auto max-w-lg px-4 py-20 text-center">
        <flux:heading size="xl">{{ $subscribed ? "You're getting follow-up emails" : "You won't get follow-up emails" }}</flux:heading>
        <flux:text class="mt-3">
            @if ($subscribed)
                {{ $customer->shop->name }} sometimes emails {{ $customer->email }} after a visit: to ask how it went, or when it's time to book again.
            @else
                {{ $customer->shop->name }} won't send {{ $customer->email }} review requests or "time to book again" emails. Booking confirmations and reminders still come, because you need those.
            @endif
        </flux:text>

        <form method="POST" action="{{ URL::signedRoute('client.unsubscribe.update', $customer) }}" class="mt-8">
            @csrf
            <input type="hidden" name="resubscribe" value="{{ $subscribed ? 0 : 1 }}">
            <flux:button type="submit" :variant="$subscribed ? 'danger' : 'primary'">{{ $subscribed ? 'Stop these emails' : 'Start them again' }}</flux:button>
        </form>

        <flux:link :href="$customer->shop->bookingUrl()" class="mt-8 inline-block text-sm">Go to {{ $customer->shop->name }}</flux:link>
    </div>
</x-layouts.public>
