{{-- Move up / down / remove for an item in a website builder list. Needs $id, $field, $n, $count, $what. --}}
<div class="flex shrink-0 items-start">
    <flux:button size="sm" variant="ghost" icon="chevron-up" wire:click="moveItem('{{ $id }}', '{{ $field }}', {{ $n }}, {{ $n - 1 }})" :disabled="$n === 0" aria-label="Move {{ $what }} up" />
    <flux:button size="sm" variant="ghost" icon="chevron-down" wire:click="moveItem('{{ $id }}', '{{ $field }}', {{ $n }}, {{ $n + 1 }})" :disabled="$n === $count - 1" aria-label="Move {{ $what }} down" />
    <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeItem('{{ $id }}', '{{ $field }}', {{ $n }})" aria-label="Remove {{ $what }}" />
</div>
