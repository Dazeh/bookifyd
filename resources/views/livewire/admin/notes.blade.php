<?php

use App\Models\AdminNote;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/** Private admin notes on a shop or a user (embedded on their admin pages). */
new class extends Component {
    #[Locked]
    public ?int $shopId = null;

    #[Locked]
    public ?int $userId = null;

    public string $body = '';

    public function mount(?int $shopId = null, ?int $userId = null): void
    {
        abort_unless(auth()->user()?->is_admin, 404);
        $this->shopId = $shopId;
        $this->userId = $userId;
    }

    public function add(): void
    {
        abort_unless(auth()->user()?->is_admin, 404);
        $this->validate(['body' => 'required|string|max:5000']);

        AdminNote::create(['author_id' => auth()->id(), 'shop_id' => $this->shopId, 'user_id' => $this->userId, 'body' => trim($this->body)]);
        $this->reset('body');
    }

    public function delete(int $id): void
    {
        abort_unless(auth()->user()?->is_admin, 404);
        $note = AdminNote::findOrFail($id);
        abort_unless($note->author_id === auth()->id() || auth()->user()->isAdminOwner(), 403);
        $note->delete();
    }

    public function with(): array
    {
        return [
            'notes' => AdminNote::with('author:id,name')
                ->when($this->shopId, fn ($q) => $q->where('shop_id', $this->shopId))
                ->when($this->userId, fn ($q) => $q->where('user_id', $this->userId))
                ->latest()->get(),
        ];
    }
}; ?>

<section class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
    <flux:heading size="lg">Notes</flux:heading>
    <flux:text class="text-sm">Only platform admins see these.</flux:text>

    <form wire:submit="add" class="mt-4 space-y-2">
        <flux:textarea wire:model="body" rows="2" placeholder="e.g. Called 3 Dec, promised a free month if they publish this week." />
        <flux:button type="submit" size="sm" variant="primary">Add note</flux:button>
    </form>

    <div class="mt-4 space-y-3">
        @foreach ($notes as $note)
            <div class="group rounded-lg bg-zinc-50 p-3 text-sm dark:bg-zinc-700/40" wire:key="note-{{ $note->id }}">
                <p class="whitespace-pre-line">{{ $note->body }}</p>
                <div class="mt-1 flex items-center justify-between text-xs text-zinc-500">
                    <span>{{ $note->author?->name ?? 'Deleted admin' }} · {{ $note->created_at->format('j M Y, H:i') }}</span>
                    @if ($note->author_id === auth()->id() || auth()->user()->isAdminOwner())
                        <button type="button" wire:click="delete({{ $note->id }})" wire:confirm="Delete this note?" class="opacity-0 transition hover:text-red-600 group-hover:opacity-100 focus:opacity-100">Delete</button>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</section>
