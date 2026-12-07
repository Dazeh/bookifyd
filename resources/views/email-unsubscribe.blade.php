<x-layouts.public :full-title="'Email preferences – '.config('app.name')" noindex>
    <div class="mx-auto max-w-lg px-4 py-20 text-center">
        <flux:heading size="xl">{{ $subscribed ? "You're getting updates" : "You're unsubscribed" }}</flux:heading>
        <flux:text class="mt-3">
            @if ($subscribed)
                {{ $user->email }} gets occasional news and updates about {{ config('app.name') }}.
            @else
                {{ $user->email }} won't get news and updates from {{ config('app.name') }}. Booking, account and billing emails still come, because you need those.
            @endif
        </flux:text>

        <form method="POST" action="{{ URL::signedRoute('email.unsubscribe.update', ['user' => $user->id]) }}" class="mt-8">
            @csrf
            <input type="hidden" name="resubscribe" value="{{ $subscribed ? 0 : 1 }}">
            <flux:button type="submit" :variant="$subscribed ? 'danger' : 'primary'">{{ $subscribed ? 'Unsubscribe' : 'Subscribe again' }}</flux:button>
        </form>
    </div>
</x-layouts.public>
