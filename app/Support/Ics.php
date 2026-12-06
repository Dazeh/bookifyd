<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Staff;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Calendar files (iCalendar, RFC 5545): the invite attached to booking emails, the "Add to
 * calendar" download, and the feed of a team member's bookings they subscribe to.
 */
class Ics
{
    /** Events we write carry this in their UID, so a calendar we read back (CalendarSync) can skip them. */
    public const UID_DOMAIN = 'bookings.bookifyd';

    /** One booking, for the client. $cancelled sends the cancellation, which removes it from their calendar. */
    public static function forBooking(Booking $booking, bool $cancelled = false): string
    {
        $booking->loadMissing('shop', 'service', 'extras', 'staff');
        $shop = $booking->shop;

        return static::calendar([static::event(
            uid: $booking->uuid,
            start: $booking->starts_at,
            end: $booking->ends_at,
            summary: $booking->serviceSummary().' at '.$shop->name,
            description: "With {$booking->staff->name}. Booking ref {$booking->reference}.\nView or cancel: ".$booking->manageUrl(),
            location: trim($shop->name.', '.$shop->fullAddress(), ', '),
            sequence: (int) $booking->updated_at?->getTimestamp(),
            cancelled: $cancelled,
            url: $booking->manageUrl(),
        )], method: $cancelled ? 'CANCEL' : 'PUBLISH', name: $shop->name);
    }

    /** A team member's own bookings, for the calendar they subscribe to (no prices: just who's in, and when). */
    public static function forStaff(Staff $staff, Collection $bookings): string
    {
        $events = $bookings->map(fn (Booking $b) => static::event(
            uid: 'staff-'.$b->uuid,
            start: $b->starts_at,
            end: $b->ends_at,
            summary: $b->customer->name.' – '.$b->serviceSummary(),
            description: trim(($b->customer->phone ? "Phone: {$b->customer->phone}\n" : '').($b->customer_notes ? "Note: {$b->customer_notes}\n" : '').'Ref '.$b->reference),
            location: $staff->shop->name,
            sequence: (int) $b->updated_at?->getTimestamp(),
        ))->all();

        return static::calendar($events, name: $staff->shop->name.' – '.$staff->name);
    }

    private static function calendar(array $events, string $method = 'PUBLISH', ?string $name = null): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//'.config('app.name').'//Bookings//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:'.$method,
        ];
        if ($name) {
            $lines[] = 'X-WR-CALNAME:'.static::text($name);
        }
        // Subscribed calendars check back every 15 minutes, where the app allows it.
        $lines[] = 'REFRESH-INTERVAL;VALUE=DURATION:PT15M';
        $lines[] = 'X-PUBLISHED-TTL:PT15M';

        foreach ($events as $event) {
            array_push($lines, ...$event);
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(static::fold(...), $lines))."\r\n";
    }

    private static function event(string $uid, CarbonInterface $start, CarbonInterface $end, string $summary, string $description, string $location, int $sequence = 0, bool $cancelled = false, ?string $url = null): array
    {
        return array_values(array_filter([
            'BEGIN:VEVENT',
            'UID:'.$uid.'@'.self::UID_DOMAIN,
            'DTSTAMP:'.static::utc(now()),
            'DTSTART:'.static::utc($start),
            'DTEND:'.static::utc($end),
            'SEQUENCE:'.max(0, $sequence - 1_700_000_000),   // goes up whenever the booking changes
            'SUMMARY:'.static::text($summary),
            'DESCRIPTION:'.static::text($description),
            $location !== '' ? 'LOCATION:'.static::text($location) : null,
            $url ? 'URL:'.$url : null,
            'STATUS:'.($cancelled ? 'CANCELLED' : 'CONFIRMED'),
            'TRANSP:OPAQUE',
            'END:VEVENT',
        ]));
    }

    private static function utc(CarbonInterface $time): string
    {
        return $time->copy()->utc()->format('Ymd\THis\Z');
    }

    /** Escape text values: backslash, semicolon, comma and newline. */
    private static function text(string $value): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\,', '\n', '\n'], $value);
    }

    /** Lines longer than 75 bytes continue on the next line, which starts with a space. */
    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $out = '';
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > ($out === '' ? 75 : 74)) {
                $out .= ($out === '' ? '' : "\r\n ").$current;
                $current = '';
            }
            $current .= $char;
        }

        return $out."\r\n ".$current;
    }
}
