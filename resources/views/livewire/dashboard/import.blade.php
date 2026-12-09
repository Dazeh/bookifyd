<?php

use App\Models\ActivityLog;
use App\Services\Importer;
use App\Support\CurrentShop;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Title('Import clients and bookings')] class extends Component {
    use WithFileUploads;

    #[Url(except: 'clients')]
    public string $type = 'clients';

    public $file = null;

    /** The uploaded file, kept in storage/app/private/imports/{shop}/{token}.csv until it's imported. */
    public string $token = '';
    public string $fileName = '';

    /** field => column index ('' = not in the file). */
    public array $mapping = [];

    /** Service and team member names found in the file, and which of the shop's each one is. */
    public array $serviceNames = [];
    public array $serviceChoice = [];
    public array $staffNames = [];
    public array $staffChoice = [];
    public string $defaultStaff = '';

    public string $dateOrder = 'dmy';
    public bool $remind = false;

    public ?array $result = null;

    public function updatedType(): void
    {
        $this->resetFile();
    }

    public function updatedFile(): void
    {
        $this->validate(['file' => ['required', 'file', 'max:10240', function ($attribute, $file, $fail) {
            $csv = in_array(strtolower($file->getClientOriginalExtension()), ['csv', 'txt'], true)
                || str_starts_with((string) $file->getMimeType(), 'text/');
            if (! $csv) {
                $fail('Upload a CSV file. Most systems export one, or save your spreadsheet as CSV.');
            }
        }]]);

        $shop = CurrentShop::getOrFail();
        $this->forgetStored();
        foreach (Storage::disk('local')->files("imports/{$shop->id}") as $old) {   // abandoned uploads
            if (Storage::disk('local')->lastModified($old) < now()->subDay()->timestamp) {
                Storage::disk('local')->delete($old);
            }
        }
        $this->token = (string) Str::uuid();
        $name = $this->file->getClientOriginalName();
        $this->fileName = mb_check_encoding($name, 'UTF-8') && $name !== '' ? mb_substr($name, 0, 120) : 'Your file';
        $this->file->storeAs("imports/{$shop->id}", "{$this->token}.csv", 'local');
        $this->file = null;
        $this->result = null;

        $data = $this->data();
        if ($data['headers'] === [] || $data['rows'] === []) {
            $this->forgetStored();
            $this->addError('file', "That file doesn't have a heading row and at least one row underneath.");

            return;
        }

        $this->mapping = array_map(fn ($i) => $i === null ? '' : (string) $i, Importer::guessMapping($this->type, $data['headers']));
        if ($this->type === 'bookings') {
            $this->matchNames($data['rows']);
        }
        $this->detectDateOrder($data['rows']);
    }

    public function updatedMapping($value, $key): void
    {
        if ($this->type === 'bookings' && in_array($key, ['service', 'staff'], true)) {
            $this->matchNames($this->data()['rows']);
        }
        if ($key === 'date') {
            $this->detectDateOrder($this->data()['rows']);
        }
    }

    public function resetFile(): void
    {
        $this->forgetStored();
        $this->reset('file', 'mapping', 'serviceNames', 'serviceChoice', 'staffNames', 'staffChoice', 'defaultStaff', 'result');
        $this->resetErrorBag();
    }

    public function import(): void
    {
        abort_if($this->token === '', 422);

        $shop = CurrentShop::getOrFail();
        $this->result = $this->run(dryRun: false);
        $this->result['type'] = $this->type;

        $summary = $this->type === 'bookings'
            ? "Imported {$this->result['created']} ".Str::plural('booking', $this->result['created'])." from {$this->fileName}"
            : "Imported {$this->result['created']} new ".Str::plural('client', $this->result['created'])." from {$this->fileName}";
        ActivityLog::record('shop.imported', $summary, $shop, auth()->user(), array_diff_key($this->result, ['errors' => 1]));

        $this->forgetStored();
        $this->reset('mapping', 'serviceNames', 'serviceChoice', 'staffNames', 'staffChoice', 'defaultStaff');
        unset($this->preview);
    }

    /** What would happen, worked out without saving anything. */
    #[Computed]
    public function preview(): ?array
    {
        return $this->token === '' ? null : $this->run(dryRun: true);
    }

    #[Computed]
    public function headers(): array
    {
        return $this->token === '' ? [] : $this->data()['headers'];
    }

    #[Computed]
    public function sample(): array
    {
        return $this->token === '' ? [] : array_slice($this->data()['rows'], 0, 3);
    }

    #[Computed]
    public function rowCount(): int
    {
        return $this->token === '' ? 0 : count($this->data()['rows']);
    }

    #[Computed]
    public function truncated(): bool
    {
        return $this->token !== '' && $this->data()['truncated'];
    }

    public function with(): array
    {
        $shop = CurrentShop::getOrFail();

        return [
            'fields' => $this->type === 'bookings' ? Importer::BOOKING_FIELDS : Importer::CLIENT_FIELDS,
            'services' => $shop->services()->orderBy('name')->get(['id', 'name']),
            'staff' => $shop->staff()->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function run(bool $dryRun): array
    {
        $shop = CurrentShop::getOrFail();
        $rows = $this->data()['rows'];

        if ($this->type === 'clients') {
            return Importer::importClients($shop, $rows, $this->mapping, $dryRun);
        }

        $pick = fn (array $names, array $choices) => collect($names)
            ->mapWithKeys(fn ($name, $i) => [mb_strtolower($name) => (int) ($choices[$i] ?? 0) ?: null])->all();

        return Importer::importBookings(
            $shop, $rows, $this->mapping,
            $pick($this->staffNames, $this->staffChoice),
            $pick($this->serviceNames, $this->serviceChoice),
            (int) $this->defaultStaff ?: null,
            $this->dateOrder, $this->remind, $dryRun,
        );
    }

    /** Pair each service and team member named in the file with the shop's own, by name. */
    private function matchNames(array $rows): void
    {
        $shop = CurrentShop::getOrFail();
        $match = function (array $names, $models) {
            return array_map(function ($name) use ($models) {
                $key = mb_strtolower($name);
                $hit = $models->first(fn ($m) => mb_strtolower($m->name) === $key)
                    ?? $models->first(fn ($m) => str_contains($key, mb_strtolower($m->name)) || str_contains(mb_strtolower($m->name), $key));

                return $hit ? (string) $hit->id : '';
            }, $names);
        };

        $column = fn ($field) => ($this->mapping[$field] ?? '') === '' ? null : (int) $this->mapping[$field];
        $services = $shop->services()->get(['id', 'name']);
        $staff = $shop->staff()->get(['id', 'name']);

        $this->serviceNames = array_slice(Importer::distinct($rows, $column('service')), 0, 100);
        $this->serviceChoice = $match($this->serviceNames, $services);
        $this->staffNames = array_slice(Importer::distinct($rows, $column('staff')), 0, 50);
        $this->staffChoice = $match($this->staffNames, $staff);
        $this->defaultStaff = $staff->count() === 1 ? (string) $staff->first()->id : $this->defaultStaff;
    }

    /** A date like 25/12 can only be day first; 12/25 only month first. */
    private function detectDateOrder(array $rows): void
    {
        $column = $this->mapping['date'] ?? '';
        if ($column === '') {
            return;
        }
        foreach ($rows as $row) {
            if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.]\d{2,4}/', $row[(int) $column] ?? '', $m)) {
                if ((int) $m[1] > 12) {
                    $this->dateOrder = 'dmy';

                    return;
                }
                if ((int) $m[2] > 12) {
                    $this->dateOrder = 'mdy';

                    return;
                }
            }
        }
    }

    private function path(): string
    {
        abort_unless(Str::isUuid($this->token), 422);

        return Storage::disk('local')->path('imports/'.CurrentShop::getOrFail()->id."/{$this->token}.csv");
    }

    private array $parsed = [];

    private function data(): array
    {
        if ($this->parsed === []) {
            $path = $this->path();
            abort_unless(is_file($path), 410, 'That upload has expired. Please upload the file again.');
            $this->parsed = Importer::read($path);
        }

        return $this->parsed;
    }

    private function forgetStored(): void
    {
        if ($this->token !== '' && Str::isUuid($this->token)) {
            @unlink($this->path());
        }
        $this->token = '';
        $this->fileName = '';
        $this->parsed = [];
    }
}; ?>

<div class="mx-auto max-w-4xl space-y-6">
    <div>
        <flux:link :href="route('dashboard.customers')" wire:navigate class="text-sm">&larr; Clients</flux:link>
        <flux:heading size="xl" class="mt-2">Import clients and bookings</flux:heading>
        <flux:text class="mt-1">Moving from another booking system? Export your clients or appointments as a CSV file and bring them in here. Nobody gets an email or text about it.</flux:text>
    </div>

    <flux:radio.group wire:model.live="type" variant="segmented" class="max-w-sm">
        <flux:radio value="clients" label="Clients" icon="users" />
        <flux:radio value="bookings" label="Bookings" icon="calendar" />
    </flux:radio.group>

    @if ($result)
        <div class="rounded-xl border border-green-200 bg-green-50 p-5 dark:border-green-900 dark:bg-green-950/40">
            <div class="flex items-start gap-3">
                <flux:icon.check-circle class="size-6 shrink-0 text-green-600" />
                <div class="space-y-1">
                    @if ($result['type'] === 'bookings')
                        <flux:heading>{{ number_format($result['created']) }} {{ Str::plural('booking', $result['created']) }} imported</flux:heading>
                        <flux:text>{{ number_format($result['clients']) }} new {{ Str::plural('client', $result['clients']) }} added along the way, {{ number_format($result['skipped']) }} {{ Str::plural('row', $result['skipped']) }} skipped.</flux:text>
                    @else
                        <flux:heading>{{ number_format($result['created']) }} new {{ Str::plural('client', $result['created']) }} imported</flux:heading>
                        <flux:text>{{ number_format($result['updated']) }} already here had missing details filled in, {{ number_format($result['skipped']) }} {{ Str::plural('row', $result['skipped']) }} skipped.</flux:text>
                    @endif
                    <div class="flex gap-3 pt-2">
                        <flux:button size="sm" :href="route($result['type'] === 'bookings' ? 'dashboard.calendar' : 'dashboard.customers')" wire:navigate>{{ $result['type'] === 'bookings' ? 'Open the calendar' : 'See your clients' }}</flux:button>
                        <flux:button size="sm" variant="ghost" wire:click="$set('result', null)">Import another file</flux:button>
                    </div>
                </div>
            </div>
            @if ($result['errors'])
                <details class="mt-4 text-sm text-zinc-600 dark:text-zinc-400">
                    <summary class="cursor-pointer">Why rows were skipped</summary>
                    <ul class="mt-2 list-disc space-y-0.5 pl-5">@foreach ($result['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul>
                </details>
            @endif
        </div>
    @endif

    @if ($token === '')
        @unless ($result)
            <label class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-zinc-300 px-6 py-12 text-center hover:border-brand hover:bg-brand/5 dark:border-zinc-600">
                <flux:icon.arrow-up-tray class="size-8 text-zinc-400" />
                <span class="font-medium">Choose a CSV file</span>
                <span class="text-sm text-zinc-500">
                    @if ($type === 'bookings')
                        One row per appointment, with the date, time, service, team member and client.
                    @else
                        One row per client, with their name and an email or phone number.
                    @endif
                    Up to {{ number_format(\App\Services\Importer::MAX_ROWS) }} rows.
                </span>
                <input type="file" wire:model="file" accept=".csv,text/csv" class="sr-only" />
                <span wire:loading wire:target="file" class="text-sm text-brand">Reading the file…</span>
            </label>
            <flux:error name="file" />

            <div class="rounded-xl bg-zinc-50 p-5 text-sm text-zinc-600 dark:bg-zinc-800/60 dark:text-zinc-400">
                <p class="font-medium text-zinc-800 dark:text-zinc-200">Where to find the export</p>
                <p class="mt-1">Most booking systems have one under Clients or Reports, often called "Export" or "Download CSV". If your list lives in a spreadsheet, use File → Save as (or Download) → CSV.</p>
                @if ($type === 'bookings')
                    <p class="mt-2">Import your clients first if you can: their notes and marketing choices come across that way. Add your services and team on Bookifyd before importing bookings, so each appointment has somewhere to go.</p>
                @endif
            </div>
        @endunless
    @else
        <div class="flex items-center justify-between gap-3 rounded-xl border border-zinc-200 px-4 py-3 dark:border-zinc-700">
            <div class="flex min-w-0 items-center gap-3">
                <flux:icon.document-text class="size-6 shrink-0 text-zinc-400" />
                <div class="min-w-0">
                    <div class="truncate font-medium">{{ $fileName }}</div>
                    <div class="text-sm text-zinc-500">{{ number_format($this->rowCount) }} {{ Str::plural('row', $this->rowCount) }}@if ($this->truncated) — only the first {{ number_format(\App\Services\Importer::MAX_ROWS) }} will be imported; split the file to bring in the rest @endif</div>
                </div>
            </div>
            <flux:button size="sm" variant="ghost" wire:click="resetFile">Choose another</flux:button>
        </div>

        <section class="space-y-3">
            <div>
                <flux:heading size="lg">Match the columns</flux:heading>
                <flux:text>We've guessed from the headings. Change anything that's wrong.</flux:text>
            </div>
            <div class="grid gap-x-6 gap-y-3 rounded-xl border border-zinc-200 p-4 sm:grid-cols-2 dark:border-zinc-700">
                @foreach ($fields as $field => $label)
                    <flux:select wire:model.live="mapping.{{ $field }}" :label="$label" size="sm" wire:key="map-{{ $type }}-{{ $field }}">
                        <flux:select.option value="">— Not in the file —</flux:select.option>
                        @foreach ($this->headers as $i => $header)
                            <flux:select.option value="{{ $i }}">{{ $header !== '' ? $header : 'Column '.($i + 1) }}@if (filled($this->sample[0][$i] ?? null)) (e.g. {{ Str::limit($this->sample[0][$i], 24) }})@endif</flux:select.option>
                        @endforeach
                    </flux:select>
                @endforeach
            </div>
            @if ($type === 'clients')
                <flux:text class="text-xs">Only match "Agreed to marketing" if those clients really did agree to hear from you.</flux:text>
            @endif
        </section>

        @if ($type === 'bookings')
            <section class="space-y-3">
                <flux:heading size="lg">Dates</flux:heading>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model.live="dateOrder" label="Dates like 03/04/2027 mean" size="sm">
                        <flux:select.option value="dmy">3 April (day first)</flux:select.option>
                        <flux:select.option value="mdy">March 4 (month first)</flux:select.option>
                    </flux:select>
                    <div class="pt-6">
                        <flux:checkbox wire:model.live="remind" label="Send the usual reminders for upcoming bookings" description="Off: your clients hear nothing until their next booking through Bookifyd." />
                    </div>
                </div>
            </section>

            @if ($serviceNames)
                <section class="space-y-3">
                    <div>
                        <flux:heading size="lg">Services</flux:heading>
                        <flux:text>Which of your services is each one? Appointments for a service left on "Skip" aren't imported.</flux:text>
                    </div>
                    <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                        @foreach ($serviceNames as $i => $name)
                            <div class="grid items-center gap-2 px-4 py-2 sm:grid-cols-2" wire:key="svc-{{ $i }}-{{ md5($name) }}">
                                <span class="truncate text-sm">{{ $name }}</span>
                                <flux:select wire:model.live="serviceChoice.{{ $i }}" size="sm">
                                    <flux:select.option value="">Skip these</flux:select.option>
                                    @foreach ($services as $service)
                                        <flux:select.option value="{{ $service->id }}">{{ $service->name }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </div>
                        @endforeach
                    </div>
                </section>
            @elseif (($mapping['service'] ?? '') === '')
                <flux:callout variant="warning" icon="exclamation-triangle" heading="Match the Service column above. Every booking needs a service." />
            @endif

            <section class="space-y-3">
                <div>
                    <flux:heading size="lg">Team</flux:heading>
                    <flux:text>{{ $staffNames ? 'Who is each person in the file?' : 'Who were these appointments with?' }}</flux:text>
                </div>
                <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                    @foreach ($staffNames as $i => $name)
                        <div class="grid items-center gap-2 px-4 py-2 sm:grid-cols-2" wire:key="stf-{{ $i }}-{{ md5($name) }}">
                            <span class="truncate text-sm">{{ $name }}</span>
                            <flux:select wire:model.live="staffChoice.{{ $i }}" size="sm">
                                <flux:select.option value="">Skip these</flux:select.option>
                                @foreach ($staff as $member)
                                    <flux:select.option value="{{ $member->id }}">{{ $member->name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                    @endforeach
                    <div class="grid items-center gap-2 px-4 py-2 sm:grid-cols-2">
                        <span class="text-sm text-zinc-500">{{ $staffNames ? 'Rows with nobody named' : 'Everyone in the file' }}</span>
                        <flux:select wire:model.live="defaultStaff" size="sm">
                            <flux:select.option value="">Skip these</flux:select.option>
                            @foreach ($staff as $member)
                                <flux:select.option value="{{ $member->id }}">{{ $member->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                </div>
            </section>
        @endif

        @php
            $p = $this->preview;
        @endphp
        <section class="sticky bottom-4 rounded-xl border border-zinc-200 bg-white p-4 shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="text-sm" wire:loading.class="opacity-50">
                    @if ($type === 'bookings')
                        <span class="font-semibold">{{ number_format($p['created']) }}</span> {{ Str::plural('booking', $p['created']) }} ready,
                        <span class="font-semibold">{{ number_format($p['clients']) }}</span> new {{ Str::plural('client', $p['clients']) }},
                    @else
                        <span class="font-semibold">{{ number_format($p['created']) }}</span> new {{ Str::plural('client', $p['created']) }},
                        <span class="font-semibold">{{ number_format($p['updated']) }}</span> to fill in,
                    @endif
                    <span class="{{ $p['skipped'] ? 'font-semibold text-amber-600' : '' }}">{{ number_format($p['skipped']) }} to skip</span>
                </div>
                <flux:button variant="primary" wire:click="import" :disabled="$p['created'] + ($p['updated'] ?? 0) === 0" wire:loading.attr="disabled" wire:target="import">
                    <span wire:loading.remove wire:target="import">Import</span>
                    <span wire:loading wire:target="import">Importing…</span>
                </flux:button>
            </div>
            @if ($p['errors'])
                <details class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">
                    <summary class="cursor-pointer">Rows that will be skipped</summary>
                    <ul class="mt-2 max-h-48 list-disc space-y-0.5 overflow-y-auto pl-5">@foreach ($p['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul>
                </details>
            @endif
        </section>
    @endif
</div>
