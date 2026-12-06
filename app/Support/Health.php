<?php

namespace App\Support;

use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/** Last-seen times for the things that run without anyone watching: the scheduler, its tasks and Stripe's webhooks. */
class Health
{
    private const TASKS = 'health:tasks';

    public static function mark(string $key, array $data = []): void
    {
        rescue(fn () => Cache::forever("health:$key", ['at' => now()->getTimestamp()] + $data), report: false);
    }

    /** ['at' => Carbon, ...] or null if it has never happened. */
    public static function get(string $key): ?array
    {
        $value = rescue(fn () => Cache::get("health:$key"), report: false);

        return $value ? ['at' => Carbon::createFromTimestamp($value['at'])] + $value : null;
    }

    public static function taskRan(ScheduledEvent $task, bool $ok, ?string $error = null): void
    {
        rescue(function () use ($task, $ok, $error) {
            $tasks = Cache::get(self::TASKS, []);
            $tasks[self::taskName($task)] = ['at' => now()->getTimestamp(), 'ok' => $ok, 'error' => $error ? mb_substr($error, 0, 300) : null];
            Cache::forever(self::TASKS, $tasks);
        }, report: false);
    }

    /** Every scheduled task that has run: name => ['at' => Carbon, 'ok' => bool, 'error' => ?string]. */
    public static function tasks(): array
    {
        $tasks = rescue(fn () => Cache::get(self::TASKS, []), [], report: false);

        return collect($tasks)->map(fn ($t) => ['at' => Carbon::createFromTimestamp($t['at'])] + $t)->all();
    }

    /** "analytics:rollup" rather than "'/usr/bin/php' 'artisan' analytics:rollup". */
    public static function taskName(ScheduledEvent $task): string
    {
        if ($task->description) {
            return $task->description;
        }

        $command = (string) $task->command;

        return preg_match("/artisan'?\s+(.+)$/", $command, $m) ? trim(str_replace(["'", '"'], '', $m[1])) : $command;
    }
}
