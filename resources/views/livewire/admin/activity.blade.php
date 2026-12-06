<?php

use App\Models\ActivityLog;
use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.admin'), Title('Activity log')] class extends Component {
    use WithPagination;

    /** admin: only what admins did (the audit log); all: everything, including shops and Stripe. */
    #[Url(except: 'admin')]
    public string $scope = 'admin';

    #[Url(except: '')]
    public string $actor = '';

    #[Url(except: '')]
    public string $search = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        $term = trim($this->search);

        return [
            'entries' => ActivityLog::with('actor:id,name', 'shop:id,name', 'user:id,name,email')
                ->when($this->scope === 'admin', fn ($q) => $q->where('by_admin', true))
                ->when($this->actor !== '', fn ($q) => $q->where('actor_id', $this->actor))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->where('description', 'like', "%{$term}%")
                    ->orWhereHas('shop', fn ($s) => $s->where('name', 'like', "%{$term}%"))
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$term}%"))))
                ->latest('id')
                ->paginate(40),
            'admins' => User::where('is_admin', true)->orderBy('name')->get(['id', 'name']),
        ];
    }
}; ?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl">Activity log</flux:heading>
        <flux:subheading>Who did what, and when. Admin actions are kept permanently, including everything done while logged in as someone else.</flux:subheading>
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <flux:select wire:model.live="scope" class="w-56">
            <flux:select.option value="admin">Admin actions</flux:select.option>
            <flux:select.option value="all">Everything</flux:select.option>
        </flux:select>
        <flux:select wire:model.live="actor" class="w-48">
            <flux:select.option value="">Anyone</flux:select.option>
            @foreach ($admins as $admin)
                <flux:select.option :value="$admin->id">{{ $admin->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <div class="w-full sm:w-72">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search" />
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                <tr>
                    <th class="px-4 py-3">When</th>
                    <th class="px-4 py-3">Who</th>
                    <th class="px-4 py-3">What</th>
                    <th class="px-4 py-3">About</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($entries as $entry)
                    <tr wire:key="activity-{{ $entry->id }}">
                        <td class="whitespace-nowrap px-4 py-3 text-zinc-500" title="{{ $entry->created_at->format('j M Y, H:i:s') }}">{{ $entry->created_at->format('j M, H:i') }}</td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $entry->actorLabel() }}</td>
                        <td class="px-4 py-3">{{ $entry->description }}</td>
                        <td class="px-4 py-3">
                            @if ($entry->shop)
                                <flux:link :href="route('admin.shops.show', $entry->shop_id)" wire:navigate>{{ $entry->shop->name }}</flux:link>
                            @endif
                            @if ($entry->user)
                                <flux:link class="block" :href="route('admin.users.show', $entry->user_id)" wire:navigate>{{ $entry->user->email }}</flux:link>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-10 text-center text-zinc-500">Nothing logged{{ $search ? ' matches' : ' yet' }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $entries->links() }}
</div>
