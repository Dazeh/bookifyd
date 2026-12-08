<?php

use App\Models\ActivityLog;
use App\Models\EmailLog;
use App\Support\Health;
use Flux\Flux;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.admin'), Title('System health')] class extends Component {
    /** Scheduled tasks (routes/console.php), and how long since their last run before it's a worry (minutes). */
    private const TASKS = [
        'bookings:expire-holds' => ['Releases unpaid deposit holds', 20],
        'bookings:send-reminders' => ['Sends appointment reminders', 60],
        'calendars:sync' => ['Syncs staff calendars', 60],
        'bookings:request-reviews' => ['Asks clients for reviews', 180],
        'billing:apply-price-changes' => ['Applies scheduled price changes', 180],
        'billing:sync' => ['Checks subscriptions with Stripe', 26 * 60],
        'analytics:rollup' => ['Totals website visits', 26 * 60],
        'platform:snapshot' => ['Records revenue history', 26 * 60],
        'shops:nudge' => ['Sends setup reminders', 26 * 60],
        'bookings:send-rebook-reminders' => ['Sends rebooking reminders', 26 * 60],
        'waitlist-prune' => ['Clears old waitlist entries', 26 * 60],
        'booking-photos-prune' => ['Deletes old client photos', 26 * 60],
        'model:prune' => ['Forgets old errors', 26 * 60],
    ];

    public function resolveError(int $id): void
    {
        \App\Models\ErrorReport::whereKey($id)->update(['resolved_at' => now()]);
        Flux::toast("Marked as fixed. You'll hear if it happens again.", variant: 'success');
    }

    public function resolveAllErrors(): void
    {
        \App\Models\ErrorReport::open()->update(['resolved_at' => now()]);
        Flux::toast('All marked as fixed.', variant: 'success');
    }

    public function retryJob(string $uuid): void
    {
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        ActivityLog::record('admin.retried_job', 'Retried a failed queue job');
        Flux::toast('Put back on the queue. It runs within a minute.', variant: 'success');
    }

    public function retryAll(): void
    {
        Artisan::call('queue:retry', ['id' => ['all']]);
        ActivityLog::record('admin.retried_job', 'Retried all failed queue jobs');
        Flux::toast('All failed jobs put back on the queue.', variant: 'success');
    }

    public function forgetJob(string $uuid): void
    {
        Artisan::call('queue:forget', ['id' => $uuid]);
        ActivityLog::record('admin.deleted_job', 'Deleted a failed queue job');
        Flux::toast('Deleted.', variant: 'success');
    }

    public function with(): array
    {
        $ran = Health::tasks();
        $tasks = collect(self::TASKS)->map(function ($meta, $command) use ($ran) {
            $last = collect($ran)->first(fn ($run, $name) => str_starts_with($name, $command));

            return [
                'command' => $command, 'label' => $meta[0], 'last' => $last,
                'ok' => $last && $last['ok'] && $last['at']->gt(now()->subMinutes($meta[1])),
            ];
        });

        $scheduler = Health::get('scheduler');
        $queueTable = config('queue.default') === 'database' ? config('queue.connections.database.table', 'jobs') : null;

        return [
            'scheduler' => $scheduler,
            'schedulerOk' => $scheduler && $scheduler['at']->gt(now()->subMinutes(3)),
            'tasks' => $tasks,
            'queue' => $queueTable ? [
                'pending' => DB::table($queueTable)->count(),
                'oldest' => ($t = DB::table($queueTable)->min('created_at')) ? \Illuminate\Support\Carbon::createFromTimestamp($t) : null,
            ] : null,
            'failedJobs' => DB::table('failed_jobs')->latest('failed_at')->take(25)->get()->map(fn ($job) => [
                'uuid' => $job->uuid,
                'name' => class_basename(json_decode($job->payload, true)['displayName'] ?? 'Job'),
                'error' => strtok((string) $job->exception, "\n"),
                'at' => \Illuminate\Support\Carbon::parse($job->failed_at),
            ]),
            'failedCount' => DB::table('failed_jobs')->count(),
            'errorReports' => \App\Models\ErrorReport::open()->latest('last_seen_at')->take(25)->get(),
            'errorsToday' => \App\Models\ErrorReport::open()->where('last_seen_at', '>=', now()->subDay())->count(),
            'webhooks' => [
                'Platform (subscriptions)' => [Health::get('webhook:platform'), (bool) config('services.stripe.webhook_secret')],
                'Connect (deposits)' => [Health::get('webhook:connect'), (bool) config('services.stripe.connect_webhook_secret')],
            ],
            'storage' => Cache::remember('health:storage', 3600, fn () => [
                'uploads' => $this->folderSize(storage_path('app/public')),
                'free' => @disk_free_space(base_path()) ?: null,
            ]),
            'emailsFailed' => EmailLog::where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(),
            'checks' => $this->checks(),
        ];
    }

    /** Settings that are easy to get wrong on a live server. */
    private function checks(): array
    {
        $live = app()->isProduction();
        $stripe = (string) config('services.stripe.secret');

        return [
            ['Debug mode off on the live site', ! ($live && config('app.debug')), config('app.debug')
                ? ($live ? 'APP_DEBUG is on: error pages show code and settings to visitors. Turn it off.' : 'On, which is fine on this test copy. Keep it off on the live site.')
                : 'Off.'],
            ['Site address uses https', str_starts_with((string) config('app.url'), 'https://') || ! $live, config('app.url')],
            ['Emails really send', ! in_array(config('mail.default'), ['log', 'array'], true), 'Mailer: '.config('mail.default')],
            ['Emails go through the queue', config('queue.default') !== 'sync', 'Queue: '.config('queue.default')],
            ['No email speed limit on the live site', ! ($live && config('mail.max_per_second')), config('mail.max_per_second') ? 'MAIL_MAX_PER_SECOND is set: emails go out slowly. Leave it blank on the live site.' : 'Not set.'],
            ['Stripe', $stripe !== '', $stripe === '' ? 'Not set up.' : (str_starts_with($stripe, 'sk_live') ? 'Live mode.' : 'Test mode'.($live ? ': no real payments are taken.' : '.'))],
            ['Legal details filled in', filled(config('legal.name')) && filled(config('legal.email')), 'LEGAL_NAME and LEGAL_EMAIL appear in the privacy policy and terms.'],
            ['PHP', version_compare(PHP_VERSION, '8.2', '>='), PHP_VERSION],
        ];
    }

    private function folderSize(string $path): ?int
    {
        if (! is_dir($path)) {
            return null;
        }
        $size = 0;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
            $size += $file->getSize();
        }

        return $size;
    }
}; ?>

<div class="space-y-8">
    @php($bytes = fn (?int $b) => $b === null ? '—' : ($b >= 1073741824 ? round($b / 1073741824, 1).' GB' : ($b >= 1048576 ? round($b / 1048576, 1).' MB' : round($b / 1024).' KB')))

    <div>
        <flux:heading size="xl">System health</flux:heading>
        <flux:subheading>The things that run in the background. If something here is red, emails, reminders or billing may have stopped.</flux:subheading>
    </div>

    {{-- Headline --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <div class="rounded-xl border p-5 {{ $schedulerOk ? 'border-zinc-200 dark:border-zinc-700' : 'border-red-300 bg-red-50 dark:border-red-800 dark:bg-red-950/40' }}">
            <flux:text class="text-sm">Scheduler (cron job)</flux:text>
            <div class="mt-1 flex items-center gap-2 text-xl font-semibold">
                <flux:icon :name="$schedulerOk ? 'check-circle' : 'x-circle'" variant="solid" class="{{ $schedulerOk ? 'text-green-600' : 'text-red-600' }}" />
                {{ $schedulerOk ? 'Running' : 'Not running' }}
            </div>
            <flux:text class="mt-1 text-xs">{{ $scheduler ? 'Last ran '.$scheduler['at']->diffForHumans() : 'Has never run.' }}</flux:text>
        </div>
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:text class="text-sm">Queue</flux:text>
            <div class="mt-1 text-xl font-semibold tabular-nums">{{ $queue ? number_format($queue['pending']).' waiting' : config('queue.default') }}</div>
            <flux:text class="mt-1 text-xs">{{ $queue && $queue['oldest'] ? 'Oldest queued '.$queue['oldest']->diffForHumans() : 'Nothing waiting.' }}</flux:text>
        </div>
        <div class="rounded-xl border p-5 {{ $failedCount ? 'border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/40' : 'border-zinc-200 dark:border-zinc-700' }}">
            <flux:text class="text-sm">Failed jobs</flux:text>
            <div class="mt-1 text-xl font-semibold tabular-nums">{{ number_format($failedCount) }}</div>
            <flux:text class="mt-1 text-xs">{{ $emailsFailed }} failed {{ Str::plural('email', $emailsFailed) }} in 24 hours</flux:text>
        </div>
        <a href="#errors" class="rounded-xl border p-5 {{ $errorsToday ? 'border-red-300 bg-red-50 dark:border-red-800 dark:bg-red-950/40' : 'border-zinc-200 dark:border-zinc-700' }}">
            <flux:text class="text-sm">Errors</flux:text>
            <div class="mt-1 text-xl font-semibold tabular-nums">{{ number_format($errorsToday) }}</div>
            <flux:text class="mt-1 text-xs">in the last 24 hours · {{ $errorReports->count() }} not yet fixed</flux:text>
        </a>
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:text class="text-sm">Uploads</flux:text>
            <div class="mt-1 text-xl font-semibold tabular-nums">{{ $bytes($storage['uploads']) }}</div>
            <flux:text class="mt-1 text-xs">{{ $bytes($storage['free']) }} free on the server · checked hourly</flux:text>
        </div>
    </div>

    @unless ($schedulerOk)
        <flux:callout icon="exclamation-triangle" variant="danger" heading="The cron job isn't running">
            <flux:callout.text>
                Without it no emails are sent and reminders, billing checks and statistics stop. In cPanel → Cron Jobs, add one that runs every minute:
                <code class="mt-2 block rounded bg-white/60 px-2 py-1 text-xs dark:bg-black/30">cd {{ base_path() }} && php artisan schedule:run >> /dev/null 2>&1</code>
            </flux:callout.text>
        </flux:callout>
    @endunless

    <div class="grid gap-8 lg:grid-cols-2">
        <section>
            <flux:heading size="lg">Scheduled tasks</flux:heading>
            <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($tasks as $task)
                    <div class="flex items-center justify-between gap-3 px-4 py-3 text-sm" wire:key="task-{{ $task['command'] }}">
                        <span class="flex items-center gap-2">
                            <flux:icon :name="$task['ok'] ? 'check-circle' : ($task['last'] ? 'exclamation-circle' : 'minus-circle')" variant="mini"
                                class="{{ $task['ok'] ? 'text-green-600' : ($task['last'] ? 'text-amber-500' : 'text-zinc-400') }}" />
                            <span>
                                {{ $task['label'] }}
                                <span class="block font-mono text-xs text-zinc-500">{{ $task['command'] }}</span>
                                @if ($task['last'] && ! $task['last']['ok'])
                                    <span class="block text-xs text-red-600">Failed{{ $task['last']['error'] ? ': '.$task['last']['error'] : '' }}</span>
                                @endif
                            </span>
                        </span>
                        <span class="text-right text-xs text-zinc-500">{{ $task['last'] ? $task['last']['at']->diffForHumans() : 'Not run yet' }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        <div class="space-y-8">
            <section>
                <flux:heading size="lg">Stripe webhooks</flux:heading>
                <flux:text class="text-sm">When each endpoint last received an event from Stripe. Quiet is normal when nothing's happening.</flux:text>
                <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                    @foreach ($webhooks as $label => [$hit, $configured])
                        <div class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                            <span>
                                {{ $label }}
                                <span class="block text-xs text-zinc-500">{{ $configured ? ($hit ? 'Last: '.$hit['type'] : 'Nothing received yet') : 'Signing secret not set' }}</span>
                            </span>
                            <span class="text-xs text-zinc-500">{{ $hit ? $hit['at']->diffForHumans() : '—' }}</span>
                        </div>
                    @endforeach
                </div>
            </section>

            <section>
                <flux:heading size="lg">Settings check</flux:heading>
                <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                    @foreach ($checks as [$label, $ok, $detail])
                        <div class="flex items-start gap-2 px-4 py-3 text-sm">
                            <flux:icon :name="$ok ? 'check-circle' : 'exclamation-triangle'" variant="mini" class="mt-0.5 shrink-0 {{ $ok ? 'text-green-600' : 'text-amber-500' }}" />
                            <span>{{ $label }} <span class="block break-all text-xs text-zinc-500">{{ $detail }}</span></span>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>
    </div>

    <section id="errors" class="scroll-mt-20">
        <div class="flex items-center justify-between gap-3">
            <flux:heading size="lg">Errors</flux:heading>
            @if ($errorReports->isNotEmpty())
                <flux:button size="sm" icon="check" wire:click="resolveAllErrors" wire:confirm="Mark every error as fixed?">Mark all fixed</flux:button>
            @endif
        </div>
        <flux:text class="text-sm">Things that went wrong for someone using the site. Admins are emailed about each one, at most once an hour. Mark one fixed once it's sorted: if it happens again, it comes back.</flux:text>
        <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @forelse ($errorReports as $error)
                <details class="group px-4 py-3 text-sm" wire:key="error-{{ $error->id }}">
                    <summary class="flex cursor-pointer list-none flex-wrap items-start justify-between gap-3 [&::-webkit-details-marker]:hidden">
                        <span class="min-w-0 flex-1">
                            <span class="font-medium">{{ class_basename($error->class) }}</span>
                            <span class="text-xs text-zinc-500">· {{ $error->count }} {{ Str::plural('time', $error->count) }} · last {{ $error->last_seen_at->diffForHumans() }}</span>
                            <span class="block break-words text-xs text-red-600 dark:text-red-400">{{ Str::limit($error->message, 300) }}</span>
                            <span class="block truncate font-mono text-xs text-zinc-500">{{ $error->location() }}</span>
                        </span>
                        <flux:button size="sm" variant="ghost" icon="check" wire:click.prevent="resolveError({{ $error->id }})">Fixed</flux:button>
                    </summary>
                    <div class="mt-3 space-y-2 text-xs">
                        <div><span class="text-zinc-500">Last on:</span> <span class="break-all">{{ $error->url }}</span></div>
                        <div><span class="text-zinc-500">First seen:</span> {{ $error->first_seen_at->timezone('Europe/London')->format('j M Y, H:i') }}@if ($error->user_id) · <span class="text-zinc-500">User #</span>{{ $error->user_id }}@endif</div>
                        <pre class="max-h-72 overflow-auto rounded-lg bg-zinc-100 p-3 font-mono text-[11px] leading-relaxed whitespace-pre-wrap dark:bg-zinc-800">{{ $error->trace }}</pre>
                    </div>
                </details>
            @empty
                <div class="px-4 py-6 text-center text-sm text-zinc-500">No errors. 🎉</div>
            @endforelse
        </div>
    </section>

    <section>
        <div class="flex items-center justify-between gap-3">
            <flux:heading size="lg">Failed jobs</flux:heading>
            @if ($failedCount)
                <flux:button size="sm" icon="arrow-path" wire:click="retryAll" wire:confirm="Retry all {{ $failedCount }} failed jobs?">Retry all</flux:button>
            @endif
        </div>
        <flux:text class="text-sm">Background work that gave up after its retries, usually emails. Retry once the cause is fixed.</flux:text>
        <div class="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @forelse ($failedJobs as $job)
                <div class="flex flex-wrap items-start justify-between gap-3 px-4 py-3 text-sm" wire:key="job-{{ $job['uuid'] }}">
                    <span class="min-w-0 flex-1">
                        <span class="font-medium">{{ $job['name'] }}</span> <span class="text-xs text-zinc-500">{{ $job['at']->diffForHumans() }}</span>
                        <span class="block truncate text-xs text-red-600 dark:text-red-400">{{ $job['error'] }}</span>
                    </span>
                    <span class="flex gap-1">
                        <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="retryJob('{{ $job['uuid'] }}')">Retry</flux:button>
                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="forgetJob('{{ $job['uuid'] }}')" wire:confirm="Delete this failed job? It won't be retried.">Delete</flux:button>
                    </span>
                </div>
            @empty
                <div class="px-4 py-6 text-center text-sm text-zinc-500">No failed jobs.</div>
            @endforelse
        </div>
    </section>
</div>
