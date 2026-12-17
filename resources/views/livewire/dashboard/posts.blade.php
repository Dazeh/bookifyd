<?php

use App\Models\Post;
use App\Support\CurrentShop;
use App\Support\ImageUpload;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/** News posts for the shop's website: write, publish now or later, edit and delete. */
new #[Title('News')] class extends Component {
    use WithFileUploads;

    public bool $showForm = false;
    public ?int $editingId = null;
    public string $title = '';
    public string $excerpt = '';
    public string $body = '';
    /** 'draft', 'now' or 'later' (at $publishAt, the shop's local time). */
    public string $status = 'now';
    public string $publishAt = '';
    public $cover = null;
    public ?string $coverPath = null;
    public bool $removeCover = false;

    #[Computed]
    public function shop()
    {
        return CurrentShop::getOrFail();
    }

    #[Computed]
    public function posts()
    {
        return $this->shop->posts()->orderByRaw('published_at is null desc')->latest('published_at')->latest('id')->get();
    }

    /** Whether a "Latest news" section is on the website, to suggest adding one. */
    #[Computed]
    public function hasNewsSection(): bool
    {
        return collect($this->shop->site()->sections)->contains('type', 'news');
    }

    public function create(): void
    {
        $this->resetErrorBag();
        $this->reset('editingId', 'title', 'excerpt', 'body', 'cover', 'coverPath', 'removeCover', 'publishAt');
        $this->status = 'now';
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $post = $this->shop->posts()->findOrFail($id);
        $this->resetErrorBag();
        $this->reset('cover', 'removeCover');
        $this->editingId = $post->id;
        $this->title = $post->title;
        $this->excerpt = (string) $post->excerpt;
        $this->body = $post->body;
        $this->coverPath = $post->cover_path;
        $this->status = ! $post->published_at ? 'draft' : ($post->isPublished() ? 'now' : 'later');
        $this->publishAt = $post->published_at && ! $post->isPublished() ? $post->published_at->timezone($this->shop->timezone)->format('Y-m-d\TH:i') : '';
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->validate([
            'title' => ['required', 'string', 'max:160'],
            'excerpt' => ['nullable', 'string', 'max:300'],
            'body' => ['required', 'string', 'max:20000'],
            'status' => ['required', 'in:draft,now,later'],
            'publishAt' => [$this->status === 'later' ? 'required' : 'nullable', 'date'],
            'cover' => ['nullable', 'image', 'max:10240'],
        ], ['publishAt.required' => 'Pick when to publish it.']);

        $post = $this->editingId ? $this->shop->posts()->findOrFail($this->editingId) : null;

        $publishedAt = match ($this->status) {
            'draft' => null,
            // Keep the original date when re-saving something already live.
            'now' => $post?->isPublished() ? $post->published_at : now(),
            'later' => CarbonImmutable::parse($this->publishAt, $this->shop->timezone)->utc(),
        };
        if ($this->status === 'later' && $publishedAt->isPast()) {
            $this->addError('publishAt', 'Pick a time in the future, or choose "Publish now".');

            return;
        }

        $oldCover = $post?->cover_path;
        $coverPath = $this->cover
            ? ImageUpload::store($this->cover, 'posts/'.$this->shop->id, 1600)
            : ($this->removeCover ? null : $oldCover);

        $data = [
            'title' => trim($this->title),
            'excerpt' => trim($this->excerpt) ?: null,
            'body' => $this->body,
            'cover_path' => $coverPath,
            'published_at' => $publishedAt,
        ];

        if ($post) {
            // The address stays the same once it's live, so links to it keep working.
            if (! $post->isPublished()) {
                $data['slug'] = Post::uniqueSlug($this->shop->id, $data['title'], $post->id);
            }
            $post->update($data);
        } else {
            $post = $this->shop->posts()->create($data + [
                'slug' => Post::uniqueSlug($this->shop->id, $data['title']),
                'author_id' => Auth::id(),
            ]);
        }

        if ($oldCover && $oldCover !== $coverPath) {
            Storage::disk('public')->delete($oldCover);
        }

        $this->showForm = false;
        unset($this->posts);
        Flux::toast(variant: 'success', text: match ($this->status) {
            'draft' => 'Saved as a draft.',
            'later' => 'Scheduled for '.$post->published_at->timezone($this->shop->timezone)->format('j M, H:i').'.',
            default => 'Published.',
        });
    }

    public function clearCover(): void
    {
        $this->cover = null;
        $this->removeCover = true;
    }

    public function delete(int $id): void
    {
        $this->shop->posts()->findOrFail($id)->delete();
        $this->showForm = false;
        unset($this->posts);
        Flux::toast(text: 'Post deleted.');
    }
}; ?>

<div class="mx-auto max-w-4xl space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">News</flux:heading>
            <flux:text class="mt-1">Posts on your website: offers, aftercare tips, new faces in the team. Each one gets its own page Google can find.</flux:text>
        </div>
        <div class="flex gap-2">
            @if ($this->posts->contains(fn ($p) => $p->isPublished()))
                <flux:button :href="$this->shop->newsUrl()" target="_blank" icon="arrow-top-right-on-square">View on your site</flux:button>
            @endif
            <flux:button variant="primary" icon="plus" wire:click="create">New post</flux:button>
        </div>
    </div>

    @if ($this->posts->isNotEmpty() && ! $this->hasNewsSection)
        <flux:callout icon="light-bulb" color="sky">
            <flux:callout.text>Show your newest posts on your home page: add a <strong>Latest news</strong> section in the <flux:link :href="route('dashboard.website')" wire:navigate>website builder</flux:link>. Your posts are also at <flux:link :href="$this->shop->newsUrl()" target="_blank">{{ preg_replace('#^https?://#', '', $this->shop->newsUrl()) }}</flux:link>.</flux:callout.text>
        </flux:callout>
    @endif

    @if ($this->posts->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-600">
            <flux:icon.newspaper class="mx-auto size-8 text-zinc-400" />
            <flux:heading class="mt-3">No posts yet</flux:heading>
            <flux:text class="mx-auto mt-1 max-w-md">Ideas: how to look after a new colour, this month's offer, a new team member, your Christmas opening hours.</flux:text>
            <flux:button class="mt-4" variant="primary" icon="plus" wire:click="create">Write your first post</flux:button>
        </div>
    @else
        <div class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @foreach ($this->posts as $post)
                <button type="button" wire:click="edit({{ $post->id }})" wire:key="post-{{ $post->id }}" class="flex w-full items-center gap-4 p-4 text-left hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                    @if ($cover = $post->coverUrl())
                        <img src="{{ $cover }}" alt="" class="size-14 shrink-0 rounded-lg object-cover" />
                    @else
                        <span class="flex size-14 shrink-0 items-center justify-center rounded-lg bg-zinc-100 dark:bg-zinc-800"><flux:icon.newspaper class="size-6 text-zinc-400" /></span>
                    @endif
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-medium">{{ $post->title }}</div>
                        <flux:text class="truncate text-sm">{{ $post->summary(90) }}</flux:text>
                    </div>
                    @if (! $post->published_at)
                        <flux:badge size="sm">Draft</flux:badge>
                    @elseif (! $post->isPublished())
                        <flux:badge size="sm" color="amber">{{ $post->published_at->timezone($this->shop->timezone)->format('j M, H:i') }}</flux:badge>
                    @else
                        <flux:text class="shrink-0 text-sm">{{ $post->published_at->timezone($this->shop->timezone)->format('j M Y') }}</flux:text>
                    @endif
                </button>
            @endforeach
        </div>
    @endif

    <flux:modal wire:model.self="showForm" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? 'Edit post' : 'New post' }}</flux:heading>

            <flux:input wire:model="title" label="Title" placeholder="e.g. Looking after your new colour" required />

            <flux:field>
                <flux:label badge="Optional">Cover photo</flux:label>
                <div class="mt-1 flex items-center gap-4">
                    @if ($cover)
                        <img src="{{ $cover->temporaryUrl() }}" alt="" class="h-20 w-32 rounded-lg object-cover" />
                    @elseif ($coverPath && ! $removeCover)
                        <img src="{{ Storage::disk('public')->url($coverPath) }}" alt="" class="h-20 w-32 rounded-lg object-cover" />
                    @endif
                    <div class="flex gap-2">
                        <label class="cursor-pointer">
                            <span class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-600 dark:hover:bg-zinc-800">
                                <flux:icon.photo variant="mini" wire:loading.remove wire:target="cover" />
                                <flux:icon.arrow-path variant="mini" class="animate-spin" wire:loading wire:target="cover" />
                                {{ $cover || ($coverPath && ! $removeCover) ? 'Change' : 'Add a photo' }}
                            </span>
                            <input type="file" accept="image/png,image/jpeg,image/webp" wire:model="cover" class="sr-only" />
                        </label>
                        @if ($cover || ($coverPath && ! $removeCover))
                            <flux:button size="sm" variant="ghost" wire:click="clearCover">Remove</flux:button>
                        @endif
                    </div>
                </div>
                <flux:error name="cover" />
            </flux:field>

            <flux:textarea wire:model="body" label="Post" rows="12" required
                placeholder="Write it like you'd say it to a client.&#10;&#10;Leave a blank line between paragraphs."
                description="Simple formatting works: **bold**, a line starting with - for a list, ## for a heading, and links." />

            <flux:textarea wire:model="excerpt" label="Summary" badge="Optional" rows="2" description="Shown in lists and in Google. Leave it empty to use the start of the post." />

            <flux:radio.group wire:model.live="status" label="When">
                <flux:radio value="now" label="Publish now" />
                <flux:radio value="later" label="Publish later" />
                <flux:radio value="draft" label="Save as a draft" description="Only your team can see it." />
            </flux:radio.group>
            @if ($status === 'later')
                <flux:input type="datetime-local" wire:model="publishAt" label="Publish on" />
            @endif

            <div class="flex items-center justify-between gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                @if ($editingId)
                    <div class="flex gap-1">
                        <flux:button variant="ghost" size="sm" icon="trash" class="text-red-600! hover:text-red-700! dark:text-red-400!" wire:click="delete({{ $editingId }})" wire:confirm="Delete this post?">Delete</flux:button>
                        @if ($editingPost = $this->posts->firstWhere('id', $editingId))
                            <flux:button variant="ghost" size="sm" icon="arrow-top-right-on-square" :href="$editingPost->url()" target="_blank">{{ $editingPost->isPublished() ? 'View' : 'Preview' }}</flux:button>
                        @endif
                    </div>
                @else
                    <span></span>
                @endif
                <div class="flex gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ ['now' => $editingId ? 'Save' : 'Publish', 'later' => 'Schedule', 'draft' => 'Save draft'][$status] }}</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>
</div>
