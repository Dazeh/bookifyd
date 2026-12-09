<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Shop;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Brings clients and bookings in from a CSV export of another booking system
 * (Fresha, Booksy, Square, Setmore, a spreadsheet...). Columns are matched by
 * their headings, which the shop can correct before importing. Nothing it
 * creates sends an email or a text unless the shop asks for reminders.
 */
class Importer
{
    public const MAX_ROWS = 5000;

    /** Field => what it's called on screen. */
    public const CLIENT_FIELDS = [
        'name' => 'Full name',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'email' => 'Email',
        'phone' => 'Phone',
        'notes' => 'Notes',
        'marketing' => 'Agreed to marketing',
    ];

    public const BOOKING_FIELDS = [
        'date' => 'Date (or date and time)',
        'time' => 'Start time',
        'name' => 'Client full name',
        'first_name' => 'Client first name',
        'last_name' => 'Client last name',
        'email' => 'Client email',
        'phone' => 'Client phone',
        'service' => 'Service',
        'staff' => 'Team member',
        'duration' => 'Duration (minutes)',
        'price' => 'Price',
        'status' => 'Status',
        'notes' => 'Notes',
    ];

    /** Headings other systems use for each field (lower case, punctuation as spaces). */
    private const ALIASES = [
        'name' => ['name', 'client', 'client name', 'customer', 'customer name', 'full name', 'contact', 'contact name'],
        'first_name' => ['first name', 'firstname', 'forename', 'given name', 'client first name', 'customer first name'],
        'last_name' => ['last name', 'lastname', 'surname', 'family name', 'client last name', 'customer last name'],
        'email' => ['email', 'e mail', 'email address', 'client email', 'customer email', 'mail'],
        'phone' => ['phone', 'mobile', 'mobile number', 'mobile phone', 'phone number', 'telephone', 'tel', 'cell', 'contact number', 'client phone', 'customer phone', 'client mobile'],
        'notes' => ['notes', 'note', 'comments', 'comment', 'client notes', 'customer notes', 'booking notes', 'appointment notes', 'internal notes'],
        'marketing' => ['marketing', 'marketing opt in', 'accepts marketing', 'email marketing', 'marketing consent', 'subscribed', 'newsletter', 'opt in'],
        'date' => ['date', 'appointment date', 'booking date', 'start date', 'scheduled date', 'day', 'start', 'starts at', 'start date time', 'date time', 'scheduled'],
        'time' => ['time', 'start time', 'appointment time', 'booking time', 'from'],
        'service' => ['service', 'services', 'service name', 'treatment', 'appointment type', 'item'],
        'staff' => ['staff', 'staff member', 'team member', 'employee', 'barber', 'stylist', 'provider', 'with', 'resource', 'professional'],
        'duration' => ['duration', 'duration mins', 'duration minutes', 'length', 'minutes', 'mins'],
        'price' => ['price', 'total', 'amount', 'cost', 'value', 'sale price', 'total price'],
        'status' => ['status', 'appointment status', 'booking status', 'state'],
    ];

    /**
     * Read a CSV into its headings and rows. Copes with a byte order mark,
     * semicolon or tab separators, and blank lines.
     *
     * @return array{headers: list<string>, rows: list<list<string>>, truncated: bool}
     */
    public static function read(string $path): array
    {
        $raw = (string) file_get_contents($path);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($raw, "\r\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn ($d) => substr_count($firstLine, $d))->first();

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $raw);
        rewind($stream);

        $headers = null;
        $rows = [];
        $truncated = false;
        while (($line = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            if ($line === [null] || trim(implode('', $line)) === '') {
                continue;
            }
            $line = array_map(fn ($v) => trim((string) $v), $line);
            if ($headers === null) {
                $headers = $line;

                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                $truncated = true;
                break;
            }
            $rows[] = array_pad(array_slice($line, 0, count($headers)), count($headers), '');
        }
        fclose($stream);

        return ['headers' => $headers ?? [], 'rows' => $rows, 'truncated' => $truncated];
    }

    /**
     * Guess which column holds each field from the headings.
     *
     * @param  list<string>  $headers
     * @return array<string, int|null> field => column index
     */
    public static function guessMapping(string $type, array $headers): array
    {
        $fields = $type === 'bookings' ? self::BOOKING_FIELDS : self::CLIENT_FIELDS;
        $normalised = array_map(fn ($h) => trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($h))), $headers);
        $mapping = [];
        $taken = [];

        foreach (array_keys($fields) as $field) {
            $mapping[$field] = null;
            foreach (self::ALIASES[$field] as $alias) {
                $index = array_search($alias, $normalised, true);
                if ($index !== false && ! in_array($index, $taken, true)) {
                    $mapping[$field] = $index;
                    $taken[] = $index;
                    break;
                }
            }
        }

        return $mapping;
    }

    /** The distinct values in one column (for matching services and team members). */
    public static function distinct(array $rows, ?int $column): array
    {
        if ($column === null) {
            return [];
        }

        return collect($rows)->pluck($column)->map(fn ($v) => trim((string) $v))->filter()->unique(fn ($v) => mb_strtolower($v))->sort()->values()->all();
    }

    /**
     * Import clients. Someone already on file (same email, or same phone) has
     * their blank details filled in rather than being added twice.
     *
     * @return array{created: int, updated: int, skipped: int, errors: list<string>}
     */
    public static function importClients(Shop $shop, array $rows, array $mapping, bool $dryRun = false): array
    {
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];
        $book = new ClientBook($shop);

        $run = function () use ($rows, $mapping, $book, $dryRun, &$result) {
            foreach ($rows as $i => $row) {
                $line = $i + 2;   // the heading is line 1
                $person = self::person($row, $mapping);
                if ($person === null) {
                    $result['skipped']++;
                    self::note($result, "Line {$line}: no name, email or phone, so it was skipped.");

                    continue;
                }
                $person['notes'] = self::value($row, $mapping, 'notes');
                $person['marketing_opt_in'] = self::truthy(self::value($row, $mapping, 'marketing'));

                [, $outcome] = $book->findOrCreate($person, $dryRun);
                $result[$outcome]++;
            }
        };

        $dryRun ? $run() : DB::transaction($run);

        return $result;
    }

    /**
     * Import bookings. Past ones come in as completed (or as cancelled / no-show
     * when the file says so) and never trigger review or "book again" emails.
     * Bookings already here (same team member, same start) are skipped.
     *
     * @param  array<string, int|null>  $staffMap  lower-case name in the file => staff id (0 = skip those rows)
     * @param  array<string, int|null>  $serviceMap  lower-case name in the file => service id (0 = skip those rows)
     * @return array{created: int, clients: int, skipped: int, errors: list<string>}
     */
    public static function importBookings(Shop $shop, array $rows, array $mapping, array $staffMap, array $serviceMap, ?int $defaultStaffId, string $dateOrder = 'dmy', bool $remind = false, bool $dryRun = false): array
    {
        $result = ['created' => 0, 'clients' => 0, 'skipped' => 0, 'errors' => []];
        $tz = $shop->timezone;
        $now = CarbonImmutable::now();
        $book = new ClientBook($shop);
        $staff = $shop->staff()->pluck('id')->flip();
        $services = $shop->services()->get()->keyBy('id');
        // A cancelled booking only stands in the way of the same cancelled booking.
        $slot = fn ($staffId, $at, $status) => $staffId.'@'.$at->timestamp.($status === BookingStatus::Cancelled ? '@x' : '');
        $existing = Booking::where('shop_id', $shop->id)->get(['staff_id', 'starts_at', 'status'])
            ->map(fn ($b) => $slot($b->staff_id, $b->starts_at, $b->status))->flip()->all();

        $run = function () use ($shop, $rows, $mapping, $staffMap, $serviceMap, $defaultStaffId, $dateOrder, $remind, $dryRun, $tz, $now, $book, $staff, $services, $slot, &$existing, &$result) {
            foreach ($rows as $i => $row) {
                $line = $i + 2;
                $skip = function (string $why) use (&$result, $line) {
                    $result['skipped']++;
                    self::note($result, "Line {$line}: {$why}");
                };

                $startsAt = self::when(self::value($row, $mapping, 'date'), self::value($row, $mapping, 'time'), $tz, $dateOrder);
                if (! $startsAt) {
                    $skip("couldn't read the date or time.");

                    continue;
                }

                $serviceName = mb_strtolower((string) self::value($row, $mapping, 'service'));
                $serviceId = $serviceMap[$serviceName] ?? null;
                $service = $serviceId ? $services->get($serviceId) : null;
                if (! $service) {
                    $skip($serviceName === '' ? 'no service.' : 'the service isn\'t matched to one of yours.');

                    continue;
                }

                $staffName = mb_strtolower((string) self::value($row, $mapping, 'staff'));
                $staffId = $staffName === '' ? $defaultStaffId : ($staffMap[$staffName] ?? null);
                if (! $staffId || ! $staff->has($staffId)) {
                    $skip('the team member isn\'t matched to one of yours.');

                    continue;
                }

                $person = self::person($row, $mapping);
                if ($person === null) {
                    $skip('no client name, email or phone.');

                    continue;
                }

                $past = $startsAt->lessThan($now);
                $status = self::status(self::value($row, $mapping, 'status'), $past);
                $key = $slot($staffId, $startsAt, $status);
                if (isset($existing[$key])) {
                    $skip('already booked in.');

                    continue;
                }
                $existing[$key] = true;

                [$customer, $outcome] = $book->findOrCreate($person, $dryRun);
                if ($outcome === 'created') {
                    $result['clients']++;
                }

                $minutes = self::minutes(self::value($row, $mapping, 'duration')) ?? $service->duration_minutes;
                $price = self::pence(self::value($row, $mapping, 'price')) ?? $service->price;

                if (! $dryRun) {
                    Booking::forceCreate([
                        'shop_id' => $shop->id,
                        'customer_id' => $customer->id,
                        'staff_id' => $staffId,
                        'service_id' => $service->id,
                        'starts_at' => $startsAt->utc(),
                        'ends_at' => $startsAt->addMinutes($minutes)->utc(),
                        'buffer_minutes' => $service->buffer_minutes ?? 0,
                        'status' => $status,
                        'source' => 'import',
                        'price' => $price,
                        'internal_notes' => self::value($row, $mapping, 'notes'),
                        'cancelled_at' => $status === BookingStatus::Cancelled ? $now : null,
                        'cancelled_by' => $status === BookingStatus::Cancelled ? 'shop' : null,
                        // Imported history mustn't set off a wave of emails.
                        'reminder_sent_at' => ($past || ! $remind) ? $now : null,
                        'text_reminder' => ! $past && $remind,
                        'review_requested_at' => $now,
                        'rebook_sent_at' => $now,
                    ]);
                }
                $result['created']++;
            }
        };

        $dryRun ? $run() : DB::transaction($run);

        return $result;
    }

    /** Name, email and phone from a row, or null when there's nothing to go on. */
    private static function person(array $row, array $mapping): ?array
    {
        $name = self::value($row, $mapping, 'name')
            ?? trim(self::value($row, $mapping, 'first_name').' '.self::value($row, $mapping, 'last_name'));
        $email = self::value($row, $mapping, 'email');
        $email = $email && filter_var($email, FILTER_VALIDATE_EMAIL) ? strtolower($email) : null;
        $phone = self::value($row, $mapping, 'phone');
        $phone = $phone ? mb_substr($phone, 0, 40) : null;

        if ($name === '' && ! $email && ! $phone) {
            return null;
        }

        return [
            'name' => mb_substr($name !== '' ? $name : ($email ?? $phone), 0, 120),
            'email' => $email,
            'phone' => $phone,
        ];
    }

    private static function value(array $row, array $mapping, string $field): ?string
    {
        $index = $mapping[$field] ?? null;
        if ($index === null || $index === '' || ! array_key_exists((int) $index, $row)) {
            return null;
        }
        $value = trim((string) $row[(int) $index]);

        return $value === '' ? null : $value;
    }

    /** Read a date (and time) in the shop's timezone. */
    public static function when(?string $date, ?string $time, string $tz, string $dateOrder = 'dmy'): ?CarbonImmutable
    {
        if (! $date) {
            return null;
        }
        $date = trim(str_replace('T', ' ', preg_replace('/(\d)T(\d)/', '$1 $2', $date)));
        $date = preg_replace('/(Z|[+-]\d\d:?\d\d)$/', '', $date);
        if ($time === null && preg_match('/^(\S+)\s+(.+)$/', $date, $m) && preg_match('/\d[:.]\d\d|\d\s*[ap]m/i', $m[2])) {
            [$date, $time] = [$m[1], $m[2]];
        }

        $day = null;
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $date, $m)) {
            $day = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})$/', $date, $m)) {
            $year = (int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3];
            [$d, $mo] = $dateOrder === 'mdy' ? [(int) $m[2], (int) $m[1]] : [(int) $m[1], (int) $m[2]];
            $day = [$year, $mo, $d];
        } else {
            try {
                $parsed = CarbonImmutable::parse($date, $tz);
                $day = [$parsed->year, $parsed->month, $parsed->day];
            } catch (\Throwable) {
                return null;
            }
        }
        if (! checkdate($day[1], $day[2], $day[0])) {
            return null;
        }

        [$hour, $minute] = [0, 0];
        if ($time !== null) {
            if (! preg_match('/^(\d{1,2})(?:[:.](\d{2}))?(?::\d{2})?\s*([ap])?\.?m?\.?$/i', trim($time), $m)) {
                return null;
            }
            [$hour, $minute] = [(int) $m[1], (int) ($m[2] ?? 0)];
            if (! empty($m[3])) {
                $pm = strtolower($m[3]) === 'p';
                $hour = $hour % 12 + ($pm ? 12 : 0);
            }
            if ($hour > 23 || $minute > 59) {
                return null;
            }
        }

        return CarbonImmutable::create($day[0], $day[1], $day[2], $hour, $minute, 0, $tz);
    }

    /** "45", "45 mins", "1h 30m", "1:30" → minutes. */
    public static function minutes(?string $value): ?int
    {
        if (! $value) {
            return null;
        }
        $value = strtolower($value);
        if (preg_match('/^(\d+):(\d{2})$/', $value, $m)) {
            $total = (int) $m[1] * 60 + (int) $m[2];
        } elseif (preg_match('/(\d+(?:\.\d+)?)\s*h/', $value, $h)) {
            preg_match('/(\d+)\s*m/', $value, $mm);
            $total = (int) round((float) $h[1] * 60) + (int) ($mm[1] ?? 0);
        } elseif (preg_match('/^(\d+)/', $value, $m)) {
            $total = (int) $m[1];
        } else {
            return null;
        }

        return $total >= 5 && $total <= 720 ? $total : null;
    }

    /** "£25", "25.50", "1,200.00" → pence. */
    public static function pence(?string $value): ?int
    {
        if ($value === null) {
            return null;
        }
        $clean = preg_replace('/[^\d.]/', '', $value);

        return is_numeric($clean) ? (int) round((float) $clean * 100) : null;
    }

    private static function status(?string $value, bool $past): BookingStatus
    {
        $value = strtolower(preg_replace('/[^a-z]/i', '', (string) $value));

        return match (true) {
            str_contains($value, 'cancel') => BookingStatus::Cancelled,
            str_contains($value, 'noshow') || str_contains($value, 'didnotattend') || $value === 'dna' || $value === 'missed' => BookingStatus::NoShow,
            $past => BookingStatus::Completed,
            default => BookingStatus::Confirmed,
        };
    }

    private static function truthy(?string $value): bool
    {
        return in_array(strtolower((string) $value), ['1', 'yes', 'y', 'true', 'subscribed', 'opted in', 'opt in', 'x'], true);
    }

    private static function note(array &$result, string $message): void
    {
        if (count($result['errors']) < 50) {
            $result['errors'][] = $message;
        }
    }
}
