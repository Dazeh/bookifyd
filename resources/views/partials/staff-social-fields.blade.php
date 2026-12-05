{{-- Instagram, TikTok and Facebook fields (see App\Livewire\Concerns\EditsStaffProfile). --}}
<div class="space-y-3">
    <div>
        <flux:heading size="sm">Social media</flux:heading>
        <flux:text class="text-sm">Optional. Type a username or paste a link to their profile.</flux:text>
    </div>
    <div class="grid gap-4 sm:grid-cols-3">
        <flux:input wire:model="instagram" label="Instagram" placeholder="@username" />
        <flux:input wire:model="facebook" label="Facebook" placeholder="Page name or link" />
        <flux:input wire:model="tiktok" label="TikTok" placeholder="@username" />
    </div>
</div>
