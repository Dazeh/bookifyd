<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Throwable;

/**
 * Reads the busy times out of a calendar file (iCalendar), for syncing a team member's own
 * calendar (Google, Apple, Outlook all publish one). Handles the everyday cases: time zones,
 * all-day events, events marked "free", cancelled events, and repeats (daily, weekly, monthly,
 * yearly, with intervals, end dates, counts, skipped and moved occurrences).
 */
class IcsReader
{
    /** Stop expanding a repeating event after this many occurrences (a guard against odd rules). */
    private const MAX_OCCURRENCES = 2000;

    private const WEEKDAYS = ['SU' => 0, 'MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6];

    private DateTimeZone $defaultTz;

    /** Time zone names Outlook uses, for the ones PHP doesn't know. */
    private const WINDOWS_ZONES = [
        'GMT Standard Time' => 'Europe/London',
        'Greenwich Standard Time' => 'Atlantic/Reykjavik',
        'W. Europe Standard Time' => 'Europe/Berlin',
        'Romance Standard Time' => 'Europe/Paris',
        'Central Europe Standard Time' => 'Europe/Budapest',
        'Central European Standard Time' => 'Europe/Warsaw',
        'Eastern Standard Time' => 'America/New_York',
        'Central Standard Time' => 'America/Chicago',
        'Mountain Standard Time' => 'America/Denver',
        'Pacific Standard Time' => 'America/Los_Angeles',
        'AUS Eastern Standard Time' => 'Australia/Sydney',
        'UTC' => 'UTC',
    ];

    /**
     * @return array<int, array{0: CarbonImmutable, 1: CarbonImmutable}> busy [start, end) in UTC, overlapping the window
     */
    public static function busyTimes(string $ics, CarbonImmutable $from, CarbonImmutable $to, string $defaultTimezone = 'UTC'): array
    {
        return (new static($defaultTimezone))->read($ics, $from->utc(), $to->utc());
    }

    public function __construct(string $defaultTimezone)
    {
        $this->defaultTz = new DateTimeZone($defaultTimezone);
    }

    private function read(string $ics, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $lines = preg_split("/\r\n|\n|\r/", preg_replace("/\r?\n[ \t]/", '', $ics));

        // A calendar-wide time zone, for times written without one.
        foreach ($lines as $line) {
            if (str_starts_with($line, 'X-WR-TIMEZONE:') && ($tz = $this->zone(trim(substr($line, 14))))) {
                $this->defaultTz = $tz;
                break;
            }
        }

        $events = [];
        $current = null;
        $depth = 0;   // inside a VALARM or other sub-component of the event
        foreach ($lines as $line) {
            if ($line === 'BEGIN:VEVENT') {
                $current = [];
                $depth = 0;
            } elseif ($line === 'END:VEVENT') {
                if ($current !== null) {
                    $events[] = $current;
                }
                $current = null;
            } elseif ($current !== null && str_starts_with($line, 'BEGIN:')) {
                $depth++;
            } elseif ($current !== null && str_starts_with($line, 'END:')) {
                $depth = max(0, $depth - 1);
            } elseif ($current !== null && $depth === 0 && ($prop = $this->property($line))) {
                $current[$prop['name']][] = $prop;
            }
        }

        // Moved or changed occurrences of repeating events replace the original occurrence.
        $overridden = [];
        foreach ($events as $event) {
            if (isset($event['RECURRENCE-ID'], $event['UID'])) {
                if ($time = $this->time($event['RECURRENCE-ID'][0])) {
                    $overridden[$event['UID'][0]['value']][] = $time[0]->getTimestamp();
                }
            }
        }

        $busy = [];
        foreach ($events as $event) {
            try {
                array_push($busy, ...$this->eventBusyTimes($event, $overridden, $from, $to));
            } catch (Throwable) {
                // One odd event shouldn't stop the rest of the calendar being read.
            }
        }

        return $busy;
    }

    private function eventBusyTimes(array $event, array $overridden, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $uid = $event['UID'][0]['value'] ?? '';
        $status = strtoupper($event['STATUS'][0]['value'] ?? '');
        $transp = strtoupper($event['TRANSP'][0]['value'] ?? 'OPAQUE');

        if (str_contains($uid, Ics::UID_DOMAIN) || $status === 'CANCELLED' || $transp === 'TRANSPARENT' || ! isset($event['DTSTART'])) {
            return [];
        }

        [$start, $allDay] = $this->time($event['DTSTART'][0]) ?? [null, false];
        if (! $start) {
            return [];
        }

        if (isset($event['DTEND']) && ($end = $this->time($event['DTEND'][0]))) {
            $end = $end[0];
        } elseif (isset($event['DURATION'])) {
            $end = $start->add(new \DateInterval(ltrim($event['DURATION'][0]['value'], '+')));
        } else {
            $end = $allDay ? $start->addDay() : $start;
        }
        $length = max(0, $end->getTimestamp() - $start->getTimestamp());
        if ($length === 0) {
            return [];   // a moment, not a busy block
        }

        $starts = isset($event['RRULE']) && ! isset($event['RECURRENCE-ID'])
            ? $this->occurrences($start, $event['RRULE'][0]['value'], $from, $to)
            : [$start];

        $skip = $overridden[$uid] ?? [];
        if (isset($event['RECURRENCE-ID'])) {
            $skip = [];   // this is the moved occurrence itself
        }
        foreach ($event['EXDATE'] ?? [] as $exdate) {
            foreach (explode(',', $exdate['value']) as $value) {
                if ($time = $this->time(['value' => $value, 'params' => $exdate['params']])) {
                    $skip[] = $time[0]->getTimestamp();
                }
            }
        }

        $busy = [];
        foreach ($starts as $occurrence) {
            $occurrenceEnd = $occurrence->addSeconds($length);
            if (in_array($occurrence->getTimestamp(), $skip, true) || $occurrenceEnd->lte($from) || $occurrence->gte($to)) {
                continue;
            }
            $busy[] = [$occurrence->utc(), $occurrenceEnd->utc()];
        }

        return $busy;
    }

    /** Start times of a repeating event, in its own time zone (so 9am stays 9am across clock changes). */
    private function occurrences(CarbonImmutable $start, string $rule, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $parts = [];
        foreach (explode(';', $rule) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $parts[strtoupper($key)] = strtoupper($value);
        }

        $freq = $parts['FREQ'] ?? '';
        $interval = max(1, (int) ($parts['INTERVAL'] ?? 1));
        $count = isset($parts['COUNT']) ? max(0, (int) $parts['COUNT']) : null;
        if (isset($parts['UNTIL']) && ($ruleEnd = $this->time(['value' => $parts['UNTIL'], 'params' => []], $start->getTimezone()))) {
            $until = $ruleEnd[0]->lt($until) ? $ruleEnd[0] : $until;
        }
        $days = array_filter(explode(',', $parts['BYDAY'] ?? ''));
        $monthDays = array_map('intval', array_filter(explode(',', $parts['BYMONTHDAY'] ?? '')));

        $results = [];
        $seen = 0;
        $add = function (CarbonImmutable $time) use (&$results, &$seen, $start, $count, $until) {
            if ($time->lt($start)) {
                return true;
            }
            if ($time->gt($until) || ($count !== null && $seen >= $count)) {
                return false;
            }
            $seen++;
            $results[] = $time;

            return true;
        };

        // A long-running repeat with no count: jump to just before the window instead of walking from its start.
        $first = 0;
        if ($count === null && $from->gt($start)) {
            $periods = match ($freq) {
                'DAILY' => $start->diffInDays($from),
                'WEEKLY' => $start->diffInWeeks($from),
                'MONTHLY' => $start->diffInMonths($from),
                'YEARLY' => $start->diffInYears($from),
                default => 0,
            };
            $first = max(0, intdiv((int) floor($periods), $interval) - 1);
        }

        for ($i = $first; $i < $first + self::MAX_OCCURRENCES; $i++) {
            $candidates = match ($freq) {
                'DAILY' => $days === [] || in_array(array_search($start->addDays($i * $interval)->dayOfWeek, self::WEEKDAYS, true), array_map(fn ($d) => substr($d, -2), $days), true)
                    ? [$start->addDays($i * $interval)] : [],
                'WEEKLY' => $this->weekOccurrences($start, $i * $interval, $days),
                'MONTHLY' => $this->monthOccurrences($start, $start->startOfMonth()->addMonthsNoOverflow($i * $interval), $days, $monthDays),
                'YEARLY' => [$start->addYearsNoOverflow($i * $interval)],
                default => $i === 0 ? [$start] : [],
            };
            if ($candidates === [] && ! in_array($freq, ['DAILY', 'MONTHLY'], true)) {
                break;
            }

            foreach ($candidates as $candidate) {
                if (! $add($candidate)) {
                    break 2;
                }
            }

            // Past the end of the window: nothing later can count.
            $periodStart = match ($freq) {
                'DAILY' => $start->addDays($i * $interval),
                'MONTHLY' => $start->startOfMonth()->addMonthsNoOverflow($i * $interval),
                default => $candidates[0] ?? $start,
            };
            if ($periodStart->gt($until)) {
                break;
            }
        }

        return $results;
    }

    private function weekOccurrences(CarbonImmutable $start, int $weeksAhead, array $days): array
    {
        // Weeks run Monday to Sunday (the iCalendar default).
        $weekStart = $start->subDays(($start->dayOfWeek + 6) % 7)->addWeeks($weeksAhead);
        $wanted = $days === [] ? [$start->dayOfWeek] : array_map(fn ($d) => self::WEEKDAYS[substr($d, -2)] ?? null, $days);

        $times = [];
        foreach (array_unique(array_filter($wanted, fn ($d) => $d !== null)) as $dow) {
            $times[] = $weekStart->addDays(($dow + 6) % 7);
        }
        usort($times, fn ($a, $b) => $a <=> $b);

        return $times;
    }

    private function monthOccurrences(CarbonImmutable $start, CarbonImmutable $month, array $days, array $monthDays): array
    {
        $atTime = fn (int $day) => $month->setDate($month->year, $month->month, $day)->setTime($start->hour, $start->minute, $start->second);
        $length = $month->daysInMonth;
        $times = [];

        if ($days !== []) {
            foreach ($days as $spec) {
                if (! preg_match('/^([+-]?\d{1,2})?(SU|MO|TU|WE|TH|FR|SA)$/', $spec, $m)) {
                    continue;
                }
                $dow = self::WEEKDAYS[$m[2]];
                $matching = array_values(array_filter(range(1, $length), fn ($d) => $month->setDate($month->year, $month->month, $d)->dayOfWeek === $dow));
                $nth = (int) ($m[1] ?? 0);
                $picked = $nth === 0 ? $matching : [($nth > 0 ? $matching[$nth - 1] ?? null : $matching[count($matching) + $nth] ?? null)];
                foreach (array_filter($picked) as $d) {
                    $times[] = $atTime($d);
                }
            }
        } else {
            foreach ($monthDays ?: [$start->day] as $d) {
                $d = $d < 0 ? $length + $d + 1 : $d;
                if ($d >= 1 && $d <= $length) {
                    $times[] = $atTime($d);
                }
            }
        }
        usort($times, fn ($a, $b) => $a <=> $b);

        return $times;
    }

    /** @return array{0: CarbonImmutable, 1: bool}|null the time (in its zone) and whether it's a whole day */
    private function time(array $prop, ?DateTimeZone $fallback = null): ?array
    {
        $value = trim($prop['value']);
        $params = $prop['params'] ?? [];

        if (preg_match('/^(\d{8})$/', $value)) {
            return [CarbonImmutable::createFromFormat('!Ymd', $value, $fallback ?? $this->defaultTz), true];
        }
        if (! preg_match('/^(\d{8}T\d{6})(Z?)$/', $value, $m)) {
            return null;
        }

        $tz = $m[2] === 'Z' ? new DateTimeZone('UTC') : ($this->zone($params['TZID'] ?? '') ?? $fallback ?? $this->defaultTz);

        return [CarbonImmutable::createFromFormat('Ymd\THis', $m[1], $tz), false];
    }

    private function zone(string $name): ?DateTimeZone
    {
        $name = trim($name, '"/ ');
        if ($name === '') {
            return null;
        }
        $name = self::WINDOWS_ZONES[$name] ?? $name;

        try {
            return new DateTimeZone($name);
        } catch (Throwable) {
            if (class_exists(\IntlTimeZone::class) && ($id = \IntlTimeZone::getIDForWindowsID($name))) {
                return new DateTimeZone($id);
            }

            return null;
        }
    }

    /** @return array{name: string, params: array<string, string>, value: string}|null */
    private function property(string $line): ?array
    {
        // NAME;PARAM=VALUE;PARAM="VALUE":value  (a colon inside quotes isn't the separator)
        if (! preg_match('/^([A-Za-z0-9-]+)((?:;[^:;"]+=(?:"[^"]*"|[^:;"]*))*):(.*)$/', $line, $m)) {
            return null;
        }

        $params = [];
        if ($m[2] !== '' && preg_match_all('/;([^=;]+)=("[^"]*"|[^;]*)/', $m[2], $pm, PREG_SET_ORDER)) {
            foreach ($pm as [, $key, $val]) {
                $params[strtoupper($key)] = trim($val, '"');
            }
        }

        return ['name' => strtoupper($m[1]), 'params' => $params, 'value' => $m[3]];
    }
}
