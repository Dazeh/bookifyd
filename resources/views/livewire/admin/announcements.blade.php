<?php

use App\Models\ActivityLog;
use App\Models\Announcement;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('Announcements')] class extends Component {
    public ?int $editing = null;

    public string $title = '';
    public string $body = '';
    public string $level = 'info';
    public string $audience = 'everyone';
    public string $link_url = '';
    public string $link_text = '';
    public string $starts_at = '';
    public string $ends_at = '';

    public function create(): void
    {
        $this->reset('editing', 'title', 'body', 'level', 'audience', 'link_url', 'link_text', 'starts_at', 'ends_at');
        $this->resetValidation();
        Flux::modal('announcement')->show();
    }

    public function edit(int $id): void
    {
        $a = Announcement::findOrFail($id);
        $this->editing = $a->id;
        $this->fill($a->only('title', 'level', 'audience') + [
            'body' => (string) $a->body, 'link_url' => (string) $a->link_url, 'link_text' => (string) $a->link_text,
            'starts_at' => $a->starts_at?->format('Y-m-d\TH:i') ?? '', 'ends_at' => $a->ends_at?->format('Y-m-d\TH:i') ?? '',
        ]);
        $this->resetValidation();
        Flux::modal('announcement')->show();
    }

    public function save(): void
    {
        $data = $this->validate([
            'title' => 'required|string|max:150',
            'body' => 'nullable|string|max:1000',
            'level' => ['required', Rule::in(array_keys(Announcement::LEVELS))],
            'audience' => ['required', Rule::in(array_keys(Announcement::AUDIENCES))],
            'link_url' => 'nullable|url:https,http|max:255',
            'link_text' => 'nullable|string|max:60',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after:starts_at',
        ]);
        $data = array_map(fn ($v) => $v === '' ? null : $v, $data);

        $announcement = $this->editing
            ? tap(Announcement::findOrFail($this->editing))->update($data)
            : Announcement::create($data + ['created_by' => auth()->id()]);

        ActivityLog::record('admin.announcement', ($this->editing ? 'Edited' : 'Posted').' announcement "'.$announcement->title.'"');
        Flux::modal('announcement')->close();
        Flux::toast('Announcement saved.', variant: 'success');
    }

    public function end(int $id): void
    {
        $a = Announcement::findOrFail($id);
        $a->update(['ends_at' => now()]);
        ActivityLog::record('admin.announcement', "Ended announcement \"{$a->title}\"");
    }

    public function delete(int $id): void
    {
        $a = Announcement::findOrFail($id);
        ActivityLog::record('admin.announcement', "Deleted announcement \"{$a->title}\"");
        $a->delete();
    }

    public function with(): array
    {
        return ['announcements' => Announcement::latest()->get()];
    }
}; ?>

<div class="max-w-4xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Announcements</flux:heading>
            <flux:subheading>Banners at the top of shop dashboards: new features, planned maintenance, important changes. People can dismiss them.</flux:subheading>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">New announcement</flux:button>
    </div>

    <div class="space-y-3">
        @forelse ($announcements as $a)
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" wire:key="a-{{ $a->id }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold">{{ $a->title }}</span>
                            @if ($a->isLive())
                                <flux:badge size="sm" color="green">Showing</flux:badge>
                            @elseif ($a->starts_at?->isFuture())
                                <flux:badge size="sm" color="sky">From {{ $a->starts_at->format('j M, H:i') }}</flux:badge>
                            @else
                                <flux:badge size="sm" color="zinc">Ended</flux:badge>
                            @endif
                            <flux:badge size="sm">{{ \App\Models\Announcement::AUDIENCES[$a->audience] }}</flux:badge>
                        </div>
                        @if ($a->body)
                            <flux:text class="mt-1 text-sm">{{ $a->body }}</flux:text>
                        @endif
                        <flux:text class="mt-1 text-xs">
                            {{ \App\Models\Announcement::LEVELS[$a->level] }} · posted {{ $a->created_at->format('j M Y') }}{{ $a->author ? ' by '.$a->author->name : '' }}{{ $a->ends_at && $a->isLive() ? ' · until '.$a->ends_at->format('j M, H:i') : '' }}
                        </flux:text>
                    </div>
                    <div class="flex gap-1">
                        <flux:button size="sm" variant="ghost" wire:click="edit({{ $a->id }})">Edit</flux:button>
                        @if ($a->isLive())
                            <flux:button size="sm" variant="ghost" wire:click="end({{ $a->id }})">End now</flux:button>
                        @endif
                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $a->id }})" wire:confirm="Delete this announcement?" aria-label="Delete" />
                    </div>
                </div>
            </div>
        @empty
            <div class="rounded-xl border border-dashed border-zinc-300 px-4 py-12 text-center text-sm text-zinc-500 dark:border-zinc-600">No announcements yet.</div>
        @endforelse
    </div>

    <flux:modal name="announcement" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editing ? 'Edit announcement' : 'New announcement' }}</flux:heading>
            <flux:input wire:model="title" label="Headline" placeholder="New: see how your website is doing in Insights" />
            <flux:textarea wire:model="body" label="Message (optional)" rows="3" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="level" label="Style">
                    @foreach (\App\Models\Announcement::LEVELS as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="audience" label="Who sees it">
                    @foreach (\App\Models\Announcement::AUDIENCES as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="link_url" label="Link (optional)" placeholder="https://…" />
                <flux:input wire:model="link_text" label="Link text" placeholder="Find out more" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="starts_at" type="datetime-local" label="Show from" description="Blank: straight away" />
                <flux:input wire:model="ends_at" type="datetime-local" label="Show until" description="Blank: until you end it" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
