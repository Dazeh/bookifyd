<?php

use App\Models\ActivityLog;
use App\Models\BusinessType;
use App\Models\Shop;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('Business types')] class extends Component {
    public ?int $editing = null;

    public string $name = '';
    public string $plural = '';
    public string $staff_noun = 'stylist';

    /** The type being removed, and where its shops go. */
    public ?int $removing = null;
    public string $moveTo = '';

    private function type(int $id): BusinessType
    {
        return BusinessType::findOrFail($id);
    }

    public function create(): void
    {
        $this->reset('editing', 'name', 'plural', 'staff_noun');
        $this->resetValidation();
        Flux::modal('business-type')->show();
    }

    public function edit(int $id): void
    {
        $type = $this->type($id);
        $this->editing = $type->id;
        $this->fill($type->only('name', 'plural', 'staff_noun'));
        $this->resetValidation();
        Flux::modal('business-type')->show();
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('business_types', 'name')->ignore($this->editing)],
            'plural' => ['nullable', 'string', 'max:60'],
            'staff_noun' => ['required', 'string', 'max:40'],
        ], [], ['staff_noun' => 'team member title']);

        $data['plural'] = trim((string) $data['plural']) ?: Str::plural($data['name']);
        $data['staff_noun'] = Str::lower(trim($data['staff_noun']));

        if ($this->editing) {
            $type = tap($this->type($this->editing))->update($data);
        } else {
            $type = BusinessType::create($data + ['sort_order' => (int) BusinessType::max('sort_order') + 1]);
        }

        ActivityLog::record('admin.business_type', ($this->editing ? 'Edited' : 'Added').' business type "'.$type->name.'"');
        Flux::modal('business-type')->close();
        Flux::toast(variant: 'success', text: $this->editing ? 'Saved.' : "Added {$type->name}.");
    }

    /** Hidden types aren't offered to new businesses or in search filters; shops already using one keep it. */
    public function toggle(int $id): void
    {
        $type = $this->type($id);

        if ($type->is_active && BusinessType::where('is_active', true)->count() === 1) {
            Flux::toast(variant: 'danger', text: 'Keep at least one type on offer.');

            return;
        }

        $type->update(['is_active' => ! $type->is_active]);
        ActivityLog::record('admin.business_type', ($type->is_active ? 'Showed' : 'Hid').' business type "'.$type->name.'"');
        Flux::toast(text: $type->is_active ? "{$type->name} is on offer again." : "{$type->name} is hidden from sign-up and search.");
    }

    public function move(int $id, int $by): void
    {
        $ids = BusinessType::cached()->pluck('id')->values()->all();
        $from = array_search($id, $ids, true);
        $to = $from === false ? false : $from + $by;

        if ($to === false || $to < 0 || $to >= count($ids)) {
            return;
        }

        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
        DB::transaction(fn () => collect($ids)->each(fn ($typeId, $i) => BusinessType::whereKey($typeId)->update(['sort_order' => $i])));
        \Illuminate\Support\Facades\Cache::forget('business-types');
    }

    public function confirmRemove(int $id): void
    {
        $this->removing = $this->type($id)->id;
        $this->moveTo = (string) BusinessType::where('id', '!=', $id)->where('is_active', true)->orderBy('sort_order')->value('id');
        $this->resetValidation();
        Flux::modal('remove-type')->show();
    }

    /** Delete the type; any shops using it move to another one first. */
    public function remove(): void
    {
        $type = $this->type($this->removing ?? 0);
        $shops = $type->shops()->count();

        if (BusinessType::where('id', '!=', $type->id)->where('is_active', true)->doesntExist()) {
            $this->addError('moveTo', 'Keep at least one type on offer.');

            return;
        }

        $target = null;
        if ($shops) {
            $this->validate(['moveTo' => ['required', Rule::exists('business_types', 'id')->whereNot('id', $type->id)]], [], ['moveTo' => 'new type']);
            $target = $this->type((int) $this->moveTo);
        }

        DB::transaction(function () use ($type, $target) {
            if ($target) {
                Shop::where('business_type', $type->key)->update(['business_type' => $target->key]);
            }
            $type->delete();
        });

        ActivityLog::record('admin.business_type', 'Removed business type "'.$type->name.'"'.($target ? ", moving $shops ".Str::plural('shop', $shops)." to {$target->name}" : ''));
        Flux::modal('remove-type')->close();
        $this->removing = null;
        Flux::toast(variant: 'success', text: "Removed {$type->name}.".($target ? " $shops ".Str::plural('shop', $shops)." moved to {$target->name}." : ''));
    }

    public function with(): array
    {
        $counts = Shop::toBase()->selectRaw('business_type, count(*) as total')->groupBy('business_type')->pluck('total', 'business_type');
        $removing = $this->removing ? BusinessType::find($this->removing) : null;

        return [
            'types' => BusinessType::orderBy('sort_order')->orderBy('id')->get(),
            'counts' => $counts,
            'removingType' => $removing,
            'removingCount' => $removing ? (int) ($counts[$removing->key] ?? 0) : 0,
        ];
    }
}; ?>

<div class="max-w-4xl space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">Business types</flux:heading>
            <flux:subheading>What businesses choose when they sign up, and what clients filter by when they search.</flux:subheading>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">Add type</flux:button>
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800">
                <tr>
                    <th class="w-16 px-3 py-3"><span class="sr-only">Order</span></th>
                    <th class="px-4 py-3">Type</th>
                    <th class="px-4 py-3">Team members are</th>
                    <th class="px-4 py-3 text-right">Shops</th>
                    <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($types as $type)
                    <tr wire:key="type-{{ $type->id }}" @class(['opacity-60' => ! $type->is_active])>
                        <td class="px-3 py-3">
                            <div class="flex">
                                <flux:button size="xs" variant="ghost" icon="chevron-up" wire:click="move({{ $type->id }}, -1)" :disabled="$loop->first" aria-label="Move up" />
                                <flux:button size="xs" variant="ghost" icon="chevron-down" wire:click="move({{ $type->id }}, 1)" :disabled="$loop->last" aria-label="Move down" />
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2 font-medium">
                                {{ $type->name }}
                                @unless ($type->is_active)
                                    <flux:badge size="sm">Hidden</flux:badge>
                                @endunless
                            </div>
                            <div class="text-xs text-zinc-500">Browsing: {{ $type->plural }}</div>
                        </td>
                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">{{ Str::plural($type->staff_noun) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $counts[$type->key] ?? 0 }}</td>
                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-1">
                                <flux:button size="sm" variant="ghost" wire:click="edit({{ $type->id }})">Edit</flux:button>
                                <flux:button size="sm" variant="ghost" wire:click="toggle({{ $type->id }})">{{ $type->is_active ? 'Hide' : 'Show' }}</flux:button>
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="confirmRemove({{ $type->id }})" aria-label="Remove {{ $type->name }}" />
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <flux:text class="text-sm">
        <strong>Hide</strong> takes a type off the sign-up form and search filters; shops already using it keep it.
        <strong>Remove</strong> deletes it and moves its shops to another type.
    </flux:text>

    <flux:modal name="business-type" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editing ? 'Edit business type' : 'Add a business type' }}</flux:heading>
            <flux:input wire:model="name" label="Name" placeholder="e.g. Lash & brow studio" required />
            <flux:input wire:model="plural" label="Name when browsing" placeholder="e.g. Lash & brow studios" description="Shown on the homepage and search filters. Leave empty to add an 's'." />
            <flux:input wire:model="staff_noun" label="What a team member is called" placeholder="e.g. lash technician" description="Used in job titles and booking wording: &quot;Choose your stylist&quot;." required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ $editing ? 'Save' : 'Add' }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="remove-type" class="w-full max-w-md">
        @if ($removingType)
            <form wire:submit="remove" class="space-y-5">
                <flux:heading size="lg">Remove {{ $removingType->name }}?</flux:heading>
                @if ($removingCount)
                    <flux:text>{{ $removingCount }} {{ Str::plural('shop', $removingCount) }} {{ $removingCount === 1 ? 'uses' : 'use' }} this type. Choose what they become.</flux:text>
                    <flux:select wire:model="moveTo" label="Move them to">
                        @foreach ($types->where('id', '!=', $removingType->id) as $other)
                            <flux:select.option :value="$other->id">{{ $other->name }}{{ $other->is_active ? '' : ' (hidden)' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @else
                    <flux:text>No shops use it.</flux:text>
                @endif
                <flux:error name="moveTo" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="danger">Remove</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
