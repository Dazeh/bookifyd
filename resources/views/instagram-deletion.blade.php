<x-layouts.public :full-title="'Instagram data deleted – '.config('app.name')" noindex>
    <div class="mx-auto max-w-lg px-4 py-20 text-center">
        <flux:heading size="xl">Your Instagram data has been deleted</flux:heading>
        <flux:text class="mt-3">
            {{ config('app.name') }} has deleted the Instagram connection and access token it held for your account. Reels already
            added to a business's website stop playing in our player; only a link to them on Instagram remains.
        </flux:text>
        <flux:text class="mt-3 text-sm">Confirmation code: <span class="font-mono">{{ $code }}</span></flux:text>
    </div>
</x-layouts.public>
