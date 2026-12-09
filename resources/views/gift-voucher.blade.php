@php
    $shop = $voucher->shop;
    $site = $shop->site();
    $amount = $shop->formatMoney($voucher->amount);
@endphp
<x-layouts.public :full-title="$amount.' gift voucher – '.$shop->name" noindex>
    <style>@media print { header, footer, .no-print { display: none !important; } body { background: #fff !important; } }</style>
    <div class="mx-auto max-w-xl px-4 py-12 sm:py-16" style="{{ $site->cssVariables() }}">
        @if ($thanks)
            <div class="no-print mb-8 text-center">
                @if ($voucher->status === \App\Models\GiftVoucher::PENDING)
                    <flux:heading size="xl">Finishing your payment…</flux:heading>
                    <flux:text class="mt-2">Stripe is confirming it. This page will show your voucher in a moment, and we'll email it too.</flux:text>
                    <meta http-equiv="refresh" content="5">
                @else
                    <flux:heading size="xl">Thank you!</flux:heading>
                    <flux:text class="mt-2">
                        Your voucher is ready{{ $voucher->recipient_email ? ', and we\'ve emailed it to '.$voucher->recipient_name : '' }}.
                        A copy is on its way to {{ $voucher->buyer_email }}.
                    </flux:text>
                @endif
            </div>
        @endif

        @if ($voucher->status !== \App\Models\GiftVoucher::PENDING)
            {{-- The gift card, in the shop's button colour. --}}
            <div class="relative overflow-hidden rounded-2xl bg-(--btn) p-6 text-(--btn-fg) shadow-xl sm:p-8 print:shadow-none" style="-webkit-print-color-adjust: exact; print-color-adjust: exact;">
                <span class="pointer-events-none absolute -bottom-16 -right-12 size-56 rounded-full bg-current opacity-10" aria-hidden="true"></span>
                <span class="pointer-events-none absolute -right-6 -top-20 size-40 rounded-full bg-current opacity-[0.07]" aria-hidden="true"></span>
                <div class="relative flex items-start justify-between gap-4">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-widest opacity-80">Gift voucher</div>
                        <div class="mt-1 text-xl font-semibold">{{ $shop->name }}</div>
                    </div>
                    <flux:icon.gift class="size-8 shrink-0 opacity-90" />
                </div>
                <div class="relative mt-8 text-5xl font-bold tracking-tight sm:text-6xl">{{ $amount }}</div>
                @if ($voucher->recipient_name)
                    <div class="relative mt-4 text-sm opacity-90">For {{ $voucher->recipient_name }}, from {{ $voucher->buyer_name }}</div>
                @endif
                @if ($voucher->message)
                    <p class="relative mt-3 whitespace-pre-line text-base italic opacity-95">“{{ $voucher->message }}”</p>
                @endif
                <div class="relative mt-8 flex flex-wrap items-end justify-between gap-4 border-t border-current/20 pt-4">
                    <div>
                        <div class="text-[11px] uppercase tracking-wider opacity-75">Code</div>
                        <div class="font-mono text-xl font-semibold tracking-wider">{{ $voucher->displayCode() }}</div>
                    </div>
                    <div class="text-right text-xs opacity-80">Valid until {{ $voucher->expires_at?->timezone($shop->timezone)->format('j F Y') }}</div>
                </div>
            </div>

            <div class="mt-6 space-y-2 text-center text-sm text-zinc-600 dark:text-zinc-400">
                @if ($problem = $voucher->problem())
                    <p class="font-medium text-amber-700 dark:text-amber-400">{{ $problem }}</p>
                @elseif ($voucher->balance < $voucher->amount)
                    <p><strong>{{ $shop->formatMoney($voucher->balance) }}</strong> left to spend.</p>
                @endif
                <p>Use it when you book online with {{ $shop->name }} (type the code before you confirm), or show it in the shop.</p>
                @if ($shop->fullAddress())
                    <p>{{ $shop->fullAddress() }}{{ $shop->phone ? ' · '.$shop->phone : '' }}</p>
                @endif
            </div>

            <div class="no-print mt-8 flex flex-wrap justify-center gap-3">
                <flux:button icon="printer" onclick="window.print()">Print</flux:button>
                <flux:button variant="primary" :href="$shop->bookingUrl()">Book with {{ $shop->name }}</flux:button>
            </div>
        @endif
    </div>
</x-layouts.public>
