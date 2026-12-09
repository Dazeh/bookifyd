{{-- Reels section: connect Instagram and choose reels from it. Needs $items (the section's reels). --}}
{{-- Shown when Instagram is on for this shop, or it's already connected (so it can still be disconnected). --}}
@php($account = $this->instagram)
@if (\App\Services\Instagram::availableTo($this->shop) || ($account && \App\Services\Instagram::configured()))
    <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" x-data="{ choosing: false }">
        @if (! $account)
            <div class="flex items-start gap-3">
                <svg class="mt-0.5 size-5 shrink-0 text-[#d62976]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4.5"/><circle cx="17.5" cy="6.5" r="0.75" fill="currentColor" stroke="none"/></svg>
                <div class="min-w-0 flex-1">
                    <div class="text-sm font-medium text-zinc-800 dark:text-white">Connect your Instagram</div>
                    <flux:text class="text-xs">Pick reels straight from your account. They play in your own player, start straight away and have no Instagram frame. Needs a Business or Creator account.</flux:text>
                    <flux:button size="sm" variant="primary" class="mt-2" :href="route('dashboard.instagram.connect')">Connect Instagram</flux:button>
                </div>
            </div>
        @else
            <div class="flex items-center gap-3">
                <svg class="size-5 shrink-0 text-[#d62976]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4.5"/><circle cx="17.5" cy="6.5" r="0.75" fill="currentColor" stroke="none"/></svg>
                <div class="min-w-0 flex-1 text-sm">
                    <span class="font-medium text-zinc-800 dark:text-white">{{ '@'.$account->username }}</span>
                    <span class="text-zinc-500">connected</span>
                </div>
                <flux:button size="xs" variant="ghost" wire:click="disconnectInstagram" wire:confirm="Disconnect Instagram? Reels you chose from it will play as Instagram embeds instead.">Disconnect</flux:button>
            </div>

            @if ($account->isExpired() || $account->error)
                <flux:callout variant="warning" icon="exclamation-triangle" class="mt-2 !py-2">
                    <flux:callout.text>
                        Instagram isn't answering for this account{{ $account->isExpired() ? ' (the connection has expired)' : '' }}, so your reels play as Instagram embeds for now.
                        <flux:link :href="route('dashboard.instagram.connect')">Connect again</flux:link>
                    </flux:callout.text>
                </flux:callout>
            @endif

            @php($chosen = collect($items)->pluck('media')->filter()->all())
            @if ($media = $this->instagramMedia)
                <flux:button size="sm" class="mt-3 w-full" icon="plus" x-on:click="choosing = ! choosing">
                    <span x-text="choosing ? 'Done choosing' : 'Choose reels from Instagram'"></span>
                </flux:button>
                <div x-show="choosing" x-cloak class="mt-3 grid max-h-96 grid-cols-3 gap-2 overflow-y-auto">
                    @foreach ($media as $mediaId => $m)
                        @php($picked = in_array((string) $mediaId, $chosen, true))
                        <button type="button" wire:key="ig-{{ $mediaId }}" wire:click="addInstagramReel('{{ $mediaId }}')" @disabled($picked)
                            class="group relative aspect-[9/16] overflow-hidden rounded-md bg-zinc-100 dark:bg-zinc-800" title="{{ $m['caption'] }}">
                            @if ($m['poster'])
                                <img src="{{ $m['poster'] }}" alt="" loading="lazy" class="size-full object-cover transition group-hover:scale-105" />
                            @endif
                            @if ($picked)
                                <span class="absolute inset-0 flex items-center justify-center bg-black/50 text-white"><flux:icon.check class="size-6" /></span>
                            @else
                                <span class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent p-1.5 text-left text-[10px] leading-tight text-white line-clamp-2">{{ $m['caption'] }}</span>
                            @endif
                        </button>
                    @endforeach
                </div>
            @elseif (! $account->error && ! $account->isExpired())
                <flux:text class="mt-2 text-xs">No videos found on {{ '@'.$account->username }} yet. Post a reel, then come back.</flux:text>
            @endif
        @endif
    </div>
    <flux:text class="text-xs">Or paste links below, from any public Instagram or TikTok account.</flux:text>
@endif
