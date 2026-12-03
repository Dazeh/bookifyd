<?php

use App\Models\Shop;
use App\Support\CurrentShop;
use App\Support\ShopSite;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * Website builder: pick a template, then arrange, show/hide and edit sections.
 * Every change saves to the shop's draft and refreshes the preview; visitors
 * only see it after "Publish".
 */
new #[Title('Website')] class extends Component {
    use WithFileUploads;

    /** The draft being edited: ['template', 'brand_color', 'sections' => [...]]. */
    public array $site = [];

    /** Id of the section whose settings are open. */
    public ?string $editing = null;

    public string $tab = 'sections';

    public $heroUpload;

    public array $galleryUploads = [];

    #[Computed]
    public function shop(): Shop
    {
        return CurrentShop::getOrFail();
    }

    public function mount(): void
    {
        $this->site = $this->shop->site(draft: true)->toArray();
    }

    /* ------------------------------------------------------------ sections */

    public function updated(string $property): void
    {
        if (str_starts_with($property, 'site.')) {
            $this->saveDraft();
        }
    }

    /** wire:sort callback: $id was dropped at $position. */
    public function reorder(string $id, int $position): void
    {
        $index = $this->indexOf($id);
        $section = array_splice($this->site['sections'], $index, 1)[0];
        array_splice($this->site['sections'], max(0, $position), 0, [$section]);

        $this->saveDraft();
    }

    public function edit(string $id): void
    {
        $this->editing = $this->editing === $id ? null : $id;
        $this->resetValidation();
    }

    public function toggle(string $id): void
    {
        $i = $this->indexOf($id);
        if (! ShopSite::SECTIONS[$this->site['sections'][$i]['type']]['required']) {
            $this->site['sections'][$i]['enabled'] = ! $this->site['sections'][$i]['enabled'];
            $this->saveDraft();
        }
    }

    public function remove(string $id): void
    {
        $i = $this->indexOf($id);
        abort_if(ShopSite::SECTIONS[$this->site['sections'][$i]['type']]['required'], 403);

        array_splice($this->site['sections'], $i, 1);
        $this->editing = null;
        $this->saveDraft();
    }

    public function add(string $type): void
    {
        abort_unless(isset(ShopSite::SECTIONS[$type]), 404);

        // One-off sections that already exist are just opened.
        if (! ShopSite::SECTIONS[$type]['multiple'] && ($existing = collect($this->site['sections'])->firstWhere('type', $type))) {
            $this->editing = $existing['id'];

            return;
        }

        if (count($this->site['sections']) >= ShopSite::MAX_SECTIONS) {
            Flux::toast(variant: 'warning', text: 'That\'s the most sections a page can have.');

            return;
        }

        $section = ShopSite::newSection($type, $this->shop, $this->site['template']);

        // New sections go above the closing banner / location so the page still ends nicely.
        $at = collect($this->site['sections'])->search(fn ($s) => in_array($s['type'], ['visit', 'cta']));
        array_splice($this->site['sections'], $at === false ? count($this->site['sections']) : $at, 0, [$section]);

        $this->editing = $section['id'];
        $this->saveDraft();
    }

    public function addReview(string $id): void
    {
        $i = $this->indexOf($id);
        if (count($this->site['sections'][$i]['settings']['items']) < ShopSite::SECTIONS['reviews']['fields']['items']['max']) {
            $this->site['sections'][$i]['settings']['items'][] = ['quote' => '', 'name' => ''];
        }
        // Saved when the owner types; an empty review is never shown.
    }

    public function removeReview(string $id, int $index): void
    {
        $i = $this->indexOf($id);
        array_splice($this->site['sections'][$i]['settings']['items'], $index, 1);
        $this->saveDraft();
    }

    /* ------------------------------------------------------------ images */

    public function updatedHeroUpload(): void
    {
        $this->validate(['heroUpload' => ['image', 'max:5120']], [
            'heroUpload.image' => 'The photo must be an image (JPG, PNG, GIF or WebP).',
            'heroUpload.max' => 'The photo must be 5 MB or smaller.',
        ]);

        $i = $this->indexOf($this->editing);
        $this->site['sections'][$i]['settings']['image'] = $this->heroUpload->store(ShopSite::uploadFolder($this->shop), 'public');
        $this->heroUpload = null;
        $this->saveDraft();
    }

    public function removeHeroImage(string $id): void
    {
        $this->site['sections'][$this->indexOf($id)]['settings']['image'] = null;
        $this->saveDraft();
    }

    public function updatedGalleryUploads(): void
    {
        $this->validate(['galleryUploads.*' => ['image', 'max:5120']], [
            'galleryUploads.*.image' => 'Photos must be images (JPG, PNG, GIF or WebP).',
            'galleryUploads.*.max' => 'Each photo must be 5 MB or smaller.',
        ]);

        $i = $this->indexOf($this->editing);
        $max = ShopSite::SECTIONS['gallery']['fields']['images']['max'];
        $images = $this->site['sections'][$i]['settings']['images'];

        foreach ($this->galleryUploads as $upload) {
            if (count($images) >= $max) {
                Flux::toast(variant: 'warning', text: "The gallery holds up to $max photos.");
                break;
            }
            $images[] = $upload->store(ShopSite::uploadFolder($this->shop), 'public');
        }

        $this->site['sections'][$i]['settings']['images'] = $images;
        $this->galleryUploads = [];
        $this->saveDraft();
    }

    public function removeGalleryImage(string $id, int $index): void
    {
        $i = $this->indexOf($id);
        array_splice($this->site['sections'][$i]['settings']['images'], $index, 1);
        $this->saveDraft();
    }

    /* ------------------------------------------------------------ style */

    public function useTemplate(string $template): void
    {
        abort_unless(isset(ShopSite::TEMPLATES[$template]), 404);

        $this->site['brand_color'] = ShopSite::brandForTemplate($this->site['brand_color'], $this->site['template'], $template);
        $this->site['template'] = $template;
        $this->saveDraft();
    }

    /** Replace the sections with the template's starting set (photos and text are lost). */
    public function resetToTemplate(): void
    {
        $site = ShopSite::defaultFor($this->shop, $this->site['template'])->toArray();
        $site['brand_color'] = $this->site['brand_color'];
        $this->site = $site;
        $this->editing = null;
        $this->saveDraft();
    }

    /* ------------------------------------------------------------ publishing */

    public function publish(): void
    {
        $this->shop->update(['site' => ShopSite::fromArray($this->site, $this->shop)->toArray()]);
        unset($this->shop);

        Flux::toast(variant: 'success', text: $this->shop->is_published ? 'Your changes are live!' : 'Saved. Your site goes live when you publish it in Settings.');
    }

    public function discard(): void
    {
        $this->shop->update(['site_draft' => null]);
        unset($this->shop);

        $this->site = $this->shop->site()->toArray();
        $this->editing = null;
        $this->dispatch('site-draft-saved');
        Flux::toast(text: 'Changes discarded.');
    }

    #[Computed]
    public function hasChanges(): bool
    {
        return $this->shop->hasUnpublishedSiteChanges();
    }

    /* ------------------------------------------------------------ helpers */

    /** Clean the draft (so the editor always shows what will be saved), store it, refresh the preview. */
    private function saveDraft(): void
    {
        $this->site = ShopSite::fromArray($this->site, $this->shop)->toArray();
        $this->shop->update(['site_draft' => $this->site]);
        unset($this->shop, $this->hasChanges);

        $editing = collect($this->site['sections'])->firstWhere('id', $this->editing);
        $this->dispatch('site-draft-saved', anchor: $editing ? ShopSite::anchor($editing) : null);
    }

    private function indexOf(?string $id): int
    {
        $index = collect($this->site['sections'])->search(fn ($s) => $s['id'] === $id);
        abort_if($index === false, 404);

        return $index;
    }

    public function with(): array
    {
        return [
            'draft' => ShopSite::fromArray($this->site, $this->shop),
            'previewUrl' => $this->shop->previewUrl(),
        ];
    }
}; ?>

<div class="-m-6 lg:-m-8">
    {{-- Top bar --}}
    <div class="sticky top-0 z-20 flex flex-wrap items-center gap-3 border-b border-zinc-200 bg-white px-6 py-3 dark:border-zinc-700 dark:bg-zinc-800">
        <div class="mr-auto">
            <flux:heading size="lg">Website</flux:heading>
            <flux:text class="text-xs">
                @if ($this->hasChanges)
                    <span class="text-amber-600 dark:text-amber-400">Unpublished changes</span>, visitors still see the last published version.
                @else
                    Everything is published.
                @endif
            </flux:text>
        </div>
        <flux:button size="sm" variant="ghost" icon="arrow-top-right-on-square" :href="$this->shop->bookingUrl()" target="_blank">View live site</flux:button>
        @if ($this->hasChanges)
            <flux:button size="sm" variant="ghost" wire:click="discard" wire:confirm="Throw away your unpublished changes?">Discard</flux:button>
        @endif
        <flux:button size="sm" variant="primary" wire:click="publish" :disabled="! $this->hasChanges">Publish</flux:button>
    </div>

    @unless ($this->shop->is_published)
        <flux:callout icon="eye-slash" class="m-6 mb-0" variant="warning">
            <flux:callout.text>Your website is hidden from the public. When you're happy with it, switch it on in <flux:link :href="route('dashboard.settings')" wire:navigate>Settings</flux:link>.</flux:callout.text>
        </flux:callout>
    @endunless

    <div class="grid gap-6 p-6 xl:grid-cols-[400px_1fr]">
        {{-- Editor --}}
        <div class="space-y-4">
            <div class="grid grid-cols-2 gap-1 rounded-lg bg-zinc-100 p-1 dark:bg-zinc-900" role="tablist">
                @foreach (['sections' => ['Sections', 'bars-3'], 'style' => ['Style', 'paint-brush']] as $key => [$label, $icon])
                    <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                        @class([
                            'flex items-center justify-center gap-2 rounded-md px-3 py-1.5 text-sm font-medium transition',
                            'bg-white shadow-xs dark:bg-zinc-700' => $tab === $key,
                            'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' => $tab !== $key,
                        ])>
                        <flux:icon :name="$icon" class="size-4" /> {{ $label }}
                    </button>
                @endforeach
            </div>

            @if ($tab === 'sections')
                <flux:text class="text-sm">Drag to reorder. Click a section to edit it.</flux:text>

                <div wire:sort="reorder" class="space-y-2">
                    @foreach ($site['sections'] as $i => $section)
                        @php($type = ShopSite::SECTIONS[$section['type']])
                        <div wire:sort:item="{{ $section['id'] }}" wire:key="section-{{ $section['id'] }}"
                            @class([
                                'rounded-lg border bg-white dark:bg-zinc-900',
                                'border-zinc-400 dark:border-zinc-500' => $editing === $section['id'],
                                'border-zinc-200 dark:border-zinc-700' => $editing !== $section['id'],
                            ])>
                            <div class="flex items-center gap-2 p-2">
                                <button type="button" wire:sort:handle class="cursor-grab rounded p-1 text-zinc-400 hover:text-zinc-700 active:cursor-grabbing dark:hover:text-zinc-200" aria-label="Drag to reorder">
                                    <flux:icon.bars-3 class="size-4" />
                                </button>
                                <button type="button" wire:click="edit('{{ $section['id'] }}')" @class(['flex min-w-0 flex-1 items-center gap-2 text-left', 'opacity-50' => ! $section['enabled']])>
                                    <flux:icon :name="$type['icon']" class="size-4 shrink-0 text-zinc-500" />
                                    <span class="truncate text-sm font-medium">
                                        {{ $type['label'] }}
                                        @if ($type['multiple'] && $section['settings']['heading'])
                                            <span class="font-normal text-zinc-500">· {{ $section['settings']['heading'] }}</span>
                                        @endif
                                    </span>
                                    @if (! $draft->hasContent($section) && $section['enabled'])
                                        <flux:badge size="sm" color="amber">Empty</flux:badge>
                                    @endif
                                </button>
                                @unless ($type['required'])
                                    <flux:button size="xs" variant="ghost" :icon="$section['enabled'] ? 'eye' : 'eye-slash'" wire:click="toggle('{{ $section['id'] }}')" :aria-label="$section['enabled'] ? 'Hide section' : 'Show section'" />
                                @endunless
                            </div>

                            @if ($editing === $section['id'])
                                <div class="space-y-4 border-t border-zinc-200 p-4 dark:border-zinc-700" wire:sort:ignore>
                                    <flux:text class="text-sm">{{ $type['description'] }}</flux:text>

                                    @foreach ($type['fields'] as $key => $field)
                                        @php($model = "site.sections.$i.settings.$key")
                                        @php($placeholder = $field['placeholder'] ?? $field['default'] ?? null)
                                        @if ($section['type'] === 'hero' && $key === 'heading') @php($placeholder = $this->shop->name) @endif
                                        @if ($section['type'] === 'hero' && $key === 'subheading' && $this->shop->tagline) @php($placeholder = $this->shop->tagline) @endif

                                        @switch($field['type'])
                                            @case('text')
                                                <flux:input wire:model.live.debounce.600ms="{{ $model }}" :label="$field['label']" :placeholder="$placeholder" maxlength="{{ $field['max'] }}" />
                                                @break

                                            @case('textarea')
                                                <flux:textarea wire:model.live.debounce.600ms="{{ $model }}" :label="$field['label']" :placeholder="$placeholder" rows="5" maxlength="{{ $field['max'] }}" />
                                                @break

                                            @case('select')
                                                <flux:select wire:model.live="{{ $model }}" :label="$field['label']">
                                                    @foreach ($field['options'] as $value => $label)
                                                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                                                    @endforeach
                                                </flux:select>
                                                @break

                                            @case('image')
                                                <div class="space-y-2">
                                                    <flux:label>{{ $field['label'] }}</flux:label>
                                                    @if ($url = ShopSite::imageUrl($section['settings'][$key]))
                                                        <div class="relative">
                                                            <img src="{{ $url }}" alt="" class="aspect-[3/1] w-full rounded-lg object-cover" />
                                                            <flux:button size="xs" icon="x-mark" class="absolute right-2 top-2" wire:click="removeHeroImage('{{ $section['id'] }}')" aria-label="Remove photo" />
                                                        </div>
                                                    @endif
                                                    <flux:input type="file" wire:model="heroUpload" accept="image/*" />
                                                    <div wire:loading wire:target="heroUpload" class="text-sm text-zinc-500">Uploading…</div>
                                                    <flux:error name="heroUpload" />
                                                    <flux:description>Up to 5 MB. Not used by the "Centred text" style.</flux:description>
                                                </div>
                                                @break

                                            @case('images')
                                                <div class="space-y-2">
                                                    <flux:label>{{ $field['label'] }} ({{ count($section['settings'][$key]) }}/{{ $field['max'] }})</flux:label>
                                                    @if ($section['settings'][$key])
                                                        <div class="grid grid-cols-3 gap-2">
                                                            @foreach ($section['settings'][$key] as $n => $path)
                                                                <div class="group relative" wire:key="img-{{ $section['id'] }}-{{ $n }}-{{ md5($path) }}">
                                                                    <img src="{{ ShopSite::imageUrl($path) }}" alt="" class="aspect-square w-full rounded-md object-cover" />
                                                                    <button type="button" wire:click="removeGalleryImage('{{ $section['id'] }}', {{ $n }})" class="absolute right-1 top-1 rounded-full bg-black/70 p-1 text-white" aria-label="Remove photo">
                                                                        <flux:icon.x-mark class="size-3" />
                                                                    </button>
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                    @if (count($section['settings'][$key]) < $field['max'])
                                                        <flux:input type="file" wire:model="galleryUploads" accept="image/*" multiple />
                                                        <div wire:loading wire:target="galleryUploads" class="text-sm text-zinc-500">Uploading…</div>
                                                    @endif
                                                    <flux:error name="galleryUploads.*" />
                                                    <flux:description>Add several at once. Up to 5 MB each.</flux:description>
                                                </div>
                                                @break

                                            @case('reviews')
                                                <div class="space-y-3">
                                                    <flux:label>{{ $field['label'] }}</flux:label>
                                                    @foreach ($section['settings'][$key] as $n => $review)
                                                        <div class="space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" wire:key="review-{{ $section['id'] }}-{{ $n }}">
                                                            <flux:textarea wire:model.live.debounce.600ms="{{ $model }}.{{ $n }}.quote" placeholder="What they said" rows="2" maxlength="400" />
                                                            <div class="flex gap-2">
                                                                <flux:input wire:model.live.debounce.600ms="{{ $model }}.{{ $n }}.name" placeholder="Their name" maxlength="60" class="flex-1" />
                                                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeReview('{{ $section['id'] }}', {{ $n }})" aria-label="Remove review" />
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                    @if (count($section['settings'][$key]) < $field['max'])
                                                        <flux:button size="sm" icon="plus" wire:click="addReview('{{ $section['id'] }}')">Add a review</flux:button>
                                                    @endif
                                                    <flux:description>Only use real reviews from your clients.</flux:description>
                                                </div>
                                                @break
                                        @endswitch
                                    @endforeach

                                    @if ($section['type'] === 'team')
                                        <flux:text class="text-sm">Photos, job titles and bios come from <flux:link :href="route('dashboard.staff')" wire:navigate>Team</flux:link>.</flux:text>
                                    @elseif ($section['type'] === 'visit')
                                        <flux:text class="text-sm">Address and contact details come from <flux:link :href="route('dashboard.settings')" wire:navigate>Settings</flux:link>, opening times from <flux:link :href="route('dashboard.hours')" wire:navigate>Opening hours</flux:link>.</flux:text>
                                    @elseif ($section['type'] === 'services')
                                        <flux:text class="text-sm">Your services and prices come from <flux:link :href="route('dashboard.services')" wire:navigate>Services</flux:link>. This section is always shown so clients can book.</flux:text>
                                    @endif

                                    @unless ($type['required'])
                                        <div class="flex justify-end border-t border-zinc-200 pt-3 dark:border-zinc-700">
                                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="remove('{{ $section['id'] }}')" wire:confirm="Remove this section?">Remove section</flux:button>
                                        </div>
                                    @endunless
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                <flux:dropdown>
                    <flux:button icon="plus" class="w-full">Add a section</flux:button>
                    <flux:menu class="w-80">
                        @foreach (ShopSite::SECTIONS as $key => $type)
                            @continue($type['required'])
                            @php($exists = ! $type['multiple'] && collect($site['sections'])->contains('type', $key))
                            <flux:menu.item :icon="$type['icon']" wire:click="add('{{ $key }}')">
                                <div>
                                    <div>{{ $type['label'] }} @if ($exists)<span class="text-xs text-zinc-400">(already added)</span>@endif</div>
                                    <div class="text-xs text-zinc-500">{{ $type['description'] }}</div>
                                </div>
                            </flux:menu.item>
                        @endforeach
                    </flux:menu>
                </flux:dropdown>
            @else
                {{-- Style --}}
                <div class="space-y-3">
                    <flux:heading>Template</flux:heading>
                    <flux:text class="text-sm">Changes fonts, colours and layout. Your sections and text stay as they are, and so does your brand colour if you've picked your own.</flux:text>
                    <div class="grid grid-cols-2 gap-3">
                        @foreach (ShopSite::TEMPLATES as $key => $template)
                            @php($p = $template['palette'])
                            <button type="button" wire:click="useTemplate('{{ $key }}')" wire:key="tpl-{{ $key }}"
                                @class([
                                    'overflow-hidden rounded-lg border-2 text-left transition',
                                    'border-zinc-900 dark:border-white' => $site['template'] === $key,
                                    'border-transparent ring-1 ring-zinc-200 hover:ring-zinc-400 dark:ring-zinc-700' => $site['template'] !== $key,
                                ])>
                                {{-- Miniature of the template --}}
                                <div class="p-3" style="background: {{ $p['bg'] }}; color: {{ $p['text'] }}">
                                    <div class="text-lg font-bold leading-tight" style="font-family: '{{ $template['fonts']['heading'] }}', serif; text-transform: {{ $template['heading_transform'] }}">Aa</div>
                                    <div class="mt-2 h-1.5 w-3/4 rounded-full" style="background: {{ $p['muted'] }}; opacity: .5"></div>
                                    <div class="mt-1 h-1.5 w-1/2 rounded-full" style="background: {{ $p['muted'] }}; opacity: .5"></div>
                                    <div class="mt-3 h-4 w-14" style="background: {{ ShopSite::brandForTemplate($site['brand_color'], $site['template'], $key) }}; border-radius: {{ $template['radius'] }}"></div>
                                </div>
                                <div class="border-t border-zinc-200 bg-white p-2 dark:border-zinc-700 dark:bg-zinc-900">
                                    <div class="text-sm font-medium">{{ $template['label'] }}</div>
                                    <div class="text-xs text-zinc-500">{{ $template['description'] }}</div>
                                </div>
                            </button>
                        @endforeach
                    </div>
                </div>

                <flux:separator />

                <div class="space-y-2">
                    <flux:heading>Brand colour</flux:heading>
                    <div class="flex items-center gap-3">
                        <input type="color" wire:model.live.debounce.300ms="site.brand_color" class="h-10 w-14 cursor-pointer rounded-md border border-zinc-200 bg-white p-1 dark:border-zinc-700" />
                        <span class="font-mono text-sm text-zinc-500">{{ $site['brand_color'] }}</span>
                    </div>
                    <flux:text class="text-sm">Used for buttons and highlights. Text on it switches between black and white automatically so it's always readable.</flux:text>
                    @if ($draft->accentColor() !== $site['brand_color'])
                        <flux:text class="text-sm text-amber-600 dark:text-amber-400">This colour is too close to the {{ ShopSite::TEMPLATES[$site['template']]['label'] }} template's background, so buttons use the text colour instead. Try a brighter colour.</flux:text>
                    @endif
                </div>

                <flux:separator />

                <div class="space-y-2">
                    <flux:heading>Start over</flux:heading>
                    <flux:text class="text-sm">Replace your sections with the {{ ShopSite::TEMPLATES[$site['template']]['label'] }} template's starting layout. Text, photos and reviews you've added will be removed.</flux:text>
                    <flux:button size="sm" wire:click="resetToTemplate" wire:confirm="Replace all your sections with the template's starting layout? Your text, photos and reviews will be removed.">Reset sections</flux:button>
                </div>
            @endif
        </div>

        {{-- Live preview of the draft --}}
        <div x-data="{
                device: 'desktop',
                src: @js($previewUrl),
                reloadTimer: null,
                reload(anchor) {
                    clearTimeout(this.reloadTimer)
                    this.reloadTimer = setTimeout(() => {
                        let url = new URL(@js($previewUrl))
                        url.searchParams.set('t', Date.now())
                        this.src = url.toString() + (anchor ? '#' + anchor : '')
                    }, 350)
                },
            }"
            x-on:site-draft-saved.window="reload($event.detail.anchor)"
            class="xl:sticky xl:top-20 xl:self-start">
            <div class="mb-2 flex items-center justify-between">
                <flux:text class="text-sm">Preview of your unpublished changes</flux:text>
                <div class="flex gap-1">
                    <flux:button size="xs" icon="computer-desktop" x-on:click="device = 'desktop'" x-bind:class="device === 'desktop' && 'bg-zinc-100 dark:bg-zinc-700'" variant="ghost" aria-label="Desktop preview" />
                    <flux:button size="xs" icon="device-phone-mobile" x-on:click="device = 'mobile'" x-bind:class="device === 'mobile' && 'bg-zinc-100 dark:bg-zinc-700'" variant="ghost" aria-label="Mobile preview" />
                </div>
            </div>
            <div class="flex justify-center overflow-hidden rounded-xl border border-zinc-200 bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900">
                <iframe x-bind:src="src" title="Website preview" class="h-[calc(100vh-11rem)] min-h-[480px] bg-white transition-all"
                    x-bind:class="device === 'mobile' ? 'w-[390px]' : 'w-full'"></iframe>
            </div>
        </div>
    </div>
</div>
