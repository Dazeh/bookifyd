<?php

use App\Enums\BookingStatus;
use App\Exceptions\SlotUnavailableException;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\TimeOff;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Support\CurrentShop;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Title('Calendar')] class extends Component {
    use \Livewire\WithFileUploads;

    /** Adding to the client's record from a booking: a note (appended, dated) and photos. */
    public string $clientNote = '';
    public array $clientPhotos = [];
    public string $clientPhotoNote = '';
    #[Url]
    public string $date = '';

    /** week (the default), day (a column per team member) or month. Remembered between visits. */
    #[Url(except: 'week')]
    public string $view = 'week';

    // New booking form
    public bool $showNew = false;
    public ?int $newStaffId = null;
    public string $newTime = '';
    public ?int $newServiceId = null;

    /** Bumped on every open so the service <select> is rebuilt and its placeholder shows again. */
    public int $newFormKey = 0;
    public string $customerSearch = '';
    public ?int $customerId = null;
    public string $newName = '';
    public string $newPhone = '';
    public string $newEmail = '';
    public string $newNotes = '';
    public bool $walkIn = false;
    public bool $allowOverlap = false;

    /** Repeat bookings: every this many weeks (0 = just once), this many times in all. */
    public int $repeatWeeks = 0;
    public int $repeatTimes = 4;

    // Taking payment in the shop
    public string $payAmount = '';
    public string $payTip = '';
    public string $payMethod = 'card';

    // Fill a gap
    public ?int $gapStaffId = null;
    public string $gapDate = '';
    public string $gapTime = '';
    public string $gapOffer = '';

    public const PAY_METHODS = ['card' => 'Card', 'cash' => 'Cash', 'other' => 'Other'];

    // Booking details / reschedule
    public ?int $selectedId = null;
    public string $rsDate = '';
    public string $rsTime = '';
    public ?int $rsStaffId = null;

    public const PX_PER_MIN = 1.6;

    public function mount(): void
    {
        if (! request()->has('view') && in_array(session('calendar_view'), ['day', 'week', 'month'], true)) {
            $this->view = session('calendar_view');
        }
        if (! in_array($this->view, ['day', 'week', 'month'], true)) {
            $this->view = 'week';
        }
        $tz = $this->shop->timezone;
        $this->date = rescue(fn () => CarbonImmutable::parse($this->date ?: 'today', $tz)->format('Y-m-d'), now($tz)->format('Y-m-d'), false);

        // ?booking=123 (from the dashboard search) opens that booking on its day.
        if ($id = (int) request()->query('booking')) {
            $this->selectedId = $id;
            if ($this->selected) {
                $this->date = $this->selected->localStart()->format('Y-m-d');
                $this->select($id);
            } else {
                $this->selectedId = null;
            }
        } elseif (request()->boolean('new')) {
            $this->openNew();   // "New booking" in the top bar
        }
    }

    #[Computed]
    public function shop()
    {
        return CurrentShop::getOrFail();
    }

    #[Computed]
    public function day(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->date, $this->shop->timezone)->startOfDay();
    }

    /** Staff without access to everyone's diary see (and book) only their own column. */
    private function onlyStaffId(): ?int
    {
        return CurrentShop::onlyStaffId();
    }

    #[Computed]
    public function staff()
    {
        return $this->shop->staff()->where('is_active', true)
            ->when($this->onlyStaffId() !== null, fn ($q) => $q->whereKey($this->onlyStaffId()))->get();
    }

    /**
     * Calendar columns: the active team, plus anyone switched off who still has bookings this day,
     * so no booking is ever hidden. (New bookings and moves only offer the active team.)
     */
    #[Computed]
    public function columns()
    {
        $withBookings = $this->bookings->pluck('staff_id')->unique()->all();

        return $this->shop->staff()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $withBookings))
            ->when($this->onlyStaffId() !== null, fn ($q) => $q->whereKey($this->onlyStaffId()))
            ->get();
    }

    #[Computed]
    public function services()
    {
        return $this->shop->services()->active()->get();
    }

    #[Computed]
    public function windows(): array
    {
        return app(AvailabilityService::class)->workingWindows($this->shop, $this->columns, $this->day);
    }

    /** Visible hours: earliest start to latest finish across the team, with a default of 9–18. */
    #[Computed]
    public function range(): array
    {
        $starts = [9 * 60];
        $ends = [18 * 60];

        foreach ($this->windows as $windows) {
            foreach ($windows as [$s, $e]) {
                $starts[] = $s->hour * 60 + $s->minute;
                $ends[] = $e->hour * 60 + $e->minute;
            }
        }

        foreach ($this->bookings as $b) {
            $starts[] = $b->localStart()->hour * 60 + $b->localStart()->minute;
            $ends[] = $b->localEnd()->hour * 60 + $b->localEnd()->minute;
        }

        $first = (int) floor(min($starts) / 60) * 60;
        $last = (int) min(24 * 60, ceil(max($ends) / 60) * 60);

        return [$first, $last];
    }

    #[Computed]
    public function bookings()
    {
        return Booking::with('customer', 'service', 'extras', 'staff')
            ->where('shop_id', $this->shop->id)
            ->where('status', '!=', BookingStatus::Cancelled)
            ->whereBetween('starts_at', [$this->day->utc(), $this->day->endOfDay()->utc()])
            ->when($this->onlyStaffId() !== null, fn ($q) => $q->where('staff_id', $this->onlyStaffId()))
            ->orderBy('starts_at')
            ->get();
    }

    #[Computed]
    public function timeOff()
    {
        return TimeOff::where('shop_id', $this->shop->id)
            ->where('starts_at', '<', $this->day->endOfDay()->utc())
            ->where('ends_at', '>', $this->day->utc())
            ->get();
    }

    /** Busy times from the team's own calendars (synced): shown like time off. */
    #[Computed]
    public function calendarBusy()
    {
        return \App\Models\CalendarBusyTime::whereIn('staff_id', $this->columns->pluck('id'))
            ->where('starts_at', '<', $this->day->endOfDay()->utc())
            ->where('ends_at', '>', $this->day->utc())
            ->get();
    }

    /** Clients waiting for a time this day. */
    #[Computed]
    public function waitlist()
    {
        return $this->shop->waitlist()->with('service:id,name', 'staff:id,name')
            ->whereDate('date', $this->day->format('Y-m-d'))
            ->when($this->onlyStaffId() !== null, fn ($q) => $q->where(fn ($q) => $q->whereNull('staff_id')->orWhere('staff_id', $this->onlyStaffId())))
            ->orderBy('id')
            ->get();
    }

    /** No-shows per client in this day's bookings, to warn before they're due. */
    #[Computed]
    public function noShows(): array
    {
        $ids = $this->bookings->pluck('customer_id')->unique();

        return $ids->isEmpty() ? [] : Booking::whereIn('customer_id', $ids)->where('status', BookingStatus::NoShow)
            ->selectRaw('customer_id, count(*) as total')->groupBy('customer_id')->pluck('total', 'customer_id')->all();
    }

    #[Computed]
    public function selected(): ?Booking
    {
        return $this->selectedId
            ? Booking::with('customer', 'service', 'extras', 'staff', 'fees')->where('shop_id', $this->shop->id)
                ->when($this->onlyStaffId() !== null, fn ($q) => $q->where('staff_id', $this->onlyStaffId()))
                ->find($this->selectedId)
            : null;
    }

    #[Computed]
    public function customerMatches()
    {
        $term = trim($this->customerSearch);

        if (strlen($term) < 2 || $this->customerId) {
            return collect();
        }

        return Customer::where('shop_id', $this->shop->id)
            ->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"))
            ->when($this->onlyStaffId() !== null, fn ($q) => $q->whereHas('bookings', fn ($b) => $b->where('staff_id', $this->onlyStaffId())))
            ->limit(6)
            ->get();
    }

    /** Minutes from the top of the grid for a local time. */
    public function offset(CarbonImmutable|\Carbon\Carbon $time): float
    {
        return (($time->hour * 60 + $time->minute) - $this->range[0]) * self::PX_PER_MIN;
    }

    public function go(string $where): void
    {
        $step = fn (CarbonImmutable $d, int $n) => match ($this->view) {
            'week' => $d->addWeeks($n),
            'month' => $d->startOfMonth()->addMonths($n),
            default => $d->addDays($n),
        };
        $this->date = match ($where) {
            'prev' => $step($this->day, -1)->format('Y-m-d'),
            'next' => $step($this->day, 1)->format('Y-m-d'),
            default => now($this->shop->timezone)->format('Y-m-d'),
        };
        $this->resetDay();
    }

    public function updatedView(): void
    {
        if (! in_array($this->view, ['day', 'week', 'month'], true)) {
            $this->view = 'week';
        }
        session(['calendar_view' => $this->view]);
        $this->resetDay();
    }

    /** From the week or month: open one day. */
    public function showDay(string $date): void
    {
        $this->date = rescue(fn () => CarbonImmutable::parse($date, $this->shop->timezone)->format('Y-m-d'), $this->date, false);
        $this->view = 'day';   // just this visit: their chosen view stays as it was
        $this->resetDay();
    }

    /** Clicking an empty time in the week: a new booking that day. */
    public function openNewOn(string $date, string $time): void
    {
        $this->date = rescue(fn () => CarbonImmutable::parse($date, $this->shop->timezone)->format('Y-m-d'), $this->date, false);
        $this->resetDay();
        $this->openNew(null, preg_match('/^\d{2}:\d{2}$/', $time) ? $time : null);
    }

    /** The days on screen in week and month view. */
    #[Computed]
    public function days(): array
    {
        if ($this->view === 'month') {
            $first = $this->day->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY);
            $last = $this->day->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay();
        } else {
            $first = $this->day->startOfWeek(CarbonImmutable::MONDAY);
            $last = $first->addDays(6);
        }

        $days = [];
        for ($d = $first; $d->lte($last); $d = $d->addDay()) {
            $days[] = $d;
        }

        return $days;
    }

    /** Everyone's bookings across the week or month, by local date. */
    #[Computed]
    public function periodBookings()
    {
        $days = $this->days;

        return Booking::with('customer', 'service', 'extras', 'staff')
            ->where('shop_id', $this->shop->id)
            ->where('status', '!=', BookingStatus::Cancelled)
            ->whereBetween('starts_at', [$days[0]->utc(), end($days)->endOfDay()->utc()])
            ->when($this->onlyStaffId() !== null, fn ($q) => $q->where('staff_id', $this->onlyStaffId()))
            ->orderBy('starts_at')
            ->get()
            ->groupBy(fn ($b) => $b->localStart()->format('Y-m-d'));
    }

    /** Week view hours: opening times and bookings across the week, at least 9–18. */
    #[Computed]
    public function weekRange(): array
    {
        $starts = [9 * 60];
        $ends = [18 * 60];
        $staff = $this->staff;
        foreach ($this->days as $day) {
            foreach (app(AvailabilityService::class)->workingWindows($this->shop, $staff, $day) as $windows) {
                foreach ($windows as [$ws, $we]) {
                    $starts[] = $ws->hour * 60 + $ws->minute;
                    $ends[] = $we->isSameDay($day) ? $we->hour * 60 + $we->minute : 24 * 60;
                }
            }
        }
        foreach ($this->periodBookings->flatten() as $b) {
            $starts[] = $b->localStart()->hour * 60 + $b->localStart()->minute;
            $ends[] = $b->localEnd()->isSameDay($b->localStart()) ? $b->localEnd()->hour * 60 + $b->localEnd()->minute : 24 * 60;
        }

        return [(int) floor(min($starts) / 60) * 60, (int) min(24 * 60, ceil(max($ends) / 60) * 60)];
    }

    /**
     * Side by side when they overlap: each booking in a day gets a lane, and a
     * group of overlapping bookings shares the column width between its lanes.
     *
     * @return array<string, list<array{booking: Booking, lane: int, lanes: int}>>
     */
    #[Computed]
    public function weekLayout(): array
    {
        $layout = [];
        foreach ($this->periodBookings as $date => $bookings) {
            $placed = [];
            $group = [];
            $groupEnd = null;
            $laneEnds = [];
            $flush = function () use (&$group, &$placed, &$laneEnds) {
                $lanes = max(1, count($laneEnds));
                foreach ($group as $item) {
                    $placed[] = $item + ['lanes' => $lanes];
                }
                $group = [];
                $laneEnds = [];
            };

            foreach ($bookings->sortBy('starts_at') as $b) {
                if ($groupEnd !== null && $b->starts_at->gte($groupEnd)) {
                    $flush();
                    $groupEnd = null;
                }
                $lane = 0;
                while (isset($laneEnds[$lane]) && $laneEnds[$lane]->gt($b->starts_at)) {
                    $lane++;
                }
                $laneEnds[$lane] = $b->ends_at;
                $group[] = ['booking' => $b, 'lane' => $lane];
                $groupEnd = $groupEnd === null || $b->ends_at->gt($groupEnd) ? $b->ends_at : $groupEnd;
            }
            $flush();
            $layout[$date] = $placed;
        }

        return $layout;
    }

    #[Computed]
    public function heading(): string
    {
        return match ($this->view) {
            'week' => (function () {
                $days = $this->days;
                [$a, $b] = [$days[0], $days[count($days) - 1]];

                return $a->month === $b->month ? $a->format('j').' – '.$b->format('j F Y') : $a->format('j M').' – '.$b->format('j M Y');
            })(),
            'month' => $this->day->format('F Y'),
            default => $this->day->format('l j F Y'),
        };
    }

    public function updatedDate(): void
    {
        $this->resetDay();
    }

    public function openNew(?int $staffId = null, ?string $time = null): void
    {
        $this->resetErrorBag();
        $this->reset('newServiceId', 'customerSearch', 'customerId', 'newName', 'newPhone', 'newEmail', 'newNotes', 'walkIn', 'allowOverlap', 'repeatWeeks', 'repeatTimes');
        $this->newStaffId = $staffId ?? $this->staff->first()?->id;
        $this->newFormKey++;
        $this->newTime = $time ?? now($this->shop->timezone)->addMinutes(15 - now()->minute % 15)->format('H:i');
        $this->showNew = true;
    }

    public function chooseCustomer(int $id): void
    {
        $customer = Customer::where('shop_id', $this->shop->id)
            ->when($this->onlyStaffId() !== null, fn ($q) => $q->whereHas('bookings', fn ($b) => $b->where('staff_id', $this->onlyStaffId())))
            ->findOrFail($id);
        $this->customerId = $customer->id;
        $this->newName = $customer->name;
        $this->newPhone = (string) $customer->phone;
        $this->newEmail = (string) $customer->email;
        $this->customerSearch = $customer->name;
    }

    public function clearCustomer(): void
    {
        $this->reset('customerId', 'customerSearch', 'newName', 'newPhone', 'newEmail');
    }

    public function createBooking(BookingService $bookings): void
    {
        $this->validate([
            'newServiceId' => ['required', 'integer'],
            'newStaffId' => ['required', 'integer'],
            'newTime' => ['required', 'date_format:H:i'],
            'newName' => [$this->walkIn ? 'nullable' : 'required', 'string', 'max:120'],
            'newEmail' => ['nullable', 'email', 'max:255'],
            'newPhone' => ['nullable', 'string', 'max:40'],
            'repeatWeeks' => ['integer', 'in:0,1,2,3,4,5,6,8,10,12'],
            'repeatTimes' => ['integer', 'min:2', 'max:26'],
        ], [], ['newServiceId' => 'service', 'newStaffId' => 'team member', 'newTime' => 'time', 'newName' => 'client name']);

        $service = $this->services->firstWhere('id', $this->newServiceId) ?? abort(404);
        $staff = $this->staff->firstWhere('id', $this->newStaffId) ?? abort(404);
        $repeat = $this->repeatWeeks > 0 && ! $this->walkIn;
        $series = $repeat ? (string) \Illuminate\Support\Str::uuid() : null;
        $first = CarbonImmutable::parse($this->date.' '.$this->newTime, $this->shop->timezone);
        $book = fn (CarbonImmutable $at) => $bookings->book(
            shop: $this->shop,
            service: $service,
            staff: $staff,
            localStart: $at,
            customerData: ['name' => $this->newName ?: 'Walk-in', 'email' => $this->newEmail, 'phone' => $this->newPhone],
            source: $this->walkIn ? 'walk_in' : 'dashboard',
            force: $this->allowOverlap,
            notes: $this->newNotes ?: null,
            series: $series,
        );

        try {
            $book($first);
        } catch (SlotUnavailableException) {
            $this->addError('newTime', $staff->name.' isn\'t free for '.$service->formattedDuration().' at '.$this->newTime.'. Tick "Allow double booking" to book anyway.');

            return;
        }

        // The rest of a repeat: any that clash are skipped and listed, rather than stopping the lot.
        $made = 1;
        $skipped = [];
        if ($repeat) {
            foreach (range(1, $this->repeatTimes - 1) as $i) {
                // Same wall-clock time, even across a clock change.
                $at = CarbonImmutable::parse($first->addWeeks($this->repeatWeeks * $i)->format('Y-m-d').' '.$this->newTime, $this->shop->timezone);
                try {
                    $book($at);
                    $made++;
                } catch (SlotUnavailableException) {
                    $skipped[] = $at->format('D j M');
                }
            }
        }

        $this->showNew = false;
        $this->resetDay();

        $skipped
            ? Flux::toast(variant: 'warning', heading: $made.' bookings added', text: 'Not free, so skipped: '.implode(', ', $skipped).'.', duration: 12000)
            : Flux::toast(variant: 'success', text: $made > 1 ? $made.' bookings added, every '.($this->repeatWeeks === 1 ? 'week' : $this->repeatWeeks.' weeks').'.' : 'Booking added.');
    }

    /** Cancel this booking and the rest of its repeat that's still to come. */
    public function cancelSeries(BookingService $bookings): void
    {
        $booking = $this->selected ?? abort(404);
        abort_unless($booking->series, 404);

        $rest = Booking::where('shop_id', $this->shop->id)->where('series', $booking->series)
            ->where('starts_at', '>=', $booking->starts_at)->get()->filter->isActive();
        foreach ($rest as $b) {
            $bookings->cancel($b, 'shop');
        }

        Flux::modal('booking-details')->close();
        $this->resetDay();
        Flux::toast(text: $rest->count().' '.\Illuminate\Support\Str::plural('booking', $rest->count()).' cancelled.');
    }

    /** Payment taken in the shop: what was paid, how, and any tip. Marks the visit as done. */
    public function takePayment(): void
    {
        $booking = $this->selected ?? abort(404);
        abort_if($booking->status === BookingStatus::Cancelled, 409);

        $this->validate([
            'payAmount' => ['required', 'numeric', 'min:0', 'max:100000'],
            'payTip' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'payMethod' => ['required', 'in:'.implode(',', array_keys(self::PAY_METHODS))],
        ], [], ['payAmount' => 'amount', 'payTip' => 'tip', 'payMethod' => 'method']);

        $tip = \App\Support\Money::toMinor($this->payTip ?: 0);
        $booking->update([
            'paid_at' => now(),
            'paid_method' => $this->payMethod,
            'paid_amount' => \App\Support\Money::toMinor($this->payAmount),
            'tip_amount' => $booking->online_tip + $tip,
            'status' => $booking->isActive() ? BookingStatus::Completed : $booking->status,
        ]);

        unset($this->selected);
        $this->resetDay();
        Flux::toast(variant: 'success', text: 'Payment recorded'.($tip ? ' with a '.$this->shop->formatMoney($tip).' tip' : '').'.');
    }

    /** A dated line added to the end of the client's notes; what's there is kept. */
    public function addClientNote(): void
    {
        $booking = $this->selected ?? abort(404);
        $this->validate(['clientNote' => ['required', 'string', 'max:500']], ['clientNote.required' => 'Write a note first.']);

        $booking->customer->appendNote($this->clientNote, auth()->user()->name);
        $this->reset('clientNote');
        unset($this->selected);
        Flux::toast(variant: 'success', text: 'Added to '.$booking->customer->firstName().'\'s notes.');
    }

    public function updatedClientPhotos(): void
    {
        $booking = $this->selected ?? abort(404);
        $this->validate(
            ['clientPhotos' => ['array', 'max:'.Customer::MAX_PHOTOS], 'clientPhotos.*' => Customer::photoRules()],
            ['clientPhotos.*.image' => 'Photos must be images.', 'clientPhotos.*.mimes' => 'Photos must be images (JPG, PNG or WebP).', 'clientPhotos.*.max' => 'Each photo can be up to 10 MB.'],
        );

        $added = $booking->customer->addPhotos($this->clientPhotos, $this->clientPhotoNote ?: $booking->serviceSummary());
        $this->reset('clientPhotos', 'clientPhotoNote');
        unset($this->selected);
        $added
            ? Flux::toast(variant: 'success', text: ($added === 1 ? 'Photo' : $added.' photos').' added to '.$booking->customer->firstName().'\'s record.')
            : Flux::toast(variant: 'warning', text: 'Their record already has '.Customer::MAX_PHOTOS.' photos. Delete some on their page first.');
    }

    public function undoPayment(): void
    {
        $booking = $this->selected ?? abort(404);
        $booking->update(['paid_at' => null, 'paid_method' => null, 'paid_amount' => null, 'tip_amount' => $booking->online_tip]);
        unset($this->selected);
        Flux::toast(text: 'Payment removed.');
    }

    /* ------------------------------------------------------------ fill a gap */

    public function openGap(?int $staffId = null, ?string $time = null): void
    {
        $this->resetErrorBag();
        $this->gapStaffId = $staffId ?? $this->onlyStaffId() ?? $this->staff->first()?->id;
        $this->gapDate = max($this->date, now($this->shop->timezone)->format('Y-m-d'));
        $this->gapTime = $time ?? '';
        $this->gapOffer = '';
        unset($this->gapTimes, $this->gapRecipients);
        Flux::modal('fill-gap')->show();
    }

    public function updatedGapStaffId(): void
    {
        unset($this->gapTimes, $this->gapRecipients);
        $this->gapTime = '';
    }

    public function updatedGapDate(): void
    {
        unset($this->gapTimes);
        $this->gapTime = '';
    }

    /** Free start times for the shortest service this person does, so a gap of any size shows. */
    #[Computed]
    public function gapTimes(): array
    {
        $staff = $this->staff->firstWhere('id', $this->gapStaffId);
        $service = $staff?->services()->active()->bookableAlone()->orderBy('duration_minutes')->first();
        if (! $service || ! $this->gapDate) {
            return [];
        }

        return array_keys(app(AvailabilityService::class)->slots($this->shop, $service, $this->gapDate, $staff));
    }

    #[Computed]
    public function gapRecipients()
    {
        return app(\App\Services\GapFiller::class)->recipients($this->shop, $this->staff->firstWhere('id', $this->gapStaffId));
    }

    public function sendGap(\App\Services\GapFiller $gaps): void
    {
        abort_unless(auth()->user()->canManageShop($this->shop) || $this->onlyStaffId() === $this->gapStaffId, 403);
        $this->validate([
            'gapStaffId' => ['required', 'integer'],
            'gapDate' => ['required', 'date_format:Y-m-d'],
            'gapTime' => ['required', 'date_format:H:i', 'in:'.implode(',', $this->gapTimes ?: ['-'])],
            'gapOffer' => ['nullable', 'string', 'max:160'],
        ], ['gapTime.in' => 'Choose one of the free times.', 'gapTime.required' => 'Choose one of the free times.']);

        $staff = $this->staff->firstWhere('id', $this->gapStaffId) ?? abort(404);
        $sent = $gaps->send($this->shop, $staff, CarbonImmutable::parse($this->gapDate.' '.$this->gapTime, $this->shop->timezone), $this->gapOffer ?: null);
        unset($this->gapRecipients);

        Flux::modal('fill-gap')->close();
        Flux::toast(variant: $sent ? 'success' : 'warning', text: $sent ? 'Sent to '.$sent.' '.\Illuminate\Support\Str::plural('client', $sent).'. The first to book gets it.' : 'No clients are due a visit right now.');
    }

    public function select(int $id): void
    {
        $this->selectedId = $id;
        unset($this->selected);
        abort_unless($this->selected, 404);

        $this->rsDate = $this->selected->localStart()->format('Y-m-d');
        $this->rsTime = $this->selected->localStart()->format('H:i');
        $this->payAmount = \App\Support\Money::toMajor($this->selected->paid_amount ?? $this->selected->balanceDue());
        $this->payTip = '';
        $this->payMethod = $this->selected->paid_method ?? 'card';
        // Someone who's been switched off can't take bookings: start with someone on the team instead
        // (by the same name if there is one, e.g. a duplicate), so what the menu shows is what's chosen.
        $current = $this->selected->staff;
        $this->rsStaffId = $this->staff->contains('id', $current?->id)
            ? $current->id
            : ($this->staff->firstWhere('name', $current?->name) ?? $this->staff->first())?->id;
        $this->resetErrorBag();
        $this->reset('clientNote', 'clientPhotos', 'clientPhotoNote');
        Flux::modal('booking-details')->show();
    }

    /** Fees that could be charged to this booking's saved card now (managers and owners only). */
    #[Computed]
    public function chargeableFees(): array
    {
        $booking = $this->selected;

        return $booking && auth()->user()->canManageShop($this->shop)
            ? app(\App\Services\BookingFees::class)->available($booking)
            : [];
    }

    public function chargeFee(string $type, \App\Services\BookingFees $fees): void
    {
        abort_unless(auth()->user()->canManageShop($this->shop), 403);
        $booking = $this->selected ?? abort(404);
        abort_unless(array_key_exists($type, $this->chargeableFees), 409);

        $fee = $fees->charge($booking, $type, auth()->user());
        unset($this->selected, $this->chargeableFees);

        $fee->status === 'succeeded'
            ? Flux::toast(variant: 'success', text: $fee->formattedAmount().' '.strtolower($fee->label()).' charged. '.$booking->customer->name.' has been emailed a receipt.')
            : Flux::toast(variant: 'danger', heading: 'Not charged', text: $fee->failure, duration: 10000);
    }

    public function refundFee(int $feeId, \App\Services\BookingFees $fees): void
    {
        abort_unless(auth()->user()->canManageShop($this->shop), 403);
        $booking = $this->selected ?? abort(404);
        $fee = $booking->fees->firstWhere('id', $feeId) ?? abort(404);

        try {
            $fees->refund($fee);
            Flux::toast(variant: 'success', text: $fee->formattedAmount().' refunded. It reaches the card in 5–10 working days.');
        } catch (\Throwable $e) {
            report($e);
            Flux::toast(variant: 'danger', text: 'The refund didn\'t go through. You can refund it in your Stripe dashboard.');
        }

        unset($this->selected, $this->chargeableFees);
    }

    public function setStatus(string $status, BookingService $bookings): void
    {
        $booking = $this->selected ?? abort(404);
        $bookings->setStatus($booking, BookingStatus::from($status));

        // A no-show or late cancellation with a card saved: stay open, so the fee can be charged straight away
        // (cancelled bookings leave the calendar, so this is the place to do it).
        if (in_array($status, ['no_show', 'cancelled'], true) && $booking->hasCard()) {
            unset($this->selected, $this->chargeableFees);
            $this->resetDay();
            Flux::toast(text: $status === 'no_show' ? 'Marked as a no-show.' : 'Booking cancelled.');

            return;
        }

        Flux::modal('booking-details')->close();
        $this->resetDay();
        Flux::toast(text: 'Booking marked as '.strtolower(BookingStatus::from($status)->label()).'.');
    }

    public function reschedule(BookingService $bookings): void
    {
        $this->validate(
            ['rsDate' => 'required|date', 'rsTime' => 'required|date_format:H:i', 'rsStaffId' => 'required|integer'],
            ['rsStaffId.required' => 'Choose who the booking is with.'],
        );

        $booking = $this->selected ?? abort(404);
        if (! $staff = $this->staff->firstWhere('id', $this->rsStaffId)) {
            $this->addError('rsStaffId', 'Choose someone who is on the team.');

            return;
        }

        try {
            $bookings->reschedule($booking, CarbonImmutable::parse($this->rsDate.' '.$this->rsTime, $this->shop->timezone), $staff);
        } catch (SlotUnavailableException) {
            $this->addError('rsTime', 'That time is not available.');

            return;
        }

        Flux::modal('booking-details')->close();
        $this->date = $this->rsDate;
        $this->resetDay();
        Flux::toast(variant: 'success', text: 'Booking moved.');
    }

    /**
     * Dragging a booking to another time (and, in the day view, another team member's
     * column). The same checks as moving it from the booking's details.
     */
    public function drop(BookingService $bookings, int $id, string $date, int $minutes, ?int $staffId = null): void
    {
        $booking = Booking::where('shop_id', $this->shop->id)
            ->when($this->onlyStaffId() !== null, fn ($q) => $q->where('staff_id', $this->onlyStaffId()))
            ->findOrFail($id);

        if (! in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::PendingPayment], true)) {
            Flux::toast(variant: 'warning', text: 'Only upcoming bookings can be moved.');

            return;
        }

        $staff = $this->staff->firstWhere('id', $staffId ?? $booking->staff_id);
        $at = rescue(fn () => CarbonImmutable::parse($date, $this->shop->timezone)->startOfDay()->addMinutes(max(0, min(24 * 60 - 5, $minutes))), null, false);
        if (! $staff || ! $at) {
            Flux::toast(variant: 'warning', text: $staff ? 'That time isn\'t valid.' : 'Choose someone who is on the team.');

            return;
        }

        if ($at->equalTo($booking->localStart()) && $staff->id === $booking->staff_id) {
            return;
        }

        $fromStaff = $booking->staff_id;
        try {
            $bookings->reschedule($booking, $at, $staff);
        } catch (SlotUnavailableException) {
            $this->resetDay();
            Flux::toast(variant: 'danger', text: $staff->name.' isn\'t free at '.$at->format('H:i').' on '.$at->format('D j M').'.');

            return;
        }

        $this->resetDay();
        Flux::toast(variant: 'success', text: 'Moved to '.$at->format('D j M, H:i').($staff->id !== $fromStaff ? ' with '.$staff->name : '').'.');
    }

    private function resetDay(): void
    {
        unset($this->day, $this->bookings, $this->windows, $this->range, $this->timeOff, $this->selected, $this->calendarBusy, $this->waitlist, $this->noShows,
            $this->days, $this->periodBookings, $this->weekRange, $this->weekLayout, $this->heading);
    }
}; ?>

@php
    [$gridStart, $gridEnd] = $this->range;
    $px = $this::PX_PER_MIN;
    $isToday = $this->day->isSameDay(now($this->shop->timezone));
    $nowOffset = $isToday ? $this->offset(now($this->shop->timezone)) : null;
@endphp

<div class="flex h-full flex-col gap-4" x-data="calendarDrag($wire)">
    <div class="flex flex-wrap items-center gap-2">
        <flux:heading size="xl" class="mr-4">{{ $this->heading }}</flux:heading>
        <flux:button size="sm" icon="chevron-left" wire:click="go('prev')" aria-label="Previous {{ $view }}" />
        <flux:button size="sm" wire:click="go('today')">Today</flux:button>
        <flux:button size="sm" icon="chevron-right" wire:click="go('next')" aria-label="Next {{ $view }}" />
        <input type="date" wire:model.live="date" class="rounded-lg border border-zinc-200 bg-white px-2 py-1 text-sm dark:border-zinc-600 dark:bg-zinc-800" />
        <flux:spacer />
        <flux:radio.group wire:model.live="view" variant="segmented" size="sm">
            <flux:radio value="day" label="Day" />
            <flux:radio value="week" label="Week" />
            <flux:radio value="month" label="Month" />
        </flux:radio.group>
        <flux:button size="sm" icon="megaphone" wire:click="openGap">Fill a gap</flux:button>
        <flux:button size="sm" variant="primary" icon="plus" wire:click="openNew">New booking</flux:button>
    </div>

    @if ($view === 'day' && $this->waitlist->isNotEmpty())
        <details class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm dark:border-amber-900 dark:bg-amber-950/30">
            <summary class="flex cursor-pointer items-center gap-2 font-medium">
                <flux:icon.bell-alert variant="mini" class="text-amber-600" />
                {{ $this->waitlist->count() }} {{ Str::plural('client', $this->waitlist->count()) }} waiting for a time {{ $this->day->isToday() ? 'today' : 'this day' }}
                <span class="font-normal text-zinc-500">· they're emailed automatically if a booking is cancelled or moved</span>
            </summary>
            <ul class="mt-2 space-y-1">
                @foreach ($this->waitlist as $entry)
                    <li wire:key="wait-{{ $entry->id }}">
                        <span class="font-medium">{{ $entry->name }}</span>
                        <span class="text-zinc-500">· {{ $entry->service?->name }}{{ $entry->staff ? ' with '.$entry->staff->name : '' }}</span>
                        @if ($entry->phone) · <a href="tel:{{ $entry->phone }}" class="underline">{{ $entry->phone }}</a> @endif
                        · <a href="mailto:{{ $entry->email }}" class="underline">{{ $entry->email }}</a>
                        @if ($entry->notified_at) <flux:badge size="sm" color="green" class="ml-1">Told about a free time</flux:badge> @endif
                    </li>
                @endforeach
            </ul>
        </details>
    @endif

    @if ($this->columns->isEmpty())
        <flux:callout icon="user-group">Add a team member to start using the calendar.</flux:callout>
    @elseif ($view === 'week')
        @include('partials.calendar-week', ['cal' => $this])
    @elseif ($view === 'month')
        @include('partials.calendar-month', ['cal' => $this])
    @else
        <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
            <div class="flex min-w-max" wire:loading.class="opacity-60">
                {{-- Time gutter --}}
                <div class="sticky left-0 z-20 w-16 shrink-0 border-r border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="h-14 border-b border-zinc-200 dark:border-zinc-700"></div>
                    <div class="relative" style="height: {{ ($gridEnd - $gridStart) * $px }}px">
                        @for ($m = $gridStart; $m < $gridEnd; $m += 60)
                            <div class="absolute right-2 -translate-y-2 text-xs text-zinc-500" style="top: {{ ($m - $gridStart) * $px }}px">{{ sprintf('%02d:00', intdiv($m, 60)) }}</div>
                        @endfor
                    </div>
                </div>

                @foreach ($this->columns as $member)
                    <div class="w-56 shrink-0 border-r border-zinc-200 last:border-r-0 dark:border-zinc-700" wire:key="col-{{ $member->id }}">
                        <div class="sticky top-0 z-10 flex h-14 items-center gap-2 border-b border-zinc-200 bg-white px-3 dark:border-zinc-700 dark:bg-zinc-900">
                            <span class="flex size-8 items-center justify-center rounded-full text-xs font-semibold text-white" style="background: {{ $member->color }}">{{ $member->initials() }}</span>
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-medium">{{ $member->name }}</span>
                                @unless ($member->is_active)
                                    <span class="block text-xs text-amber-600 dark:text-amber-400">Not active · move these bookings</span>
                                @endunless
                            </span>
                        </div>

                        <div class="relative bg-zinc-100 dark:bg-zinc-800/60" style="height: {{ ($gridEnd - $gridStart) * $px }}px"
                            @if ($member->is_active) data-drop-col data-date="{{ $this->day->format('Y-m-d') }}" data-staff="{{ $member->id }}" data-start="{{ $gridStart }}" data-end="{{ $gridEnd }}" data-px="{{ $px }}" @endif>
                            {{-- Working hours (white) over the non-working background (grey) --}}
                            @foreach ($this->windows[$member->id] ?? [] as [$ws, $we])
                                <div class="absolute inset-x-0 bg-white dark:bg-zinc-900" style="top: {{ $this->offset($ws) }}px; height: {{ $ws->diffInMinutes($we) * $px }}px"></div>
                            @endforeach

                            {{-- Clickable 15-minute cells (not for someone who's switched off) --}}
                            @for ($m = $gridStart; $member->is_active && $m < $gridEnd; $m += 15)
                                <button type="button" wire:click="openNew({{ $member->id }}, '{{ sprintf('%02d:%02d', intdiv($m, 60), $m % 60) }}')"
                                    class="absolute inset-x-0 border-t {{ $m % 60 === 0 ? 'border-zinc-200 dark:border-zinc-700' : 'border-zinc-100 dark:border-zinc-800' }} hover:bg-violet-50 dark:hover:bg-violet-500/10"
                                    style="top: {{ ($m - $gridStart) * $px }}px; height: {{ 15 * $px }}px"
                                    aria-label="Book {{ $member->name }} at {{ sprintf('%02d:%02d', intdiv($m, 60), $m % 60) }}"></button>
                            @endfor

                            {{-- Time off --}}
                            @foreach ($this->timeOff->filter(fn ($t) => $t->staff_id === null || $t->staff_id === $member->id) as $off)
                                @php
                                    $os = CarbonImmutable::instance($off->starts_at)->setTimezone($this->shop->timezone)->max($this->day->setTime(intdiv($gridStart, 60), 0));
                                    $oe = CarbonImmutable::instance($off->ends_at)->setTimezone($this->shop->timezone)->min($this->day->setTime(0, 0)->addMinutes($gridEnd));
                                @endphp
                                @if ($oe->gt($os))
                                    <div class="pointer-events-none absolute inset-x-1 rounded-md bg-[repeating-linear-gradient(45deg,var(--color-zinc-200),var(--color-zinc-200)_6px,var(--color-zinc-100)_6px,var(--color-zinc-100)_12px)] p-1.5 text-xs text-zinc-600 dark:bg-[repeating-linear-gradient(45deg,var(--color-zinc-700),var(--color-zinc-700)_6px,var(--color-zinc-800)_6px,var(--color-zinc-800)_12px)] dark:text-zinc-300"
                                        style="top: {{ $this->offset($os) }}px; height: {{ $os->diffInMinutes($oe) * $px }}px">
                                        {{ $off->reason ?: 'Unavailable' }}
                                    </div>
                                @endif
                            @endforeach

                            {{-- Busy in their own calendar --}}
                            @foreach ($this->calendarBusy->where('staff_id', $member->id) as $busy)
                                @php
                                    $bs = CarbonImmutable::instance($busy->starts_at)->setTimezone($this->shop->timezone)->max($this->day->setTime(intdiv($gridStart, 60), 0));
                                    $be = CarbonImmutable::instance($busy->ends_at)->setTimezone($this->shop->timezone)->min($this->day->setTime(0, 0)->addMinutes($gridEnd));
                                @endphp
                                @if ($be->gt($bs))
                                    <div class="pointer-events-none absolute inset-x-1 rounded-md border border-dashed border-zinc-300 bg-zinc-50/90 p-1.5 text-xs text-zinc-500 dark:border-zinc-600 dark:bg-zinc-800/90 dark:text-zinc-400"
                                        style="top: {{ $this->offset($bs) }}px; height: {{ $bs->diffInMinutes($be) * $px }}px">
                                        Busy (own calendar)
                                    </div>
                                @endif
                            @endforeach

                            {{-- Bookings --}}
                            @foreach ($this->bookings->where('staff_id', $member->id) as $booking)
                                @php
                                    $bs = $booking->localStart();
                                    $height = max(22, $booking->starts_at->diffInMinutes($booking->ends_at) * $px - 2);
                                @endphp
                                @php
                                    $movable = in_array($booking->status, [\App\Enums\BookingStatus::Confirmed, \App\Enums\BookingStatus::PendingPayment], true) && $booking->starts_at->isFuture();
                                @endphp
                                <button type="button" wire:key="bk-{{ $booking->id }}" x-on:click="open({{ $booking->id }})" x-on:pointerdown="start($event, $el)"
                                    data-booking-id="{{ $booking->id }}" data-duration="{{ $booking->starts_at->diffInMinutes($booking->ends_at) }}" data-movable="{{ $movable ? 1 : 0 }}"
                                    @class([
                                        'absolute inset-x-1 z-10 overflow-hidden rounded-md border-l-4 px-2 py-1 text-left text-xs shadow-sm select-none hover:z-20 hover:ring-2 hover:ring-zinc-400',
                                        'cursor-grab' => $movable,
                                        'opacity-60' => in_array($booking->status, [BookingStatus::Completed, BookingStatus::NoShow]),
                                        'border-dashed' => $booking->status === BookingStatus::PendingPayment,
                                    ])
                                    style="top: {{ $this->offset($bs) + 1 }}px; height: {{ $height }}px; border-color: {{ $member->color }}; background: color-mix(in srgb, {{ $member->color }} 18%, white)">
                                    <div class="font-semibold text-zinc-900">{{ $bs->format('H:i') }} {{ $booking->customer->name }}</div>
                                    <div class="truncate text-zinc-700">{{ $booking->serviceSummary() }}</div>
                                    @if ($booking->status !== BookingStatus::Confirmed)
                                        <div class="truncate font-medium text-zinc-700">{{ $booking->status->label() }}</div>
                                    @endif
                                </button>
                            @endforeach

                            @if ($nowOffset !== null && $nowOffset >= 0)
                                <div class="pointer-events-none absolute inset-x-0 z-30 border-t-2 border-red-500" style="top: {{ $nowOffset }}px"></div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- New booking --}}
    <flux:modal wire:model.self="showNew" class="w-full max-w-lg">
        <form wire:submit="createBooking" class="space-y-5">
            <flux:heading size="lg">New booking · {{ $this->day->format('D j M') }}</flux:heading>

            <flux:select wire:model="newServiceId" wire:key="new-service-{{ $newFormKey }}" label="Service" placeholder="Choose a service…">
                @foreach ($this->services as $service)
                    <flux:select.option :value="$service->id">{{ $service->name }} ({{ $service->formattedDuration() }}, {{ $service->formattedPrice() }})</flux:select.option>
                @endforeach
            </flux:select>

            <div class="grid grid-cols-2 gap-4">
                <flux:select wire:model="newStaffId" label="With">
                    @foreach ($this->staff as $member)
                        <flux:select.option :value="$member->id">{{ $member->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input type="time" step="300" wire:model="newTime" label="Start time" />
            </div>

            <flux:checkbox wire:model.live="walkIn" label="Walk-in (no client details)" />

            @unless ($walkIn)
                <div class="relative">
                    <flux:input wire:model.live.debounce.250ms="customerSearch" label="Find existing client" placeholder="Name, phone or email" icon="magnifying-glass" :disabled="(bool) $customerId" />
                    @if ($customerId)
                        <button type="button" wire:click="clearCustomer" class="mt-1 text-xs text-violet-600 underline">Clear – new client instead</button>
                    @endif
                    @if ($this->customerMatches->isNotEmpty())
                        <div class="absolute z-50 mt-1 w-full overflow-hidden rounded-lg border border-zinc-200 bg-white shadow-lg dark:border-zinc-600 dark:bg-zinc-800">
                            @foreach ($this->customerMatches as $c)
                                <button type="button" wire:click="chooseCustomer({{ $c->id }})" class="block w-full px-3 py-2 text-left text-sm hover:bg-zinc-100 dark:hover:bg-zinc-700">
                                    {{ $c->name }} <span class="text-zinc-500">{{ $c->phone ?: $c->email }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>

                <flux:input wire:model="newName" label="Client name" :disabled="(bool) $customerId" />
                <div class="grid grid-cols-2 gap-4">
                    <flux:input wire:model="newPhone" label="Phone" type="tel" />
                    <flux:input wire:model="newEmail" label="Email" type="email" description="Sends a confirmation" />
                </div>
            @endunless

            @unless ($walkIn)
                <div class="grid grid-cols-2 gap-4">
                    <flux:select wire:model.live="repeatWeeks" label="Repeat">
                        <flux:select.option value="0">Just once</flux:select.option>
                        @foreach ([1, 2, 3, 4, 5, 6, 8, 10, 12] as $w)
                            <flux:select.option :value="$w">Every {{ $w === 1 ? 'week' : $w.' weeks' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    @if ($repeatWeeks > 0)
                        <flux:select wire:model="repeatTimes" label="How many in all">
                            @foreach ([2, 3, 4, 5, 6, 8, 10, 12, 26] as $n)
                                <flux:select.option :value="$n">{{ $n }} bookings</flux:select.option>
                            @endforeach
                        </flux:select>
                    @endif
                </div>
            @endunless

            <flux:textarea wire:model="newNotes" label="Internal notes" rows="2" />
            <flux:checkbox wire:model="allowOverlap" label="Allow double booking / outside working hours" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Save booking</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Booking details --}}
    <flux:modal name="booking-details" class="w-full max-w-lg">
        @if ($b = $this->selected)
            <div class="space-y-5">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:heading size="lg">{{ $b->customer->name }}</flux:heading>
                        @if ($missed = $this->noShows[$b->customer_id] ?? 0)
                            <flux:badge size="sm" color="red" icon="exclamation-triangle" class="my-1">{{ $missed }} missed {{ Str::plural('appointment', $missed) }} before</flux:badge>
                        @endif
                        <flux:text>{{ $b->serviceSummary() }} with {{ $b->staff->name }}</flux:text>
                        <flux:text>{{ $b->localStart()->format('D j M, H:i') }}–{{ $b->localEnd()->format('H:i') }}</flux:text>
                    </div>
                    <flux:badge :color="$b->status->color()">{{ $b->status->label() }}</flux:badge>
                </div>

                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div><dt class="text-zinc-500">Phone</dt><dd>@if ($b->customer->phone)<a class="underline" href="tel:{{ $b->customer->phone }}">{{ $b->customer->phone }}</a>@else – @endif</dd></div>
                    <div><dt class="text-zinc-500">Email</dt><dd class="truncate">{{ $b->customer->email ?: '–' }}</dd></div>
                    <div><dt class="text-zinc-500">Price</dt><dd>{{ $b->formattedPrice() }}</dd></div>
                    @if ($b->card_required)
                        <div><dt class="text-zinc-500">Card</dt><dd>{{ $b->cardLabel() ?? 'Not saved yet' }}</dd></div>
                    @else
                        <div><dt class="text-zinc-500">Deposit</dt><dd>{{ $b->deposit_amount ? $this->shop->formatMoney($b->deposit_amount).($b->deposit_paid_at ? ' paid' : ' unpaid') : '–' }}</dd></div>
                    @endif
                    @if ($b->voucher_amount > 0)
                        <div><dt class="text-zinc-500">Gift voucher</dt><dd>{{ $this->shop->formatMoney($b->voucher_amount) }} paid</dd></div>
                    @endif
                    @if ($b->package_amount > 0)
                        <div><dt class="text-zinc-500">Package</dt><dd>{{ $b->customerPackage?->name ?? 'Package' }} ({{ $b->customerPackage?->remaining() ?? 0 }} left)</dd></div>
                    @endif
                    @if ($b->membership_amount > 0)
                        <div><dt class="text-zinc-500">Membership</dt><dd>{{ $b->membership_covered ? 'Covered' : $this->shop->formatMoney($b->membership_amount).' off' }}</dd></div>
                    @endif
                    @if ($b->voucher_amount > 0 || $b->package_amount > 0 || $b->membership_amount > 0)
                        <div><dt class="text-zinc-500">To pay</dt><dd class="font-medium">{{ $this->shop->formatMoney($b->balanceDue()) }}</dd></div>
                    @endif
                    @if ($b->tip_amount > 0)
                        <div><dt class="text-zinc-500">Tip</dt><dd>{{ $this->shop->formatMoney($b->tip_amount) }}{{ $b->online_tip ? ' ('.$this->shop->formatMoney($b->online_tip).' online)' : '' }}</dd></div>
                    @endif
                    <div><dt class="text-zinc-500">Source</dt><dd>{{ str_replace('_', '-', ucfirst($b->source)) }}</dd></div>
                    <div><dt class="text-zinc-500">Ref</dt><dd class="font-mono">{{ $b->reference }}</dd></div>
                </dl>

                @if ($b->customer->isBlocked())
                    <flux:callout icon="no-symbol" variant="danger" heading="Blocked from booking online" />
                @endif
                @if ($b->customer_notes)
                    <flux:callout icon="chat-bubble-left-ellipsis" :heading="'Client note: '.$b->customer_notes" />
                @endif
                @if ($b->answers)
                    <dl class="space-y-2 rounded-lg bg-zinc-50 p-3 text-sm dark:bg-white/5">
                        @foreach ($b->answers as $a)
                            <div><dt class="text-zinc-500">{{ $a['question'] ?? '' }}</dt><dd>{{ $a['answer'] ?? '' }}</dd></div>
                        @endforeach
                    </dl>
                @endif
                @if ($b->series)
                    <flux:text class="text-sm"><flux:icon.arrow-path variant="micro" class="inline" /> Part of a repeat booking.</flux:text>
                @endif
                @if ($b->photos)
                    <div>
                        <flux:text class="mb-2 text-sm">Photos from {{ $b->customer->name }}</flux:text>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($b->photos as $i => $path)
                                <a href="{{ \App\Support\BookingPhotos::url($b, $i) }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-lg border border-zinc-200 hover:opacity-90 dark:border-zinc-700">
                                    <img src="{{ \App\Support\BookingPhotos::url($b, $i) }}" alt="Photo {{ $i + 1 }} from {{ $b->customer->name }}" loading="lazy" class="size-24 object-cover" />
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
                {{-- The client's record: notes and photos, added to from here. --}}
                @php($photos = $b->customer->photos ?? [])
                <div class="space-y-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:heading>Client record</flux:heading>
                    @if ($b->customer->notes)
                        <p class="max-h-40 overflow-y-auto whitespace-pre-line text-sm">{{ $b->customer->notes }}</p>
                    @endif
                    <form wire:submit="addClientNote" class="flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <flux:input wire:model="clientNote" size="sm" maxlength="500" placeholder="Add a note, e.g. #2 on the sides" aria-label="Add a note to the client's record" />
                        </div>
                        <flux:button size="sm" type="submit">Add note</flux:button>
                    </form>
                    <flux:error name="clientNote" />

                    @if ($photos)
                        <div class="flex flex-wrap gap-2">
                            @foreach (array_slice($photos, 0, 6) as $i => $photo)
                                <a href="{{ $b->customer->photoUrl($i) }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-lg border border-zinc-200 hover:opacity-90 dark:border-zinc-700" title="{{ $photo['note'] ?? '' }}">
                                    <img src="{{ $b->customer->photoUrl($i) }}" alt="{{ $photo['note'] ?? 'Client photo' }}" loading="lazy" class="size-16 object-cover" />
                                </a>
                            @endforeach
                            @if (count($photos) > 6)
                                <a href="{{ route('dashboard.customers.show', $b->customer) }}" wire:navigate class="flex size-16 items-center justify-center rounded-lg border border-zinc-200 text-xs text-zinc-500 dark:border-zinc-700">+{{ count($photos) - 6 }}</a>
                            @endif
                        </div>
                    @endif
                    @if (count($photos) < Customer::MAX_PHOTOS)
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="min-w-0 flex-1">
                                <flux:input wire:model="clientPhotoNote" size="sm" maxlength="120" :placeholder="'Photo caption (optional, e.g. '.$b->serviceSummary().')'" aria-label="Caption for the photo" />
                            </div>
                            <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-zinc-200 px-3 py-1.5 text-sm hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800">
                                <flux:icon.camera variant="micro" />
                                <span wire:loading.remove wire:target="clientPhotos">Add photo</span><span wire:loading wire:target="clientPhotos">Uploading…</span>
                                <input type="file" wire:model="clientPhotos" accept="image/*" capture="environment" multiple class="sr-only" />
                            </label>
                        </div>
                        <flux:error name="clientPhotos" />
                        <flux:error name="clientPhotos.*" />
                    @endif
                </div>
                @if ($b->internal_notes)
                    <p class="whitespace-pre-line text-sm text-zinc-500">{{ $b->internal_notes }}</p>
                @endif

                {{-- "Save card only": charge a fee to the card the client saved. Never automatic. --}}
                @if ($b->hasCard() && ($this->chargeableFees || $b->fees->isNotEmpty()))
                    <div class="space-y-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                        <div class="flex items-center gap-2">
                            <flux:icon.credit-card class="size-5 text-zinc-500" />
                            <flux:heading>Fees · {{ $b->cardLabel() }}</flux:heading>
                        </div>
                        @foreach ($b->fees as $fee)
                            <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                                <span>
                                    {{ $fee->label() }} · {{ $fee->formattedAmount() }}
                                    <flux:badge size="sm" :color="['succeeded' => 'green', 'refunded' => 'zinc', 'failed' => 'red'][$fee->status] ?? 'zinc'">{{ ['succeeded' => 'Charged', 'refunded' => 'Refunded', 'failed' => 'Not charged'][$fee->status] ?? $fee->status }}</flux:badge>
                                    <span class="text-zinc-500">{{ $fee->created_at->setTimezone($this->shop->timezone)->format('j M, H:i') }}</span>
                                </span>
                                @if ($fee->status === 'succeeded' && auth()->user()->canManageShop($this->shop))
                                    <flux:button size="xs" variant="ghost" wire:click="refundFee({{ $fee->id }})" wire:confirm="Refund the {{ $fee->formattedAmount() }} {{ strtolower($fee->label()) }} to {{ $b->customer->name }}?">Refund</flux:button>
                                @endif
                            </div>
                            @if ($fee->status === 'failed' && $fee->failure)
                                <flux:text class="text-xs">{{ $fee->failure }}</flux:text>
                            @endif
                        @endforeach
                        @if ($this->chargeableFees)
                            <div class="flex flex-wrap gap-2">
                                @foreach ($this->chargeableFees as $type => $amount)
                                    <flux:button size="sm" variant="primary" icon="credit-card" wire:click="chargeFee('{{ $type }}')"
                                        wire:confirm="Charge {{ $b->customer->name }} a {{ $this->shop->formatMoney($amount) }} {{ strtolower(\App\Models\BookingFee::TYPES[$type]) }} to their {{ $b->cardLabel() }}? They'll get an email receipt.">
                                        Charge {{ $this->shop->formatMoney($amount) }} {{ strtolower(\App\Models\BookingFee::TYPES[$type]) }}
                                    </flux:button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                {{-- Taking payment in the shop --}}
                @if ($b->isPaid())
                    <div class="flex items-center justify-between gap-2 rounded-lg border border-green-200 bg-green-50 p-3 text-sm dark:border-green-900 dark:bg-green-950/30">
                        <span><flux:icon.check-circle variant="micro" class="inline text-green-600" /> Paid {{ $this->shop->formatMoney((int) $b->paid_amount) }} by {{ strtolower($this::PAY_METHODS[$b->paid_method] ?? 'other') }}, {{ $b->paid_at->setTimezone($this->shop->timezone)->format('j M H:i') }}</span>
                        <flux:button size="xs" variant="ghost" wire:click="undoPayment" wire:confirm="Remove this payment record?">Undo</flux:button>
                    </div>
                @elseif ($b->status !== BookingStatus::Cancelled && $b->starts_at->lt(now()->addDay()))
                    <form wire:submit="takePayment" class="space-y-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                        <flux:heading>Take payment</flux:heading>
                        <div class="grid grid-cols-3 gap-2">
                            <flux:input wire:model="payAmount" type="number" step="0.01" min="0" label="Amount" />
                            <flux:input wire:model="payTip" type="number" step="0.01" min="0" label="Tip" placeholder="0" />
                            <flux:select wire:model="payMethod" label="Paid by">
                                @foreach ($this::PAY_METHODS as $key => $label)
                                    <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                        <flux:button size="sm" type="submit" variant="primary" icon="banknotes">Record payment{{ $b->isActive() ? ' & complete' : '' }}</flux:button>
                    </form>
                @endif

                @if ($b->isActive())
                    <div class="flex flex-wrap gap-2">
                        <flux:button size="sm" variant="primary" icon="check" wire:click="setStatus('completed')">Complete</flux:button>
                        <flux:button size="sm" icon="user-minus" wire:click="setStatus('no_show')">No-show</flux:button>
                        <flux:button size="sm" variant="danger" icon="x-mark" wire:click="setStatus('cancelled')" wire:confirm="Cancel this booking? The client will be emailed{{ $b->deposit_paid_at ? ' and their deposit refunded' : '' }}.">Cancel</flux:button>
                        @if ($b->series)
                            <flux:button size="sm" variant="danger" icon="arrow-path" wire:click="cancelSeries" wire:confirm="Cancel this and every later booking in the repeat? The client will be emailed.">Cancel this and later repeats</flux:button>
                        @endif
                    </div>

                    <form wire:submit="reschedule" class="space-y-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                        <flux:heading>Move booking</flux:heading>
                        <div class="grid grid-cols-3 gap-2">
                            <flux:input type="date" wire:model="rsDate" />
                            <flux:input type="time" step="300" wire:model="rsTime" />
                            <flux:select wire:model="rsStaffId">
                                @foreach ($this->staff as $member)
                                    <flux:select.option :value="$member->id">{{ $member->name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                        <flux:error name="rsTime" />
                        <flux:error name="rsStaffId" />
                        <flux:button size="sm" type="submit">Move</flux:button>
                    </form>
                @elseif ($b->status !== BookingStatus::Cancelled)
                    <flux:button size="sm" wire:click="setStatus('confirmed')">Undo – mark as confirmed</flux:button>
                @endif

                <div class="flex justify-between">
                    <flux:link :href="route('dashboard.customers.show', $b->customer)" wire:navigate>Client history →</flux:link>
                    <flux:modal.close><flux:button variant="ghost" size="sm">Close</flux:button></flux:modal.close>
                </div>
            </div>
        @endif
    </flux:modal>

    {{-- Fill a gap --}}
    <flux:modal name="fill-gap" class="w-full max-w-lg">
        <form wire:submit="sendGap" class="space-y-5">
            <div>
                <flux:heading size="lg">Fill a gap</flux:heading>
                <flux:text class="mt-1">Email a free time to clients who are due a visit. The first to book gets it.</flux:text>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <flux:select wire:model.live="gapStaffId" label="With">
                    @foreach ($this->staff as $member)
                        <flux:select.option :value="$member->id">{{ $member->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input type="date" wire:model.live="gapDate" label="Day" :min="now($this->shop->timezone)->format('Y-m-d')" />
            </div>
            <div>
                <flux:label>Free time</flux:label>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    @forelse ($this->gapTimes as $t)
                        <button type="button" wire:click="$set('gapTime', '{{ $t }}')" wire:key="gt-{{ $t }}" class="rounded-md border px-2.5 py-1 text-sm tabular-nums {{ $gapTime === $t ? 'border-violet-600 bg-violet-600 text-white' : 'border-zinc-200 hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800' }}">{{ $t }}</button>
                    @empty
                        <flux:text class="text-sm">No free times that day.</flux:text>
                    @endforelse
                </div>
                <flux:error name="gapTime" />
            </div>
            <flux:input wire:model="gapOffer" label="Add an offer (optional)" maxlength="160" placeholder="e.g. £5 off if you book today" />
            @php($count = $this->gapRecipients->count())
            <flux:callout :icon="$count ? 'users' : 'information-circle'" variant="secondary">
                <flux:callout.text>
                    @if ($count)
                        Goes to {{ $count }} {{ Str::plural('client', $count) }} whose last visit was {{ $this->shop->rebook_reminder_weeks ?: \App\Services\GapFiller::DEFAULT_WEEKS }}+ weeks ago and who haven't booked again. Clients get one of these a week at most, and can turn them off.
                    @else
                        No clients are due a visit right now: no one whose last visit was {{ $this->shop->rebook_reminder_weeks ?: \App\Services\GapFiller::DEFAULT_WEEKS }}+ weeks ago, hasn't booked again and hasn't had an offer this week.
                    @endif
                </flux:callout.text>
            </flux:callout>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="paper-airplane" :disabled="! $count">Send</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
