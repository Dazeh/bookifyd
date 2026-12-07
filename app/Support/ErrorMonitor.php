<?php

namespace App\Support;

use App\Models\ErrorReport;
use App\Models\User;
use App\Notifications\ErrorOccurred;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Keeps a record of errors and emails the platform's admins about them, so problems are
 * known about before businesses report them. The same error (its class, file and line)
 * is one record with a count, and is emailed about at most once an hour.
 *
 * Laravel only reports real errors here: not "page not found", validation or login failures.
 */
class ErrorMonitor
{
    /** Hours between emails about the same error. */
    private const EMAIL_EVERY_HOURS = 1;

    private static bool $recording = false;

    public static function record(Throwable $e): void
    {
        // Recording an error must never cause another one, or loop if the database itself is the problem.
        if (self::$recording) {
            return;
        }
        self::$recording = true;

        try {
            self::store($e);
        } catch (Throwable) {
            // Logged as usual by Laravel; nothing more to do.
        } finally {
            self::$recording = false;
        }
    }

    private static function store(Throwable $e): void
    {
        $now = now();
        $fingerprint = sha1(get_class($e).'|'.$e->getFile().'|'.$e->getLine());
        $request = app()->runningInConsole() ? null : request();

        $report = ErrorReport::firstOrNew(['fingerprint' => $fingerprint]);
        $isNew = ! $report->exists;
        $reopened = $report->resolved_at !== null;

        $report->fill([
            'class' => get_class($e),
            'message' => Str::limit($e->getMessage() ?: '(no message)', 2000),
            'file' => Str::limit($e->getFile(), 250, ''),
            'line' => $e->getLine(),
            'url' => $request ? Str::limit($request->method().' '.$request->fullUrl(), 1990) : 'Console: '.Str::limit(implode(' ', $_SERVER['argv'] ?? []), 1980),
            'user_id' => $request?->user()?->id,
            'trace' => Str::limit($e->getTraceAsString(), 8000),
            'count' => $isNew ? 1 : $report->count + 1,
            'first_seen_at' => $report->first_seen_at ?? $now,
            'last_seen_at' => $now,
            'resolved_at' => null,
        ]);

        $sendEmail = $isNew || $reopened || ! $report->emailed_at || $report->emailed_at->lt($now->copy()->subHours(self::EMAIL_EVERY_HOURS));
        if ($sendEmail) {
            $report->emailed_at = $now;
        }
        $report->save();

        if ($sendEmail) {
            self::email($report);
        }
    }

    /** Sent straight away, not queued: the error may be the queue itself. */
    private static function email(ErrorReport $report): void
    {
        $admins = User::where('is_admin', true)->get();

        if ($admins->isNotEmpty()) {
            Notification::sendNow($admins, new ErrorOccurred($report));
        } elseif ($support = config('platform.support_email')) {
            Notification::route('mail', $support)->notifyNow(new ErrorOccurred($report));
        }
    }
}
