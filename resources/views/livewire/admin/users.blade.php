<?php

use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.admin'), Title('Users')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    // "Add user"
    public string $newName = '';
    public string $newEmail = '';
    public bool $sendWelcome = true;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function addUser(): void
    {
        $this->validate([
            'newName' => ['required', 'string', 'max:255'],
            'newEmail' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
        ], ['newEmail.unique' => 'Someone already has an account with that email.'], ['newName' => 'name', 'newEmail' => 'email']);

        $user = \App\Support\AdminAccounts::create($this->newName, $this->newEmail, $this->sendWelcome);

        session()->flash('status', $this->sendWelcome ? "Account made. {$user->name} has been emailed a link to choose a password." : 'Account made.');
        $this->redirectRoute('admin.users.show', $user, navigate: true);
    }

    public function with(): array
    {
        $term = trim($this->search);

        return [
            'users' => User::with('ownedShops:id,owner_id,name')
                ->withCount(['staffMemberships as works_at_count' => fn ($q) => $q->where('is_active', true)])
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")))
                ->latest()
                ->paginate(25),
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">Users</flux:heading>
            <flux:subheading>Everyone with an account: shop owners, their teams and clients.</flux:subheading>
        </div>
        <div class="flex gap-2">
            <flux:button size="sm" icon="building-storefront" :href="route('shop.create')" wire:navigate>Add shop</flux:button>
            <flux:modal.trigger name="add-user">
                <flux:button size="sm" variant="primary" icon="user-plus">Add user</flux:button>
            </flux:modal.trigger>
        </div>
    </div>

    <flux:modal name="add-user" class="w-full max-w-md">
        <form wire:submit="addUser" class="space-y-5">
            <div>
                <flux:heading size="lg">Add user</flux:heading>
                <flux:text class="mt-1">To give them a business too, use Add shop instead: it can make the account for you.</flux:text>
            </div>
            <flux:input wire:model="newName" label="Name" required />
            <flux:input wire:model="newEmail" type="email" label="Email" required />
            <flux:checkbox wire:model="sendWelcome" label="Email them a link to choose a password" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Add user</flux:button>
            </div>
        </form>
    </flux:modal>

    @if (session('status'))
        <flux:callout icon="check-circle" variant="success" :heading="session('status')" />
    @endif

    <div class="w-full sm:w-72">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Name, email or phone" />
    </div>

    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                <tr>
                    <th class="px-4 py-3">User</th>
                    <th class="px-4 py-3">Owns</th>
                    <th class="px-4 py-3 text-right">Works at</th>
                    <th class="px-4 py-3">Joined</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($users as $user)
                    <tr wire:key="user-{{ $user->id }}">
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.users.show', $user) }}" class="font-medium hover:underline" wire:navigate>{{ $user->name }}</a>
                            @if ($user->is_admin)
                                <flux:badge size="sm" color="red" class="ml-1">Admin</flux:badge>
                            @endif
                            <div class="text-xs text-zinc-500">
                                {{ $user->email }}
                                @unless ($user->email_verified_at) · <span class="text-amber-600">unverified</span> @endunless
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            @forelse ($user->ownedShops as $shop)
                                <a href="{{ route('admin.shops.show', $shop->id) }}" class="block hover:underline" wire:navigate>{{ $shop->name }}</a>
                            @empty
                                <span class="text-zinc-400">—</span>
                            @endforelse
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $user->works_at_count ?: '—' }}</td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $user->created_at->format('j M Y') }}</td>
                        <td class="px-4 py-3 text-right">
                            <flux:button size="xs" variant="ghost" :href="route('admin.users.show', $user)" wire:navigate>Edit</flux:button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-zinc-500">No users match.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $users->links() }}
</div>
