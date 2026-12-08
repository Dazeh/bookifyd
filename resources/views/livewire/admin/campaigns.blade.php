<?php

use App\Models\ActivityLog;
use App\Models\CampaignPage;
use Flux\Flux;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('Campaign pages')] class extends Component {
    public bool $showForm = false;
    public ?int $editingId = null;

    public string $area = '';
    public string $slug = '';
    public string $headline = '';
    public string $intro = '';
    public string $body = '';
    public string $seoTitle = '';
    public string $seoDescription = '';
    public bool $isPublished = false;

    #[Computed]
    public function pages()
    {
        return CampaignPage::withCount('shops')->orderByDesc('is_published')->orderBy('area')->get();
    }

    public function create(): void
    {
        $this->reset('editingId', 'area', 'slug', 'headline', 'intro', 'body', 'seoTitle', 'seoDescription', 'isPublished');
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $page = CampaignPage::findOrFail($id);
        $this->editingId = $page->id;
        $this->area = $page->area;
        $this->slug = $page->slug;
        $this->headline = $page->headline;
        $this->intro = $page->intro;
        $this->body = (string) $page->body;
        $this->seoTitle = (string) $page->seo_title;
        $this->seoDescription = (string) $page->seo_description;
        $this->isPublished = $page->is_published;
        $this->resetValidation();
        $this->showForm = true;
    }

    /** A new page's address follows its area until it's typed in by hand. */
    public function updatedArea(): void
    {
        if (! $this->editingId) {
            $this->slug = Str::slug(Str::before($this->area, '~'));
        }
    }

    public function save(): void
    {
        $this->slug = Str::slug($this->slug);
        $data = $this->validate([
            'area' => ['required', 'string', 'max:80'],
            'slug' => ['required', 'string', 'max:60', 'alpha_dash', Rule::unique('campaign_pages', 'slug')->ignore($this->editingId)],
            'headline' => ['required', 'string', 'max:160'],
            'intro' => ['required', 'string', 'max:600'],
            'body' => ['nullable', 'string', 'max:10000'],
            'seoTitle' => ['nullable', 'string', 'max:120'],
            'seoDescription' => ['nullable', 'string', 'max:300'],
            'isPublished' => ['boolean'],
        ], [], ['slug' => 'web address']);

        $values = [
            'area' => trim($data['area']),
            'slug' => $data['slug'],
            'headline' => trim($data['headline']),
            'intro' => trim($data['intro']),
            'body' => trim((string) $data['body']) ?: null,
            'seo_title' => trim((string) $data['seoTitle']) ?: null,
            'seo_description' => trim((string) $data['seoDescription']) ?: null,
            'is_published' => $data['isPublished'],
        ];

        $page = $this->editingId
            ? tap(CampaignPage::findOrFail($this->editingId))->update($values)
            : CampaignPage::create($values);

        ActivityLog::record('admin.campaign', ($this->editingId ? 'Campaign page changed: ' : 'Campaign page added: ').$page->area);
        $this->showForm = false;
        unset($this->pages);
        Flux::toast($page->is_published ? 'Saved. The page is live.' : 'Saved as a draft.', variant: 'success');
    }

    public function togglePublished(int $id): void
    {
        $page = CampaignPage::findOrFail($id);
        $page->update(['is_published' => ! $page->is_published]);
        ActivityLog::record('admin.campaign', 'Campaign page '.($page->is_published ? 'published' : 'unpublished').': '.$page->area);
        unset($this->pages);
    }

    public function delete(int $id): void
    {
        $page = CampaignPage::findOrFail($id);
        $page->delete();
        ActivityLog::record('admin.campaign', 'Campaign page deleted: '.$page->area);
        $this->showForm = false;
        unset($this->pages);
        Flux::toast('Page deleted.');
    }

    /** Drafts for Northern Ireland and its main towns, skipping any that already exist. */
    public function addNorthernIreland(): void
    {
        $added = 0;
        foreach (CampaignPage::northernIrelandStarters() as $starter) {
            if (! CampaignPage::where('slug', $starter['slug'])->exists()) {
                CampaignPage::create($starter + ['is_published' => false]);
                $added++;
            }
        }
        ActivityLog::record('admin.campaign', "Northern Ireland campaign pages added ($added)");
        unset($this->pages);
        Flux::toast($added ? "$added draft ".Str::plural('page', $added).' added. Check the wording, then publish.' : 'They are all here already.', variant: 'success');
    }
}; ?>

<div class="space-y-8">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:heading size="xl">Campaign pages</flux:heading>
            <flux:subheading>Landing pages for businesses in one town or region, for ads, leaflets and search. Businesses that sign up within {{ CampaignPage::COOKIE_DAYS }} days of visiting one are counted against it.</flux:subheading>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button icon="sparkles" wire:click="addNorthernIreland" wire:confirm="Add draft pages for Northern Ireland and its main towns? Ones you already have are skipped.">Add Northern Ireland pages</flux:button>
            <flux:button variant="primary" icon="plus" wire:click="create">Add page</flux:button>
        </div>
    </div>

    @if ($this->pages->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700">
            <flux:icon.map-pin class="mx-auto size-8 text-zinc-400" />
            <p class="mt-3 text-zinc-500">No campaign pages yet. Start with the Northern Ireland set, or add your own.</p>
        </div>
    @else
        <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                    <tr>
                        <th class="px-4 py-3">Area</th>
                        <th class="px-4 py-3">Address</th>
                        <th class="px-4 py-3 text-right">Views</th>
                        <th class="px-4 py-3 text-right">Sign-ups</th>
                        <th class="px-4 py-3">Live</th>
                        <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($this->pages as $page)
                        <tr wire:key="campaign-{{ $page->id }}">
                            <td class="px-4 py-3">
                                <button type="button" wire:click="edit({{ $page->id }})" class="text-left font-medium hover:underline">{{ $page->area }}</button>
                                <div class="max-w-xs truncate text-xs text-zinc-500">{{ $page->headline }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <a href="{{ $page->url() }}" target="_blank" class="text-zinc-600 hover:underline dark:text-zinc-300">/in/{{ $page->slug }}</a>
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ number_format($page->views) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{ $page->shops_count }}
                                @if ($page->views >= 20 && $page->shops_count)
                                    <span class="text-xs text-zinc-500">({{ round($page->shops_count / $page->views * 100, 1) }}%)</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <flux:switch :checked="$page->is_published" wire:click="togglePublished({{ $page->id }})" aria-label="{{ $page->area }} is live" />
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-1">
                                    <x-copy-button size="sm" variant="ghost" :text="$page->url()" label="Copy link" />
                                    <flux:button size="sm" variant="ghost" icon="arrow-top-right-on-square" :href="$page->url()" target="_blank">{{ $page->is_published ? 'Open' : 'Preview' }}</flux:button>
                                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $page->id }})" aria-label="Edit" />
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <flux:text class="text-sm">Views count visitors in a browser, not admins or search engine bots. Drafts can be previewed by admins only.</flux:text>
    @endif

    {{-- Add / edit --}}
    <flux:modal wire:model.self="showForm" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editingId ? 'Edit campaign page' : 'New campaign page' }}</flux:heading>
                <flux:text class="mt-1">Written for business owners in one place. The page also has pricing, questions and a sign-up button.</flux:text>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model.live.debounce.400ms="area" label="Town or area" placeholder="e.g. Belfast" required />
                <flux:field>
                    <flux:label>Web address</flux:label>
                    <flux:input.group>
                        <flux:input.group.prefix>/in/</flux:input.group.prefix>
                        <flux:input wire:model="slug" placeholder="belfast" required />
                    </flux:input.group>
                    <flux:error name="slug" />
                </flux:field>
            </div>

            <flux:input wire:model="headline" label="Headline" placeholder="Online booking for salons and barbers in Belfast" required />
            <flux:textarea wire:model="intro" label="Intro" rows="3" description="One or two sentences under the headline." required />
            <flux:textarea wire:model="body" label="More text" badge="Optional" rows="6"
                description="Shown after the list of features. Leave a blank line between paragraphs; start a line with ## for a subheading." />

            <div class="space-y-4 rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/50">
                <flux:heading size="sm">Search engines</flux:heading>
                @php($preview = new CampaignPage(['area' => $area ?: 'your area', 'slug' => $slug ?: 'your-area', 'seo_title' => $seoTitle, 'seo_description' => $seoDescription]))
                <flux:field>
                    <flux:label badge="{{ mb_strlen($seoTitle) }}/60">Title</flux:label>
                    <flux:input wire:model.live.debounce.400ms="seoTitle" :placeholder="(new CampaignPage(['area' => $area ?: 'your area']))->title()" />
                    <flux:error name="seoTitle" />
                </flux:field>
                <flux:field>
                    <flux:label badge="{{ mb_strlen($seoDescription) }}/160">Description</flux:label>
                    <flux:textarea wire:model.live.debounce.400ms="seoDescription" rows="2" :placeholder="(new CampaignPage(['area' => $area ?: 'your area']))->description()" />
                    <flux:error name="seoDescription" />
                </flux:field>
                <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="truncate text-xs text-zinc-500">{{ preg_replace('#^https?://#', '', \App\Support\MainSite::url('/in/'.($slug ?: 'your-area'))) }}</div>
                    <div class="mt-1 truncate text-lg leading-snug text-[#1a0dab] dark:text-[#8ab4f8]">{{ Str::limit($preview->title(), 62) }}</div>
                    <div class="mt-1 line-clamp-2 text-sm text-zinc-600 dark:text-zinc-400">{{ Str::limit($preview->description(), 162) }}</div>
                </div>
            </div>

            <flux:switch wire:model="isPublished" label="Published" description="Drafts can only be seen by admins, and aren't in search engines." />

            <div class="flex items-center justify-between gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                @if ($editingId)
                    <flux:button variant="ghost" size="sm" icon="trash" class="text-red-600! dark:text-red-400!" wire:click="delete({{ $editingId }})" wire:confirm="Delete this page? Its link will stop working.">Delete</flux:button>
                @else
                    <span></span>
                @endif
                <div class="flex gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ $editingId ? 'Save changes' : 'Add page' }}</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>
</div>
