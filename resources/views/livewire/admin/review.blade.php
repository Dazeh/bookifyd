<?php

use App\Models\ActivityLog;
use App\Models\Shop;
use App\Models\ShopReport;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.admin'), Title('Review')] class extends Component {
    use WithPagination;

    #[Url(except: 'reports')]
    public string $tab = 'reports';

    #[Url(except: false)]
    public bool $showResolved = false;

    public ?int $resolving = null;

    public string $resolution = '';

    public function markReviewed(int $shopId): void
    {
        $shop = Shop::findOrFail($shopId);
        $shop->forceFill(['site_reviewed_at' => now()])->save();
        ActivityLog::record('admin.site_reviewed', 'Reviewed the website', $shop);
        Flux::toast("Marked {$shop->name} as reviewed.", variant: 'success');
    }

    public function startResolving(int $id): void
    {
        $this->resolving = $id;
        $this->resolution = '';
        Flux::modal('resolve')->show();
    }

    public function resolve(): void
    {
        $this->validate(['resolution' => 'required|string|max:500']);
        $report = ShopReport::where('status', 'open')->findOrFail($this->resolving);
        $report->update(['status' => 'resolved', 'resolution' => trim($this->resolution), 'resolved_by' => auth()->id(), 'resolved_at' => now()]);
        ActivityLog::record('admin.report_resolved', "Resolved a report ({$report->reasonLabel()}): {$report->resolution}", $report->shop);

        $this->resolving = null;
        Flux::modal('resolve')->close();
        Flux::toast('Report resolved.', variant: 'success');
    }

    /** Live websites never reviewed, or published again since. */
    private function unreviewed()
    {
        return Shop::published()->with('owner')
            ->where(fn ($q) => $q->whereNull('site_reviewed_at')
                ->orWhereExists(fn ($v) => $v->select(DB::raw(1))->from('site_versions')
                    ->whereColumn('site_versions.shop_id', 'shops.id')
                    ->whereColumn('site_versions.created_at', '>', 'shops.site_reviewed_at')));
    }

    public function with(): array
    {
        return [
            'openCount' => ShopReport::where('status', 'open')->count(),
            'unreviewedCount' => $this->unreviewed()->count(),
            'reports' => $this->tab === 'reports'
                ? ShopReport::with('shop', 'resolver')->where('status', $this->showResolved ? 'resolved' : 'open')->latest()->paginate(20)
                : null,
            'sites' => $this->tab === 'websites' ? $this->unreviewed()->orderByRaw('site_reviewed_at is not null')->latest('updated_at')->paginate(20) : null,
        ];
    }
}; ?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl">Review</flux:heading>
        <flux:subheading>Reports from visitors, and live websites to look over.</flux:subheading>
    </div>

    <flux:navbar class="border-b border-zinc-200 dark:border-zinc-700">
        <flux:navbar.item wire:click="$set('tab', 'reports')" :current="$tab === 'reports'" :badge="$openCount ?: null">Reports</flux:navbar.item>
        <flux:navbar.item wire:click="$set('tab', 'websites')" :current="$tab === 'websites'" :badge="$unreviewedCount ?: null">Websites to review</flux:navbar.item>
    </flux:navbar>

    @if ($tab === 'reports')
        <div class="flex items-center justify-between gap-3">
            <flux:text class="text-sm">Sent with "Report" at the bottom of every shop's website.</flux:text>
            <flux:switch wire:model.live="showResolved" label="Show resolved" />
        </div>

        <div class="space-y-3">
            @forelse ($reports as $report)
                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" wire:key="report-{{ $report->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <flux:link :href="route('admin.shops.show', $report->shop_id)" wire:navigate class="font-semibold">{{ $report->shop->name }}</flux:link>
                                <flux:badge size="sm" :color="in_array($report->reason, ['scam', 'misleading']) ? 'red' : 'amber'">{{ $report->reasonLabel() }}</flux:badge>
                            </div>
                            <flux:text class="mt-1 text-xs">
                                {{ $report->created_at->format('j M Y, H:i') }} ·
                                {{ $report->reporter_name ?: 'Anonymous' }}{{ $report->reporter_email ? ' ('.$report->reporter_email.')' : '' }}
                            </flux:text>
                        </div>
                        <div class="flex gap-2">
                            <flux:button size="sm" icon="arrow-top-right-on-square" :href="$report->shop->bookingUrl()" target="_blank">Website</flux:button>
                            @if ($report->status === 'open')
                                <flux:button size="sm" variant="primary" wire:click="startResolving({{ $report->id }})">Resolve</flux:button>
                            @endif
                        </div>
                    </div>
                    <p class="mt-3 whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-300">{{ $report->details }}</p>
                    @if ($report->status === 'resolved')
                        <flux:text class="mt-3 border-t border-zinc-200 pt-3 text-sm dark:border-zinc-700">
                            <strong>Resolved</strong> by {{ $report->resolver?->name ?? 'an admin' }} on {{ $report->resolved_at->format('j M Y') }}: {{ $report->resolution }}
                        </flux:text>
                    @endif
                </div>
            @empty
                <div class="rounded-xl border border-dashed border-zinc-300 px-4 py-10 text-center text-sm text-zinc-500 dark:border-zinc-600">
                    {{ $showResolved ? 'No resolved reports.' : 'No open reports.' }}
                </div>
            @endforelse
            {{ $reports->links() }}
        </div>
    @else
        <flux:text class="text-sm">Live websites nobody has reviewed, or that have been published again since. Have a look, then mark them reviewed (or suspend the shop from its page).</flux:text>
        <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @forelse ($sites as $shop)
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm" wire:key="site-{{ $shop->id }}">
                    <span>
                        <flux:link :href="route('admin.shops.show', $shop->id)" wire:navigate class="font-medium">{{ $shop->name }}</flux:link>
                        <span class="block text-xs text-zinc-500">
                            {{ $shop->site_reviewed_at ? 'Changed since your review on '.$shop->site_reviewed_at->format('j M') : 'Never reviewed' }} · {{ $shop->owner->email }}
                        </span>
                    </span>
                    <span class="flex gap-2">
                        <flux:button size="sm" icon="arrow-top-right-on-square" :href="$shop->bookingUrl()" target="_blank">Open website</flux:button>
                        <flux:button size="sm" variant="primary" icon="check" wire:click="markReviewed({{ $shop->id }})">Looks fine</flux:button>
                    </span>
                </div>
            @empty
                <div class="px-4 py-10 text-center text-sm text-zinc-500">All caught up.</div>
            @endforelse
        </div>
        {{ $sites->links() }}
    @endif

    <flux:modal name="resolve" class="w-full max-w-md">
        <form wire:submit="resolve" class="space-y-6">
            <div>
                <flux:heading size="lg">Resolve report</flux:heading>
                <flux:text class="mt-2">Note what you found and did. To take the shop offline, suspend it from its page.</flux:text>
            </div>
            <flux:textarea wire:model="resolution" label="What happened" rows="3" placeholder="e.g. Checked the website: genuine business, nothing wrong." />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Resolve</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
