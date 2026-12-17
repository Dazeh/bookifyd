{{--
    A small sketch of a website section for the builder's "Add a section" picker, drawn with the shop's own
    colours, fonts, name, photos, services and team, so owners can see roughly what they'll get.
    Expects $key (section type), $style (header banner look or null) and $mini (from the builder's pickerPreview()).
--}}
@php
    $h = 'site-heading font-semibold leading-tight';
    $r = 'rounded-[min(var(--site-radius),5px)]';
    $btn = "inline-flex shrink-0 items-center whitespace-nowrap $r bg-(--brand) px-1.5 py-[3px] text-[7.5px] font-semibold text-(--brand-fg)";
    $card = "$r border border-(--site-border) bg-(--site-surface)";
    $muted = 'text-(--site-muted)';
    $placeholder = 'bg-linear-to-br from-zinc-400 to-zinc-700';
@endphp

<div class="shop-site absolute inset-0 flex flex-col overflow-hidden bg-(--site-bg) text-[8.5px] leading-snug text-(--site-text)" style="{{ $mini['css'] }}">
    @switch($key)
        @case('announcement')
            <div class="flex items-center justify-center bg-(--brand) px-2 py-1.5 text-center text-[8.5px] font-medium text-(--brand-fg)">Closed 25–26 December. Merry Christmas!</div>
            <div class="opacity-50">@include('partials.site-builder.section-preview-bar', ['onPhoto' => false])</div>
            <div class="relative mx-3 mb-3 flex-1 overflow-hidden {{ $r }} opacity-40">
                @if ($mini['photo'])
                    <img src="{{ $mini['photo'] }}" alt="" class="absolute inset-0 size-full object-cover" />
                @else
                    <div class="absolute inset-0 {{ $placeholder }}"></div>
                @endif
            </div>
            @break

        @case('hero')
            @if (in_array($style, ['banner', 'banner-center'], true))
                @php($mid = $style === 'banner-center')
                @if ($mini['photo'])
                    <img src="{{ $mini['photo'] }}" alt="" class="absolute inset-0 size-full object-cover" />
                @else
                    <div class="absolute inset-0 {{ $placeholder }}"></div>
                @endif
                <div class="absolute inset-0 bg-linear-to-r from-black/70 via-black/45 to-black/20"></div>
                <div class="relative">@include('partials.site-builder.section-preview-bar', ['onPhoto' => true])</div>
                <div @class(['relative flex flex-1 flex-col justify-center gap-1 px-3 pb-3 text-white', 'items-center text-center' => $mid])>
                    <div class="text-[7px] uppercase tracking-wider opacity-80">{{ $mini['eyebrow'] }}</div>
                    <div class="{{ $h }} line-clamp-2 max-w-[85%] text-[16px]">{{ $mini['name'] }}</div>
                    <div class="line-clamp-1 max-w-[80%] opacity-85">{{ $mini['tagline'] }}</div>
                    <div class="mt-1 flex gap-1"><span class="{{ $btn }}">Book an appointment</span><span class="{{ $r }} border border-white/70 px-1.5 py-[3px] text-[7.5px] font-semibold">Get directions</span></div>
                </div>
            @elseif ($style === 'split')
                @include('partials.site-builder.section-preview-bar', ['onPhoto' => false])
                <div class="flex flex-1 items-center gap-2.5 px-3 pb-3">
                    <div class="flex flex-1 flex-col gap-1">
                        <div class="text-[7px] uppercase tracking-wider {{ $muted }}">{{ $mini['eyebrow'] }}</div>
                        <div class="{{ $h }} line-clamp-2 text-[14px]">{{ $mini['name'] }}</div>
                        <div class="line-clamp-2 {{ $muted }}">{{ $mini['tagline'] }}</div>
                        <div class="mt-1"><span class="{{ $btn }}">Book an appointment</span></div>
                    </div>
                    <div class="relative aspect-[4/3] w-[45%] overflow-hidden {{ $r }}">
                        @if ($mini['photo'])
                            <img src="{{ $mini['photo'] }}" alt="" class="absolute inset-0 size-full object-cover" />
                        @else
                            <div class="absolute inset-0 {{ $placeholder }}"></div>
                        @endif
                    </div>
                </div>
            @else
                @include('partials.site-builder.section-preview-bar', ['onPhoto' => false])
                <div class="flex flex-1 flex-col items-center justify-center gap-1 bg-(--site-alt) px-4 pb-2 text-center">
                    <div class="text-[7px] uppercase tracking-wider {{ $muted }}">{{ $mini['eyebrow'] }}</div>
                    <div class="{{ $h }} line-clamp-2 text-[16px]">{{ $mini['name'] }}</div>
                    <div class="line-clamp-1 {{ $muted }}">{{ $mini['tagline'] }}</div>
                    <div class="mt-1 flex gap-1"><span class="{{ $btn }}">Book an appointment</span><span class="{{ $r }} border border-(--site-border) px-1.5 py-[3px] text-[7.5px] font-semibold">Get directions</span></div>
                </div>
            @endif
            @break

        @case('about')
            <div class="flex flex-1 items-center gap-3 px-4">
                <div class="flex-1 space-y-1">
                    <div class="{{ $h }} text-[14px]">About us</div>
                    <p class="line-clamp-5 {{ $muted }}">{{ $mini['about'] }}</p>
                </div>
            </div>
            @break

        @case('offers')
            <div class="flex flex-1 flex-col justify-center gap-2 px-3">
                <div class="{{ $h }} text-center text-[13px]">Popular right now</div>
                <div class="grid grid-cols-3 gap-1.5">
                    @foreach ($mini['services'] as [$name, $price, $minutes])
                        <div class="{{ $card }} flex flex-col gap-0.5 p-1.5">
                            <div class="line-clamp-2 font-semibold">{{ $name }}</div>
                            <div class="{{ $muted }} text-[7px]">{{ $minutes }} min</div>
                            <div class="mt-auto flex items-center justify-between pt-1"><span class="font-semibold">{{ $price }}</span><span class="{{ $btn }} px-1 py-[2px] text-[7px]">Book</span></div>
                        </div>
                    @endforeach
                </div>
            </div>
            @break

        @case('team')
            <div class="flex flex-1 flex-col justify-center gap-2 px-3">
                <div class="text-center">
                    <div class="{{ $h }} text-[13px]">Meet the team</div>
                    <div class="{{ $muted }} text-[7.5px]">The people behind the chair.</div>
                </div>
                <div class="flex justify-center gap-3">
                    @foreach ($mini['team'] as [$name, $avatar, $initials])
                        <div class="flex w-14 flex-col items-center gap-1 text-center">
                            @if ($avatar)
                                <img src="{{ $avatar }}" alt="" class="size-11 rounded-full object-cover" />
                            @else
                                <div class="flex size-9 items-center justify-center rounded-full bg-(--brand) text-[10px] font-semibold text-(--brand-fg)">{{ $initials }}</div>
                            @endif
                            <div class="w-full truncate text-[7.5px] font-medium">{{ $name }}</div>
                        </div>
                    @endforeach
                    {{-- Room for more people. --}}
                    @for ($i = count($mini['team']); $i < 3; $i++)
                        <div class="flex w-14 flex-col items-center gap-1 opacity-30">
                            <div class="size-11 rounded-full border border-dashed border-(--site-muted)"></div>
                            <div class="h-1 w-8 rounded-full bg-(--site-muted)"></div>
                        </div>
                    @endfor
                </div>
            </div>
            @break

        @case('gallery')
            <div class="flex flex-1 flex-col justify-center gap-1.5 px-3">
                <div class="{{ $h }} text-center text-[13px]">Our work</div>
                <div class="grid grid-cols-4 gap-1">
                    @for ($i = 0; $i < 8; $i++)
                        <div class="relative aspect-square overflow-hidden rounded-[3px]">
                            @if ($url = $mini['photos'][$i] ?? null)
                                <img src="{{ $url }}" alt="" class="absolute inset-0 size-full object-cover" />
                            @else
                                <div class="absolute inset-0 {{ $placeholder }}" style="opacity: {{ [0.9, 0.55, 0.75, 0.45, 0.6, 0.85, 0.5, 0.7][$i] }}"></div>
                            @endif
                        </div>
                    @endfor
                </div>
            </div>
            @break

        @case('beforeafter')
            <div class="flex flex-1 flex-col justify-center gap-1.5 px-3">
                <div class="{{ $h }} text-center text-[13px]">Before &amp; after</div>
                <div class="relative mx-auto aspect-[16/9] w-3/4 overflow-hidden {{ $r }}">
                    @if ($mini['photo'])
                        <img src="{{ $mini['photo'] }}" alt="" class="absolute inset-0 size-full object-cover" />
                        <div class="absolute inset-y-0 left-0 w-1/2 overflow-hidden"><img src="{{ $mini['photo'] }}" alt="" class="absolute inset-0 h-full w-[200%] max-w-none object-cover grayscale brightness-75" /></div>
                    @else
                        <div class="absolute inset-0 {{ $placeholder }}"></div>
                        <div class="absolute inset-y-0 left-0 w-1/2 bg-zinc-300"></div>
                    @endif
                    <span class="absolute bottom-1 left-1 rounded-sm bg-black/60 px-1 text-[6.5px] font-semibold uppercase text-white">Before</span>
                    <span class="absolute bottom-1 right-1 rounded-sm bg-black/60 px-1 text-[6.5px] font-semibold uppercase text-white">After</span>
                    <div class="absolute inset-y-0 left-1/2 w-0.5 -translate-x-1/2 bg-white"></div>
                    <div class="absolute left-1/2 top-1/2 flex size-3.5 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-white text-[7px] text-zinc-700 shadow">⇆</div>
                </div>
            </div>
            @break

        @case('video')
            <div class="flex flex-1 flex-col justify-center gap-1.5 px-3">
                <div class="{{ $h }} text-center text-[13px]">Take a look inside</div>
                <div class="relative mx-auto aspect-video w-3/4 overflow-hidden {{ $r }} bg-zinc-900">
                    @if ($mini['photo'])
                        <img src="{{ $mini['photo'] }}" alt="" class="absolute inset-0 size-full object-cover opacity-60" />
                    @endif
                    <div class="absolute left-1/2 top-1/2 flex h-5 w-7 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-md bg-(--brand)">
                        <div class="ml-0.5 size-0 border-y-[4px] border-l-[6px] border-y-transparent border-l-(--brand-fg)"></div>
                    </div>
                </div>
            </div>
            @break

        @case('reels')
            <div class="flex flex-1 flex-col justify-center gap-1.5 px-3">
                <div class="{{ $h }} text-center text-[13px]">See our work</div>
                <div class="mx-auto flex gap-1.5">
                    @foreach (['#d62976', '#962fbf', '#fa7e1e'] as $tint)
                        <div class="relative aspect-[9/16] w-9 overflow-hidden {{ $r }} border border-(--site-border) bg-(--site-surface)">
                            <div class="absolute inset-0 opacity-25" style="background: {{ $tint }}"></div>
                            <div class="absolute left-1/2 top-1/2 flex size-3.5 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-(--brand)">
                                <div class="ml-px size-0 border-y-[3px] border-l-[4px] border-y-transparent border-l-(--brand-fg)"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            @break

        @case('reviews')
            <div class="flex flex-1 flex-col justify-center gap-2 bg-(--site-alt) px-3">
                <div class="{{ $h }} text-center text-[13px]">What our clients say</div>
                <div class="grid grid-cols-2 gap-1.5">
                    @foreach ([['Always a great experience, and booking online takes seconds.', 'Sam K.'], ['Friendly, on time and spot on every visit. Highly recommend.', 'Jordan M.']] as [$quote, $who])
                        <div class="{{ $card }} space-y-0.5 p-1.5">
                            <div class="text-[8.5px] leading-none tracking-tight text-amber-400">★★★★★</div>
                            <p class="line-clamp-3">“{{ $quote }}”</p>
                            <div class="{{ $muted }} text-[7px] font-medium">{{ $who }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
            @break

        @case('faq')
            <div class="flex flex-1 flex-col justify-center gap-1 px-4">
                <div class="{{ $h }} mb-0.5 text-center text-[13px]">Good to know</div>
                <div class="{{ $card }} px-1.5 py-1">
                    <div class="flex justify-between font-semibold"><span>Do you take walk-ins?</span><span>−</span></div>
                    <div class="{{ $muted }}">Yes, when there's a free chair. Booking online guarantees your time.</div>
                </div>
                @foreach (['Is there parking nearby?', 'How do I cancel or move my appointment?'] as $q)
                    <div class="{{ $card }} flex justify-between px-1.5 py-1 font-semibold"><span>{{ $q }}</span><span>+</span></div>
                @endforeach
            </div>
            @break

        @case('policy')
            <div class="flex flex-1 flex-col justify-center gap-1 px-4">
                <div class="{{ $h }} text-[13px]">Booking policy</div>
                <ul class="space-y-0.5">
                    @foreach (array_slice($mini['policy'], 0, 3) as $line)
                        <li class="flex gap-1"><span class="mt-[2px] size-1.5 shrink-0 rounded-full bg-(--brand)"></span><span class="line-clamp-2 {{ $muted }}">{{ $line }}</span></li>
                    @endforeach
                </ul>
            </div>
            @break

        @case('visit')
            <div class="flex flex-1 items-center gap-2.5 px-3">
                <div class="flex-1 space-y-1">
                    <div class="{{ $h }} text-[13px]">Visit us</div>
                    <div class="line-clamp-2 {{ $muted }}">{{ $mini['address'] }}</div>
                    @if ($mini['phone'])
                        <div class="{{ $muted }}">{{ $mini['phone'] }}</div>
                    @endif
                    <div class="grid grid-cols-[auto_1fr] gap-x-2 text-[7.5px]">
                        @foreach ($mini['hours'] as [$day, $time])
                            <span class="font-medium">{{ $day }}</span><span class="{{ $muted }}">{{ $time }}</span>
                        @endforeach
                    </div>
                    <div class="pt-0.5"><span class="{{ $btn }}">Get directions</span></div>
                </div>
                <div class="relative h-[80%] w-[45%] overflow-hidden {{ $r }} bg-[#e8eee4]">
                    <div class="absolute inset-x-0 top-[38%] h-1.5 bg-white"></div>
                    <div class="absolute inset-y-0 left-[30%] w-1.5 bg-white"></div>
                    <div class="absolute inset-y-0 left-[68%] w-1 bg-white/80"></div>
                    <div class="absolute bottom-0 right-0 h-1/3 w-1/3 rounded-tl-full bg-[#cfe3c4]"></div>
                    <div class="absolute left-1/2 top-1/2 size-3 -translate-x-1/2 -translate-y-full rotate-45 rounded-full rounded-br-none border border-white bg-(--brand)"></div>
                </div>
            </div>
            @break

        @case('cta')
            <div class="flex flex-1 items-center px-3">
                <div class="flex w-full flex-col items-center gap-1.5 {{ $r }} bg-(--brand) px-3 py-4 text-center text-(--brand-fg)">
                    <div class="{{ $h }} text-[14px]">Ready for your next appointment?</div>
                    <span class="{{ $r }} bg-(--brand-fg) px-2 py-[3px] text-[7.5px] font-semibold text-(--brand)">Book online now</span>
                </div>
            </div>
            @break

        @case('stats')
            <div class="flex flex-1 flex-col justify-center gap-2 px-3">
                <div class="grid grid-cols-3 gap-1 text-center">
                    @foreach ([['4.9', 'from 218 reviews', true], ['10+', 'Years in business', false], ['2,000+', 'Happy clients', false]] as [$value, $label, $stars])
                        <div>
                            <div class="{{ $h }} flex items-center justify-center gap-0.5 text-[15px] font-bold">{{ $value }}@if ($stars)<span class="text-[11px] text-amber-400">★</span>@endif</div>
                            <div class="{{ $muted }} text-[7px]">{{ $label }}</div>
                        </div>
                    @endforeach
                </div>
                <div class="flex flex-wrap justify-center gap-1">
                    @foreach (['Award finalist 2025', 'Fully qualified', 'Insured'] as $award)
                        <span class="inline-flex items-center gap-0.5 rounded-full border border-(--site-border) px-1.5 py-[2px] text-[7px] font-medium"><span class="text-(--btn)">✓</span>{{ $award }}</span>
                    @endforeach
                </div>
            </div>
            @break

        @case('memberships')
            <div class="flex flex-1 flex-col items-center justify-center gap-1.5 px-3 text-center">
                <div class="{{ $h }} text-[13px]">Memberships</div>
                <div class="flex gap-1.5">
                    @foreach (['£35', '£60'] as $price)
                        <div class="flex w-16 flex-col gap-0.5 rounded-[4px] border border-(--site-border) bg-(--site-surface) p-1 text-left">
                            <span class="text-[11px] font-bold">{{ $price }}<span class="text-[5px] font-normal"> /month</span></span>
                            <span class="h-[3px] w-10 rounded bg-current opacity-20"></span>
                            <span class="h-[3px] w-8 rounded bg-current opacity-20"></span>
                            <span class="{{ $r }} mt-0.5 bg-(--btn) py-[2px] text-center text-[6px] font-semibold text-(--btn-fg)">Join</span>
                        </div>
                    @endforeach
                </div>
            </div>
            @break

        @case('products')
            <div class="flex flex-1 flex-col items-center justify-center gap-1.5 px-3 text-center">
                <div class="{{ $h }} text-[13px]">What we sell</div>
                <div class="grid grid-cols-4 gap-1">
                    @foreach (['£12', '£15', '£9', '£18'] as $price)
                        <div class="flex flex-col gap-0.5 rounded-[4px] border border-(--site-border) bg-(--site-surface) p-0.5">
                            <span class="aspect-square w-8 rounded-[2px] bg-current opacity-10"></span>
                            <span class="h-[3px] w-6 rounded bg-current opacity-30"></span>
                            <span class="text-left text-[6px] font-bold">{{ $price }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
            @break

        @case('news')
            <div class="flex flex-1 flex-col justify-center gap-1.5 px-3">
                <div class="{{ $h }} text-[13px]">Latest news</div>
                <div class="grid grid-cols-3 gap-1">
                    @foreach (range(1, 3) as $n)
                        <div class="flex flex-col gap-0.5 overflow-hidden rounded-[4px] border border-(--site-border) bg-(--site-surface)">
                            <span class="h-5 bg-current opacity-10"></span>
                            <span class="mx-1 h-[3px] w-8 rounded bg-current opacity-30"></span>
                            <span class="mx-1 mb-1 h-[3px] w-6 rounded bg-current opacity-20"></span>
                        </div>
                    @endforeach
                </div>
            </div>
            @break

        @case('packages')
            <div class="flex flex-1 flex-col items-center justify-center gap-1.5 px-3 text-center">
                <div class="{{ $h }} text-[13px]">Packages</div>
                <div class="flex gap-1.5">
                    @foreach (['£80', '£150'] as $price)
                        <div class="flex w-16 flex-col gap-0.5 rounded-[4px] border border-(--site-border) bg-(--site-surface) p-1 text-left">
                            <span class="h-[3px] w-9 rounded bg-current opacity-30"></span>
                            <span class="text-[11px] font-bold">{{ $price }}</span>
                            <span class="text-[6px] font-semibold text-(--btn)">Save £20</span>
                            <span class="h-[3px] w-8 rounded bg-current opacity-20"></span>
                        </div>
                    @endforeach
                </div>
            </div>
            @break

        @case('vouchers')
            <div class="flex flex-1 flex-col items-center justify-center gap-1.5 px-3 text-center">
                <div class="{{ $h }} text-[13px]">Gift vouchers</div>
                <div class="flex gap-1.5">
                    @foreach (['£25', '£50', '£100'] as $amount)
                        <div class="relative flex aspect-[8/5] w-14 flex-col justify-between overflow-hidden rounded-[4px] bg-(--btn) p-1 text-left text-(--btn-fg)">
                            <span class="absolute -bottom-3 -right-2 size-7 rounded-full bg-current opacity-10"></span>
                            <span class="text-[5px] font-semibold uppercase tracking-wider opacity-80">Gift voucher</span>
                            <span class="text-[11px] font-bold">{{ $amount }}</span>
                        </div>
                    @endforeach
                </div>
                <span class="{{ $r }} bg-(--btn) px-1.5 py-[3px] text-[7.5px] font-semibold text-(--btn-fg)">Buy a voucher</span>
            </div>
            @break

        @case('enquiry')
            <div class="flex flex-1 flex-col justify-center gap-1 px-5">
                <div class="{{ $h }} text-center text-[13px]">Get in touch</div>
                <div class="grid grid-cols-2 gap-1">
                    @foreach (['Your name', 'Email'] as $label)
                        <div><div class="text-[6.5px] font-medium">{{ $label }}</div><div class="{{ $card }} h-3"></div></div>
                    @endforeach
                </div>
                <div><div class="text-[6.5px] font-medium">Your message</div><div class="{{ $card }} h-7"></div></div>
                <span class="w-fit {{ $r }} bg-(--btn) px-1.5 py-[3px] text-[7.5px] font-semibold text-(--btn-fg)">Send enquiry</span>
            </div>
            @break

        @case('freetimes')
            <div class="flex flex-1 flex-col items-center justify-center gap-1.5 px-3 text-center">
                <div class="{{ $h }} text-[13px]">Next free times</div>
                <div class="text-[6.5px] {{ $muted }}">{{ $mini['services'][0][0] }} · {{ $mini['services'][0][1] }}</div>
                <div class="grid grid-cols-3 gap-1">
                    @foreach ([['Today', '14:30'], ['Today', '16:15'], ['Tomorrow', '10:00'], ['Tomorrow', '11:45'], ['Thu', '09:30'], ['Thu', '13:00']] as [$day, $time])
                        <div class="{{ $card }} flex w-12 flex-col items-center px-1 py-0.5">
                            <span class="text-[5.5px] font-semibold uppercase {{ $muted }}">{{ $day }}</span>
                            <span class="text-[9px] font-bold">{{ $time }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
            @break

        @case('instagram')
            <div class="flex flex-1 flex-col items-center justify-center gap-1.5 px-3 text-center">
                <div class="{{ $h }} text-[13px]">Follow us on Instagram</div>
                <div class="grid grid-cols-4 gap-0.5">
                    @foreach (range(0, 7) as $n)
                        @if ($photo = $mini['photos'][$n] ?? null)
                            <img src="{{ $photo }}" alt="" class="size-9 rounded-[2px] object-cover" />
                        @else
                            <span class="size-9 rounded-[2px] {{ $placeholder }}" style="opacity: {{ 0.35 + ($n % 4) * 0.15 }}"></span>
                        @endif
                    @endforeach
                </div>
                <span class="{{ $r }} bg-(--btn) px-1.5 py-[3px] text-[7.5px] font-semibold text-(--btn-fg)">Follow us</span>
            </div>
            @break

        @case('loyalty')
            <div class="flex flex-1 flex-col items-center justify-center gap-1.5 px-3 text-center">
                <div class="{{ $h }} text-[13px]">Loyalty card</div>
                <div class="{{ $card }} flex w-40 flex-col gap-1 p-1.5">
                    <div class="flex justify-between text-[6px] font-semibold"><span class="truncate">{{ $mini['name'] }}</span><span class="{{ $muted }}">LOYALTY</span></div>
                    <div class="grid grid-cols-6 gap-1">
                        @foreach (range(1, 6) as $n)
                            <span @class(['flex aspect-square items-center justify-center rounded-full text-[6px] font-semibold', 'border border-dashed border-(--site-border) '.$muted => $n < 6, 'bg-(--btn) text-(--btn-fg)' => $n === 6])>{{ $n < 6 ? $n : '★' }}</span>
                        @endforeach
                    </div>
                    <div class="text-[7.5px] font-semibold">Visit 6: Free haircut</div>
                </div>
            </div>
            @break

        @case('brands')
            <div class="flex flex-1 flex-col items-center justify-center gap-2 px-3 text-center">
                <div class="{{ $h }} text-[13px]">Brands we use</div>
                <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 opacity-60">
                    @foreach (['REUZEL', 'Wahl', 'LAYRITE', 'Babyliss', 'uppercut'] as $n => $brand)
                        <span @class(['text-[9px] font-black tracking-wide', 'font-serif italic' => $n % 2 === 1])>{{ $brand }}</span>
                    @endforeach
                </div>
            </div>
            @break

        @case('contact')
            <div class="flex flex-1 flex-col items-center justify-center gap-1.5 px-3 text-center">
                <div class="{{ $h }} text-[13px]">Message us</div>
                <p class="{{ $muted }}">Questions before you book? We usually reply within a few hours.</p>
                <div class="flex flex-wrap justify-center gap-1">
                    <span class="{{ $r }} bg-(--btn) px-1.5 py-[3px] text-[7.5px] font-semibold text-(--btn-fg)">WhatsApp</span>
                    @foreach (['Instagram', 'Call us'] as $label)
                        <span class="{{ $card }} px-1.5 py-[3px] text-[7.5px] font-semibold">{{ $label }}</span>
                    @endforeach
                </div>
            </div>
            @break

        @case('waitlist')
            <div class="flex flex-1 flex-col justify-center gap-1 px-5">
                <div class="{{ $h }} text-center text-[12px]">Fully booked? Join the waitlist</div>
                <div class="grid grid-cols-2 gap-1">
                    @foreach (['Service', 'Day'] as $label)
                        <div><div class="text-[6.5px] font-medium">{{ $label }}</div><div class="{{ $card }} h-3"></div></div>
                    @endforeach
                    @foreach (['Your name', 'Email'] as $label)
                        <div><div class="text-[6.5px] font-medium">{{ $label }}</div><div class="{{ $card }} h-3"></div></div>
                    @endforeach
                </div>
                <span class="w-fit {{ $r }} bg-(--btn) px-1.5 py-[3px] text-[7.5px] font-semibold text-(--btn-fg)">Join the waitlist</span>
            </div>
            @break

        @case('jobs')
            <div class="flex flex-1 flex-col justify-center gap-1 px-4">
                <div class="{{ $h }} text-center text-[13px]">Join the team</div>
                @foreach ([['Experienced barber', 'Full-time'], ['Chair to rent', 'Self-employed']] as [$role, $kind])
                    <div class="{{ $card }} flex items-center justify-between px-1.5 py-1">
                        <span class="text-[8px] font-semibold">{{ $role }}</span>
                        <span class="rounded-full border border-(--site-border) px-1 text-[5.5px] {{ $muted }}">{{ $kind }}</span>
                    </div>
                @endforeach
                <span class="mx-auto w-fit {{ $r }} bg-(--btn) px-1.5 py-[3px] text-[7.5px] font-semibold text-(--btn-fg)">Send application</span>
            </div>
            @break

        @case('text')
            <div class="flex flex-1 flex-col justify-center gap-1 px-4">
                <div class="{{ $h }} text-[13px]">A note from us</div>
                <p class="line-clamp-5 {{ $muted }}">Use a text block for anything else you want to say: news, a gift voucher offer, how to find you, or a thank-you to your regulars. Add as many as you like and move them anywhere on the page.</p>
            </div>
            @break
    @endswitch
</div>
