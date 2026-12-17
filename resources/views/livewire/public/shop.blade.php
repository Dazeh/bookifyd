<?php

use App\Enums\BookingStatus;
use App\Exceptions\SlotUnavailableException;
use App\Models\Service;
use App\Models\Shop;
use App\Models\Staff;
use App\Models\WorkingHour;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Support\MainSite;
use App\Support\ShopSite;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('components.layouts.shop')] class extends Component {
    use WithFileUploads;

    public Shop $shop;

    public string $step = 'services';

    /** Chosen service. Shown in the address bar as /book/{its-name}, so a refresh or a shared link keeps it. */
    public ?int $serviceId = null;

    /** Extras (add-ons) the client chose to add to the service. */
    public array $extraIds = [];

    /** null = not chosen yet, 0 = "anyone available". */
    public ?int $staffId = null;

    public ?string $date = null;

    public ?string $time = null;

    public int $weekOffset = 0;

    /** The full month calendar, instead of the week strip. */
    public bool $showMonth = false;

    public int $monthOffset = 0;

    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public string $notes = '';
    public bool $textReminder = true;

    /** Photos the client is adding (if the shop allows them): kept in $photos, chosen through $newPhotos. */
    public array $photos = [];
    public array $newPhotos = [];

    /** Links in emails can pick the person ("book with Jo again") and the day (a waitlist alert). Used once. */
    public ?int $preferredStaffId = null;
    public ?string $preferredDate = null;
    /** With a date: a time picked on a service page ("14:30"), so they land on their details. */
    public ?string $preferredTime = null;

    /** Answers to the shop's booking questions, by the question's position. */
    public array $answers = [];

    /** Joined the waitlist for the chosen day. */
    public bool $joinedWaitlist = false;

    /** A gift voucher code being typed, and the voucher applied once it checks out (see applyVoucher()). */
    public string $voucherCode = '';

    #[Locked]
    public ?int $voucherId = null;

    /** Showing the owner's unpublished draft (the website builder's preview). */
    #[Locked]
    public bool $preview = false;

    /**
     * The visit waiting to be counted: ['source' => ..., 'kinds' => ['view', ...]]. It's counted by
     * countVisit() once someone in the browser scrolls, taps, clicks, moves the mouse or presses a key.
     * Bots, link checkers (email scanners, Instagram's) and automated browsers load the page and leave
     * without doing any of that, so they aren't counted.
     */
    #[Locked]
    public ?array $pendingVisit = null;

    /** Still opening the page: anything to count waits for countVisit(). */
    private bool $opening = false;

    public function mount(Shop $shop, ?string $serviceSlug = null): void
    {
        // The builder's preview link is signed; "t" (cache-buster) and "y" (scroll position) are added after signing.
        $this->preview = request()->query('preview') === 'draft' && request()->hasValidSignatureWhileIgnoring(['t', 'y']);

        $canPreview = $this->preview || Auth::user()?->canAccessShop($shop);
        abort_unless($shop->is_published || $canPreview, 404);

        // Subscription lapsed: visitors get a holding page (the team can still see the site).
        if ($shop->is_published && ! $shop->isSubscribed() && ! $canPreview) {
            throw new HttpResponseException(response()->view('shop-site.unavailable', ['shop' => $shop], 503));
        }

        $this->shop = $shop;
        $this->opening = true;

        $analytics = app(\App\Services\SiteAnalytics::class);
        if (! $this->preview && $analytics->looksLikeBrowser(request())) {
            // Where they came from is only known now (the later request comes from this page).
            $this->pendingVisit = ['source' => $analytics->source(request()), 'kinds' => ['view']];
        }

        if ($user = Auth::user()) {
            $this->name = $user->name;
            $this->email = $user->email;
            $this->phone = (string) $user->phone;
        }

        $this->preferredStaffId = ctype_digit((string) request()->query('staff')) ? (int) request()->query('staff') : null;
        $this->preferredDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) request()->query('date')) ? request()->query('date') : null;
        $this->preferredTime = $this->preferredDate && preg_match('/^\d{2}:\d{2}$/', (string) request()->query('time')) ? request()->query('time') : null;

        // /book/skin-fade, or an older ?service=12 link. A link to a renamed or removed service just opens the menu.
        $this->serviceId = $serviceSlug !== null
            ? $shop->serviceForSlug($serviceSlug)?->id
            : (ctype_digit((string) request()->query('service')) ? (int) request()->query('service') : null);

        if ($this->serviceId && $this->service) {
            $this->selectService($this->serviceId);
        } else {
            $this->serviceId = null;
        }

        $this->opening = false;
    }

    /** Sent by the browser once the visitor first does something on the page: counts the visit. */
    #[\Livewire\Attributes\Renderless]
    public function countVisit(): void
    {
        if ($visit = $this->pendingVisit) {
            $this->pendingVisit = null;
            foreach ($visit['kinds'] as $kind) {
                app(\App\Services\SiteAnalytics::class)->record($this->shop, $kind, source: $visit['source']);
            }
        }
    }

    /** Keep the address bar in step: /book/skin-fade while booking a service, / on the menu. */
    private function syncAddress(bool $onService): void
    {
        if ($this->preview) {
            return;   // the builder's preview has its own signed address
        }

        $path = $onService && $this->service ? $this->shop->servicePath($this->service) : (parse_url($this->shop->bookingUrl(), PHP_URL_PATH) ?: '/');
        $this->js('if (location.pathname !== '.\Illuminate\Support\Js::from($path).') history.replaceState(history.state, "", '.\Illuminate\Support\Js::from($path).' + location.hash)');
    }

    public function rendering($view): void
    {
        // A service's own link (/book/skin-fade) gets its own title, description and canonical address.
        $service = $this->serviceId ? $this->service : null;

        $view->layoutData(['shop' => $this->shop, 'site' => $this->site, 'preview' => $this->preview, 'service' => $service, 'indexed' => ! $this->shop->is_demo])
            ->title($service ? $service->name.' – '.$this->shop->name : $this->site->pageTitle());
    }

    #[Computed]
    public function site(): ShopSite
    {
        return $this->shop->site(draft: $this->preview);
    }

    /** The builder's preview asks for this after a text change, to redraw without a full reload. */
    #[\Livewire\Attributes\On('preview-refresh')]
    public function refreshPreview(): void
    {
        if ($this->preview) {
            $this->shop->refresh();
            unset($this->site, $this->team);
        }
    }

    /** Bookable team members shown on the shop's website. */
    #[Computed]
    public function team()
    {
        return $this->shop->staff()->bookable()->get();
    }

    #[Computed]
    public function categories()
    {
        $services = $this->shop->services()->active()->bookableAlone()->whereHas('staff', fn ($q) => $q->bookable())->get();

        return $services->groupBy(fn (Service $s) => $s->service_category_id ?? 0)
            ->map(fn ($items, $catId) => [
                'name' => $catId ? $this->shop->serviceCategories->firstWhere('id', $catId)?->name : 'Services',
                'sort' => $catId ? $this->shop->serviceCategories->firstWhere('id', $catId)?->sort_order : PHP_INT_MAX,
                'services' => $items,
            ])
            ->sortBy('sort')
            ->values();
    }

    #[Computed]
    public function service(): ?Service
    {
        return $this->serviceId
            ? $this->shop->services()->active()->bookableAlone()->find($this->serviceId)
            : null;
    }

    /** Extras the shop suggests with the chosen service (someone on the team must offer both). */
    #[Computed]
    public function extraOptions()
    {
        if (! $this->service) {
            return collect();
        }

        $availability = app(AvailabilityService::class);

        return $this->service->addOns()->active()->with('shop')->get()
            ->filter(fn (Service $extra) => $availability->eligibleStaff($this->shop, $this->service, extras: [$extra])->isNotEmpty())
            ->values();
    }

    /** The extras the client ticked. */
    #[Computed]
    public function extras()
    {
        return $this->extraOptions->whereIn('id', $this->extraIds)->values();
    }

    /** Price of the service and extras, in minor units. */
    #[Computed]
    public function total(): int
    {
        return ($this->service?->price ?? 0) + $this->extras->sum('price');
    }

    #[Computed]
    public function totalMinutes(): int
    {
        return ($this->service?->duration_minutes ?? 0) + $this->extras->sum('duration_minutes');
    }

    #[Computed]
    public function staffOptions()
    {
        return $this->service
            ? app(AvailabilityService::class)->eligibleStaff($this->shop, $this->service, extras: $this->extras)
            : collect();
    }

    #[Computed]
    public function selectedStaff(): ?Staff
    {
        return $this->staffId ? $this->staffOptions->firstWhere('id', $this->staffId) : null;
    }

    /** The month(s) the shown days fall in, shown once above the strip, e.g. "December 2026" or "Dec – Jan 2027". */
    #[Computed]
    public function stripMonth(): string
    {
        $days = $this->days;
        $first = CarbonImmutable::parse($days[0]['date'] ?? 'today');
        $last = CarbonImmutable::parse($days[count($days) - 1]['date'] ?? 'today');

        return $first->format('M Y') === $last->format('M Y') ? $first->format('F Y') : $first->format('M').' – '.$last->format('M Y');
    }

    #[Computed]
    public function days(): array
    {
        $today = CarbonImmutable::now($this->shop->timezone)->startOfDay();
        $start = $today->addDays($this->weekOffset * 7);
        $last = $today->addDays($this->shop->max_advance_days);

        $dates = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $start->addDays($i);
            if ($d->lte($last)) {
                $dates[] = $d;
            }
        }

        return $this->dayInfo($dates);
    }

    /** Each date's free times, how busy it looks, and whether it's full (and so open for the waitlist). */
    private function dayInfo(array $dates): array
    {
        $service = app(AvailabilityService::class);
        $free = $this->service
            ? $service->freeTimesByDay($this->shop, $this->service, $dates, $this->selectedStaff, $this->extras)
            : [];

        // Days someone works but every time is taken: "Full", and open for the waitlist.
        $people = $this->selectedStaff ? collect([$this->selectedStaff]) : $this->staffOptions;

        return collect($dates)->map(fn ($d) => [
            'date' => $d->format('Y-m-d'),
            'dow' => $d->format('D'),
            'day' => $d->format('j'),
            'month' => $d->format('M'),
            'available' => $available = ($free[$d->format('Y-m-d')] ?? 0) > 0,
            'free' => $free[$d->format('Y-m-d')] ?? 0,
            'heat' => AvailabilityService::heat($free[$d->format('Y-m-d')] ?? 0),   // lots / some / few
            'full' => ! $available && $people->isNotEmpty()
                && collect($service->workingWindows($this->shop, $people, $d))->flatten(1)->isNotEmpty(),
        ])->all();
    }

    /** The month calendar: its days (from today to the furthest bookable day), and blanks before the 1st. */
    #[Computed]
    public function month(): array
    {
        $today = CarbonImmutable::now($this->shop->timezone)->startOfDay();
        $first = $today->startOfMonth()->addMonths($this->monthOffset);
        $last = $today->addDays($this->shop->max_advance_days);

        $bookable = [];
        for ($d = $first; $d->month === $first->month; $d = $d->addDay()) {
            if ($d->gte($today) && $d->lte($last)) {
                $bookable[] = $d;
            }
        }
        $info = collect($this->dayInfo($bookable))->keyBy('date');

        $days = [];
        for ($d = $first; $d->month === $first->month; $d = $d->addDay()) {
            $days[] = $info[$d->format('Y-m-d')] ?? ['date' => $d->format('Y-m-d'), 'day' => $d->format('j'), 'available' => false, 'full' => false, 'heat' => null, 'free' => 0];
        }

        return [
            'label' => $first->format('F Y'),
            'blanks' => $first->dayOfWeekIso - 1,
            'days' => $days,
            'canBack' => $this->monthOffset > 0,
            'canForward' => $first->addMonth()->lte($last),
        ];
    }

    public function openMonth(): void
    {
        // Open on the month the week strip is showing.
        $today = CarbonImmutable::now($this->shop->timezone)->startOfDay();
        $shown = $today->addDays($this->weekOffset * 7);
        $this->monthOffset = ($shown->year - $today->year) * 12 + $shown->month - $today->month;
        $this->showMonth = true;
        unset($this->month);
    }

    public function changeMonth(int $delta): void
    {
        $this->monthOffset = max(0, $this->monthOffset + $delta);
        unset($this->month);
    }

    /** A day picked on the month calendar: back to the week strip, on that day's week. */
    public function pickDay(string $date): void
    {
        $today = CarbonImmutable::now($this->shop->timezone)->startOfDay();
        $day = CarbonImmutable::parse($date, $this->shop->timezone)->startOfDay();
        abort_unless($day->gte($today) && $day->lte($today->addDays($this->shop->max_advance_days)), 404);

        $this->weekOffset = intdiv((int) $today->diffInDays($day), 7);
        $this->showMonth = false;
        unset($this->days);
        $this->selectDate($day->format('Y-m-d'));
    }

    #[Computed]
    public function canGoForward(): bool
    {
        return ($this->weekOffset + 1) * 7 <= $this->shop->max_advance_days;
    }

    #[Computed]
    public function timeSlots(): array
    {
        if (! $this->service || ! $this->date) {
            return [];
        }

        $times = array_keys(app(AvailabilityService::class)->slots($this->shop, $this->service, $this->date, $this->selectedStaff, extras: $this->extras));

        $groups = ['Morning' => [], 'Afternoon' => [], 'Evening' => []];
        foreach ($times as $t) {
            $hour = (int) substr($t, 0, 2);
            $groups[$hour < 12 ? 'Morning' : ($hour < 17 ? 'Afternoon' : 'Evening')][] = $t;
        }

        return array_filter($groups);
    }

    #[Computed]
    public function deposit(): int
    {
        if (! $this->service) {
            return 0;
        }

        // Shops can ask only clients who've missed appointments before: that depends on who's booking.
        if ($this->shop->deposit_no_show_threshold > 0) {
            $customer = $this->shop->customerByEmail($this->email);
            $deposit = $this->shop->asksDepositFrom($customer) ? $this->shop->depositForPrice($this->total) : 0;
        } else {
            $deposit = $this->shop->depositForPrice($this->total);
        }

        // A gift voucher pays first: only what it doesn't cover needs a deposit.
        return max(0, $deposit - $this->voucherCredit);
    }

    /** "Save card only" shops: whether this client saves a card to book (nothing is taken). */
    #[Computed]
    public function cardRequired(): bool
    {
        if (! $this->service || ! $this->shop->takesCards()) {
            return false;
        }

        return $this->shop->deposit_no_show_threshold > 0
            ? $this->shop->asksDepositFrom($this->shop->customerByEmail($this->email))
            : true;
    }

    /** The applied gift voucher, while it can still be used. */
    #[Computed]
    public function voucher(): ?\App\Models\GiftVoucher
    {
        $voucher = $this->voucherId ? \App\Models\GiftVoucher::where('shop_id', $this->shop->id)->find($this->voucherId) : null;

        return $voucher?->isUsable() ? $voucher : null;
    }

    /** How much of this booking the applied voucher pays. */
    #[Computed]
    public function voucherCredit(): int
    {
        return $this->voucher && $this->service ? min($this->voucher->balance, $this->total) : 0;
    }

    public function applyVoucher(): void
    {
        abort_unless(\App\Services\GiftVouchers::redeemableOnline($this->shop), 404);
        $this->resetErrorBag('voucherCode');

        $key = 'voucher-check:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('voucherCode', 'Too many tries. Please wait a few minutes.');

            return;
        }
        RateLimiter::hit($key, 600);

        $voucher = \App\Models\GiftVoucher::findForShop($this->shop, $this->voucherCode);
        if (! $voucher) {
            $this->addError('voucherCode', 'That code isn\'t right. Check it against your voucher.');

            return;
        }
        if ($problem = $voucher->problem()) {
            $this->addError('voucherCode', $problem);

            return;
        }

        RateLimiter::clear($key);
        $this->voucherId = $voucher->id;
        $this->voucherCode = '';
        unset($this->voucher, $this->voucherCredit, $this->deposit, $this->cardRequired);
    }

    public function removeVoucher(): void
    {
        $this->voucherId = null;
        unset($this->voucher, $this->voucherCredit, $this->deposit, $this->cardRequired);
    }

    /** The deposit can depend on who's booking (see deposit()). */
    public function updatedEmail(): void
    {
        unset($this->questions);
        unset($this->deposit, $this->cardRequired);
    }

    /** The waitlist can be joined for this day: it's full (not closed), and the shop has waitlists on. */
    #[Computed]
    public function canJoinWaitlist(): bool
    {
        return $this->shop->waitlist_enabled && ! $this->preview && $this->date
            && (collect($this->days)->firstWhere('date', $this->date)['full'] ?? false);
    }

    public function joinWaitlist(\App\Services\Waitlist $waitlist): void
    {
        abort_unless($this->service && $this->canJoinWaitlist, 422);

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);

        $key = 'waitlist:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('email', 'Too many attempts. Please try again later.');

            return;
        }
        RateLimiter::hit($key, 3600);

        $waitlist->join($this->shop, $this->service, $this->selectedStaff, $this->date, $this->name, $this->email, $this->phone, Auth::user());
        $this->joinedWaitlist = true;
    }

    #[Computed]
    public function openingHours()
    {
        return $this->shop->openingHours->groupBy('day_of_week');
    }

    /** The shop asks clients to log in before booking (not in the builder's preview). */
    #[Computed]
    public function mustLogIn(): bool
    {
        return $this->shop->require_login && ! Auth::check() && ! $this->preview;
    }

    /** Website visitor numbers for Insights (not in the builder's preview; see SiteAnalytics). */
    private function track(string $kind): void
    {
        if ($this->opening) {
            if ($this->pendingVisit) {
                $this->pendingVisit['kinds'][] = $kind;
            }
        } elseif (! $this->preview) {
            app(\App\Services\SiteAnalytics::class)->record($this->shop, $kind);
        }
    }

    public function selectService(int $id): void
    {
        $this->track('start');

        // Logging in first: they come back to this service afterwards.
        if ($this->mustLogIn) {
            abort_unless($this->shop->services()->active()->bookableAlone()->whereKey($id)->exists(), 404);
            $this->serviceId = $id;
            $this->login();

            return;
        }

        $this->serviceId = $id;
        $this->extraIds = [];
        $this->forgetChoices();

        abort_unless($this->service, 404);

        $this->time = null;
        $this->date = null;
        $this->syncAddress(onService: true);

        // Offer the shop's suggested extras first, if it has any for this service.
        if ($this->extraOptions->isNotEmpty()) {
            $this->step = 'extras';
            $this->scrollToTop();

            return;
        }

        $this->chooseStaffOrTime();
    }

    public function toggleExtra(int $id): void
    {
        abort_unless($this->extraOptions->contains('id', $id), 404);

        $this->extraIds = in_array($id, $this->extraIds, true)
            ? array_values(array_diff($this->extraIds, [$id]))
            : [...$this->extraIds, $id];
        $this->forgetChoices(keepOptions: true);
    }

    public function continueFromExtras(): void
    {
        $this->extraIds = $this->extras->pluck('id')->all();   // drop anything no longer offered
        $this->forgetChoices(keepOptions: true);
        $this->chooseStaffOrTime();
    }

    /** Clear cached results that depend on the service and extras chosen. */
    private function forgetChoices(bool $keepOptions = false): void
    {
        if (! $keepOptions) {
            unset($this->service, $this->extraOptions);
        }
        unset($this->extras, $this->total, $this->totalMinutes, $this->staffOptions, $this->selectedStaff, $this->days, $this->timeSlots, $this->deposit, $this->cardRequired, $this->canJoinWaitlist);
    }

    /** The signed-in client's record with this shop, if they've booked here before. */
    #[Computed]
    public function myCustomer(): ?\App\Models\Customer
    {
        return Auth::check() ? $this->shop->customers()->where('user_id', Auth::id())->first() : null;
    }

    /** "Book your usual": their last visit, if it can be booked the same way again. */
    #[Computed]
    public function usual(): ?\App\Models\Booking
    {
        $last = $this->myCustomer?->bookings()->with('service', 'staff', 'shop')
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed])
            ->where('starts_at', '<', now())->latest('starts_at')->first();

        return $last?->service?->is_active && ! $last->service->is_add_on_only ? $last : null;
    }

    /** Their favourite team member here (set on My bookings), if they still take bookings. */
    #[Computed]
    public function favouriteStaffId(): ?int
    {
        $id = $this->myCustomer?->favourite_staff_id;

        return $id && $this->shop->staff()->bookable()->whereKey($id)->exists() ? $id : null;
    }

    /** The shop's booking questions for this client (some are only for new clients). */
    #[Computed]
    public function questions(): array
    {
        return $this->shop->bookingQuestions($this->shop->customerByEmail($this->email) ?? $this->myCustomer);
    }

    private function chooseStaffOrTime(): void
    {
        // "Book with Jo again": straight to Jo's times, if Jo still does this. A favourite works the same way.
        $preferred = $this->preferredStaffId ?? $this->favouriteStaffId;
        $this->preferredStaffId = null;
        if ($preferred && $this->shop->allow_staff_selection && $this->staffOptions->contains('id', $preferred)) {
            $this->staffId = $preferred;
            unset($this->selectedStaff);
            $this->goToTime();

            return;
        }

        // A link for a particular day (a waitlist alert) without a person: anyone that day.
        if ($this->preferredDate && $this->staffOptions->isNotEmpty()) {
            $this->staffId = $this->staffOptions->count() === 1 ? $this->staffOptions->first()->id : 0;
            unset($this->selectedStaff);
            $this->goToTime();

            return;
        }

        if (! $this->shop->allow_staff_selection || $this->staffOptions->count() === 1) {
            $this->staffId = $this->staffOptions->count() === 1 ? $this->staffOptions->first()->id : 0;
            $this->goToTime();
        } else {
            $this->staffId = null;
            $this->step = 'staff';
            $this->scrollToTop();
        }
    }

    public function selectStaff(int $id): void
    {
        abort_unless($id === 0 || $this->staffOptions->contains('id', $id), 404);

        $this->staffId = $id;
        unset($this->selectedStaff);
        $this->goToTime();
    }

    public function selectDate(string $date): void
    {
        $this->date = CarbonImmutable::parse($date, $this->shop->timezone)->format('Y-m-d');
        $this->time = null;
        $this->joinedWaitlist = false;
        unset($this->canJoinWaitlist);
    }

    public function selectTime(string $time): void
    {
        abort_unless(collect($this->timeSlots)->flatten()->contains($time), 404);

        $this->time = $time;
        $this->step = 'details';
        $this->scrollToTop();
    }

    public function changeWeek(int $delta): void
    {
        $this->weekOffset = max(0, $this->weekOffset + $delta);
        unset($this->days);
        $this->pickFirstAvailableDay();
    }

    public function back(): void
    {
        $beforeStaff = $this->extraOptions->isNotEmpty() ? 'extras' : 'services';

        $this->step = match ($this->step) {
            'details' => 'time',
            'time' => $this->shop->allow_staff_selection && $this->staffOptions->count() > 1 ? 'staff' : $beforeStaff,
            'staff' => $beforeStaff,
            default => 'services',
        };

        $this->syncAddress(onService: $this->step !== 'services');

        // Back on the home page, land on the menu rather than the top of the hero.
        $this->step === 'services'
            ? $this->js("document.getElementById('services')?.scrollIntoView()")
            : $this->scrollToTop();
    }

    public function login(): void
    {
        $service = $this->serviceId ? $this->shop->services()->find($this->serviceId) : null;
        $return = $service ? $this->shop->servicePath($service) : '/#services';
        session()->put('url.intended', $service ? $this->shop->serviceUrl($service) : $this->shop->bookingUrl());   // for the main-site login
        $this->redirect($this->shop->loginUrl($return));
    }

    /** Each pick adds to the photos already chosen, up to the limit. */
    public function updatedNewPhotos(): void
    {
        abort_unless($this->shop->booking_photos, 403);

        $this->validate(
            ['newPhotos.*' => \App\Support\BookingPhotos::rules()],
            ['newPhotos.*.image' => 'Photos must be images (JPG, PNG or WebP).', 'newPhotos.*.mimes' => 'Photos must be images (JPG, PNG or WebP).',
                'newPhotos.*.max' => 'Each photo can be up to '.(\App\Support\BookingPhotos::MAX_SIZE / 1024).' MB.'],
        );

        $this->photos = array_slice(array_merge($this->photos, $this->newPhotos), 0, \App\Support\BookingPhotos::MAX);
        $this->newPhotos = [];
    }

    public function removePhoto(int $index): void
    {
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
    }

    public function book(BookingService $bookings): void
    {
        if ($this->mustLogIn) {
            $this->login();

            return;
        }

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'photos' => ['array', 'max:'.\App\Support\BookingPhotos::MAX],
            'photos.*' => \App\Support\BookingPhotos::rules(),
            ...collect($this->questions)->mapWithKeys(fn ($q, $i) => ["answers.$i" => [$q['required'] ? 'required' : 'nullable', 'string', 'max:500']])->all(),
        ], ['answers.*.required' => 'Please answer this question.'], collect($this->questions)->mapWithKeys(fn ($q, $i) => ["answers.$i" => 'answer'])->all());

        abort_unless($this->service && $this->date && $this->time, 422);
        abort_unless($this->shop->fresh()->isSubscribed(), 503, 'Online booking is temporarily unavailable.');

        $key = 'book:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('time', 'Too many booking attempts. Please try again later.');

            return;
        }
        RateLimiter::hit($key, 3600);

        try {
            $booking = $bookings->book(
                shop: $this->shop,
                service: $this->service,
                staff: $this->selectedStaff,
                localStart: CarbonImmutable::parse($this->date.' '.$this->time, $this->shop->timezone),
                customerData: ['name' => $this->name, 'email' => $this->email, 'phone' => $this->phone],
                user: Auth::user(),
                notes: $this->notes ?: null,
                extras: $this->extras,
                textReminder: $this->textReminder || ! \App\Support\TextMessages::onFor($this->shop),
                photos: $this->shop->booking_photos ? $this->photos : [],
                voucher: $this->voucherId && \App\Services\GiftVouchers::enabled() ? \App\Models\GiftVoucher::where('shop_id', $this->shop->id)->find($this->voucherId) : null,
                answers: collect($this->questions)->map(fn ($q, $i) => ['question' => $q['question'], 'answer' => trim((string) ($this->answers[$i] ?? ''))])
                    ->filter(fn ($a) => $a['answer'] !== '')->values()->all(),
            );
        } catch (\App\Exceptions\ClientBlockedException $e) {
            $this->addError('email', $e->getMessage().($this->shop->phone ? ' Call '.$this->shop->phone.'.' : ''));

            return;
        } catch (SlotUnavailableException $e) {
            $this->time = null;
            $this->step = 'time';
            unset($this->timeSlots, $this->days);
            $this->addError('time', $e->getMessage());

            return;
        }

        $this->track('book');

        if (Auth::check() && ! Auth::user()->phone) {
            Auth::user()->update(['phone' => $this->phone]);
        }

        if ($booking->status === BookingStatus::PendingPayment) {
            $this->redirect(MainSite::route('booking.pay', $booking));

            return;
        }

        // The confirmation is on this shop's own website.
        $this->redirect($booking->manageUrl(), navigate: true);
    }

    private function scrollToTop(): void
    {
        $this->js('window.scrollTo({ top: 0 })');
    }

    private function goToTime(): void
    {
        $this->step = 'time';
        $this->scrollToTop();
        $this->weekOffset = 0;
        unset($this->days, $this->timeSlots);
        $this->pickFirstAvailableDay();
    }

    private function pickFirstAvailableDay(): void
    {
        // A link for a particular day (a waitlist alert): open that day's week, on that day.
        if ($wanted = $this->preferredDate) {
            $this->preferredDate = null;
            $today = CarbonImmutable::now($this->shop->timezone)->startOfDay();
            $day = CarbonImmutable::parse($wanted, $this->shop->timezone)->startOfDay();
            if ($day->gte($today) && $day->lte($today->addDays($this->shop->max_advance_days))) {
                $this->weekOffset = intdiv((int) $today->diffInDays($day), 7);
                unset($this->days);
                $this->date = $wanted;
                $this->time = null;
                $this->joinedWaitlist = false;
                unset($this->timeSlots, $this->canJoinWaitlist);

                // And a time, if it's still free: straight on to their details.
                if (($time = $this->preferredTime) && collect($this->timeSlots)->flatten()->contains($time)) {
                    $this->time = $time;
                    $this->step = 'details';
                }
                $this->preferredTime = null;

                return;
            }
        }

        $this->date = collect($this->days)->firstWhere('available', true)['date'] ?? ($this->days[0]['date'] ?? null);
        $this->time = null;
        $this->joinedWaitlist = false;
        unset($this->timeSlots, $this->canJoinWaitlist);
    }
}; ?>

{{-- Count the visit on the first sign of a person, never for a browser a program is driving (navigator.webdriver). --}}
<div @if ($pendingVisit) x-data x-init="if (! navigator.webdriver) {
        const events = ['scroll', 'wheel', 'pointerdown', 'pointermove', 'touchstart', 'keydown'];
        const count = () => { events.forEach((e) => window.removeEventListener(e, count, true)); $wire.countVisit(); };
        events.forEach((e) => window.addEventListener(e, count, { capture: true, passive: true }));
    }" @endif>
    @if ($step === 'services')
        @if (! $preview && ($usual = $this->usual))
            <div class="border-b border-(--site-border) bg-(--site-alt)">
                <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                    <span>Welcome back, {{ $this->myCustomer->firstName() }}. Your usual: <strong>{{ $usual->service->name }}</strong>{{ str_contains($usual->bookAgainUrl(), 'staff=') ? ' with '.$usual->staff->name : '' }}</span>
                    <a href="{{ $usual->bookAgainUrl() }}" class="rounded-(--site-radius) bg-(--btn) px-4 py-2 font-semibold text-(--btn-fg) hover:opacity-90">Book your usual</a>
                </div>
            </div>
        @endif
        {{-- The owner's sections, in the order they arranged them in the website builder. --}}
        @foreach ($this->site->visibleSections() as $section)
            @continue(! $this->site->hasContent($section))
            {{-- The wrapper carries the section's background choice; in the builder's preview it also makes the section clickable. --}}
            <div class="site-section" style="{{ $this->site->sectionStyle($section) }}" wire:key="section-{{ $section['id'] }}"
                @if ($preview) data-site-section="{{ $section['id'] }}" data-site-label="{{ ShopSite::SECTIONS[$section['type']]['label'] }}" @endif>
                @include('shop-site.sections.'.$section['type'], [
                    'section' => $section,
                    'site' => $this->site,
                    'anchor' => ShopSite::anchor($section),
                    'categories' => $this->categories,
                    'team' => $this->team,
                    'openingHours' => $this->openingHours,
                ])
            </div>
        @endforeach
    @else
        {{-- Booking steps. Colours come from the template (see ShopSite::cssVariables), so they suit light and dark templates alike. --}}
        <section class="border-b border-(--site-border) bg-(--site-alt)">
            <div class="mx-auto max-w-6xl px-4 py-6">
                <h1 class="site-heading text-2xl font-bold">Book an appointment</h1>
            </div>
        </section>

        <div class="mx-auto grid max-w-6xl gap-6 px-4 py-8 lg:grid-cols-[1fr_340px]">
            <div class="rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-5 sm:p-6">
                {{-- Progress --}}
                <div class="mb-6 flex items-center gap-3">
                    <flux:button size="sm" variant="ghost" icon="arrow-left" wire:click="back">Back</flux:button>
                    <ol class="flex flex-wrap items-center gap-2 text-sm text-(--site-muted)">
                        @foreach (['services' => 'Service', 'extras' => 'Extras', 'staff' => 'Professional', 'time' => 'Time', 'details' => 'Confirm'] as $key => $label)
                            @continue($key === 'extras' && $this->extraOptions->isEmpty())
                            @continue($key === 'staff' && (! $shop->allow_staff_selection || $this->staffOptions->count() < 2))
                            <li @class(['font-semibold text-(--site-text)' => $step === $key])>{{ $label }}</li>
                            @if ($key !== 'details') <li aria-hidden="true">›</li> @endif
                        @endforeach
                    </ol>
                </div>

                {{-- Step 1b: suggested extras --}}
                @if ($step === 'extras')
                    <h2 class="site-heading text-xl font-semibold">Add to your appointment</h2>
                    <p class="mb-4 mt-1 text-sm text-(--site-muted)">Popular with {{ $this->service->name }}. Tick any you'd like, or skip.</p>
                    <div class="space-y-3">
                        @foreach ($this->extraOptions as $extra)
                            @php($chosen = in_array($extra->id, $extraIds, true))
                            <button type="button" wire:key="extra-{{ $extra->id }}" wire:click="toggleExtra({{ $extra->id }})" aria-pressed="{{ $chosen ? 'true' : 'false' }}"
                                @class([
                                    'flex w-full items-center gap-4 rounded-(--site-radius) border p-4 text-left transition',
                                    'border-(--brand) bg-(--site-bg) ring-1 ring-(--brand)' => $chosen,
                                    'border-(--site-border) bg-(--site-bg) hover:border-(--brand)' => ! $chosen,
                                ])>
                                <span @class([
                                    'flex size-6 shrink-0 items-center justify-center rounded-md border',
                                    'border-(--brand) bg-(--brand) text-(--brand-fg)' => $chosen,
                                    'border-(--site-border)' => ! $chosen,
                                ])>
                                    @if ($chosen) <flux:icon.check variant="micro" /> @endif
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-medium">{{ $extra->name }}</span>
                                    @if ($extra->description) <span class="block text-sm text-(--site-muted)">{{ $extra->description }}</span> @endif
                                    <span class="block text-sm text-(--site-muted)">+{{ $extra->formattedDuration() }}</span>
                                </span>
                                <span class="font-semibold">{{ $extra->formattedExtraPrice() }}</span>
                            </button>
                        @endforeach
                    </div>
                    <div class="mt-6 flex flex-wrap items-center justify-end gap-3">
                        @if (empty($extraIds))
                            <button type="button" wire:click="continueFromExtras" class="rounded-(--site-radius) bg-(--btn) px-5 py-2.5 text-sm font-semibold text-(--btn-fg) transition hover:opacity-90">No thanks, continue</button>
                        @else
                            <button type="button" wire:click="continueFromExtras" class="rounded-(--site-radius) bg-(--btn) px-5 py-2.5 text-sm font-semibold text-(--btn-fg) transition hover:opacity-90">
                                Continue · {{ $shop->formatMoney($this->total) }}
                            </button>
                        @endif
                    </div>
                @endif

                {{-- Step 2: staff --}}
                @if ($step === 'staff')
                    <h2 class="site-heading mb-4 text-xl font-semibold">Choose a professional</h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <button type="button" wire:click="selectStaff(0)" class="flex items-center gap-3 rounded-(--site-radius) border border-(--site-border) bg-(--site-bg) p-4 text-left transition hover:border-(--brand)">
                            <div class="flex size-12 items-center justify-center rounded-full bg-(--brand) text-(--brand-fg)"><flux:icon.sparkles class="size-6" /></div>
                            <div>
                                <div class="font-medium">Anyone available</div>
                                <div class="text-sm text-(--site-muted)">Most availability</div>
                            </div>
                        </button>
                        @foreach ($this->staffOptions->sortByDesc(fn ($m) => $m->id === $this->favouriteStaffId) as $member)
                            <button type="button" wire:click="selectStaff({{ $member->id }})" wire:key="staff-{{ $member->id }}" class="flex items-center gap-3 rounded-(--site-radius) border border-(--site-border) bg-(--site-bg) p-4 text-left transition hover:border-(--brand)">
                                @if ($member->avatarUrl())
                                    <img src="{{ $member->avatarUrl() }}" alt="" class="size-12 rounded-full object-cover" />
                                @else
                                    <div class="flex size-12 items-center justify-center rounded-full text-sm font-semibold text-white" style="background: {{ $member->color }}">{{ $member->initials() }}</div>
                                @endif
                                <div>
                                    <div class="font-medium">{{ $member->name }} @if ($member->id === $this->favouriteStaffId)<span class="ml-1 inline-flex items-center gap-0.5 text-xs font-normal text-(--site-muted)"><flux:icon.heart variant="micro" class="text-(--brand)" /> Your favourite</span>@endif</div>
                                    @if ($member->title) <div class="text-sm text-(--site-muted)">{{ $member->title }}</div> @endif
                                </div>
                            </button>
                        @endforeach
                    </div>
                @endif

                {{-- Step 3: date & time --}}
                @if ($step === 'time')
                    <div class="mb-4 flex flex-wrap items-end justify-between gap-x-4 gap-y-1">
                        <h2 class="site-heading text-xl font-semibold">Select a date and time</h2>
                        <div class="-mr-2 flex items-center gap-1">
                            @if ($showMonth)
                                <span class="mr-1 text-sm font-medium text-(--site-muted)">{{ $this->month['label'] }}</span>
                                <flux:button size="sm" variant="ghost" icon="chevron-left" wire:click="changeMonth(-1)" :disabled="! $this->month['canBack']" aria-label="Previous month" />
                                <flux:button size="sm" variant="ghost" icon="chevron-right" wire:click="changeMonth(1)" :disabled="! $this->month['canForward']" aria-label="Next month" />
                                <flux:button size="sm" variant="ghost" icon="view-columns" wire:click="$set('showMonth', false)">Week</flux:button>
                            @else
                                <span class="mr-1 text-sm font-medium text-(--site-muted)">{{ $this->stripMonth }}</span>
                                <flux:button size="sm" variant="ghost" icon="chevron-left" wire:click="changeWeek(-1)" :disabled="$weekOffset === 0" aria-label="Previous week" />
                                <flux:button size="sm" variant="ghost" icon="chevron-right" wire:click="changeWeek(1)" :disabled="! $this->canGoForward" aria-label="Next week" />
                                <flux:button size="sm" variant="ghost" icon="calendar-days" wire:click="openMonth">Month</flux:button>
                            @endif
                        </div>
                    </div>

                    @if ($showMonth)
                        {{-- The whole month: pick any day, then back to that week's times. --}}
                        <div class="mb-6" wire:loading.class="opacity-50" wire:target="changeMonth,openMonth">
                            <div class="mb-1 grid grid-cols-7 gap-1 text-center text-[11px] font-medium uppercase tracking-wide text-(--site-muted) sm:gap-2 sm:text-xs" aria-hidden="true">
                                @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dow)
                                    <span>{{ $dow }}</span>
                                @endforeach
                            </div>
                            <div class="grid grid-cols-7 gap-1 sm:gap-2">
                                @for ($i = 0; $i < $this->month['blanks']; $i++)
                                    <span></span>
                                @endfor
                                @foreach ($this->month['days'] as $day)
                                    @php($pickable = $day['available'] || ($day['full'] && $shop->waitlist_enabled))
                                    <button type="button" wire:key="month-{{ $day['date'] }}" wire:click="pickDay('{{ $day['date'] }}')" @disabled(! $pickable)
                                        aria-label="{{ \Carbon\CarbonImmutable::parse($day['date'])->format('l j F') }}{{ ! $day['available'] && $pickable ? ', fully booked' : '' }}{{ $day['heat'] === 'few' ? ', only a few times left' : '' }}"
                                        @class([
                                            'flex aspect-square min-w-0 flex-col items-center justify-center gap-1 rounded-(--site-radius) border text-sm font-semibold transition sm:aspect-auto sm:py-2.5',
                                            'border-(--brand) bg-(--brand) text-(--brand-fg)' => $date === $day['date'],
                                            'border-(--site-border) bg-(--site-bg) hover:border-(--brand)' => $date !== $day['date'] && $day['available'],
                                            'border-dashed border-(--site-border) text-(--site-muted) hover:border-(--brand)' => $date !== $day['date'] && ! $day['available'] && $pickable,
                                            'cursor-not-allowed border-transparent text-(--site-muted) opacity-40' => ! $pickable,
                                        ])>
                                        <span @class(['line-through' => ! $pickable])>{{ $day['day'] }}</span>
                                        <span class="flex h-1.5 items-center">
                                            @if ($day['heat'])
                                                <span @class([
                                                    'h-1.5 w-4 rounded-full',
                                                    'bg-emerald-500' => $day['heat'] === 'lots',
                                                    'bg-amber-400' => $day['heat'] === 'some',
                                                    'bg-red-500' => $day['heat'] === 'few',
                                                ])></span>
                                            @elseif (! $day['available'] && $pickable)
                                                <span class="text-[10px] font-normal leading-none">Full</span>
                                            @endif
                                        </span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @else
                    <div class="mb-6 grid grid-cols-7 gap-1 sm:gap-2">
                        @foreach ($this->days as $day)
                            {{-- A full day can still be picked, to join its waitlist. --}}
                            @php($pickable = $day['available'] || ($day['full'] && $shop->waitlist_enabled))
                            <button type="button" wire:key="day-{{ $day['date'] }}" wire:click="selectDate('{{ $day['date'] }}')" @disabled(! $pickable)
                                aria-label="{{ \Carbon\CarbonImmutable::parse($day['date'])->format('l j F') }}{{ ! $day['available'] && $pickable ? ', fully booked' : '' }}{{ $day['heat'] === 'few' ? ', only a few times left' : '' }}"
                                @class([
                                    'flex min-w-0 flex-col items-center rounded-(--site-radius) border px-0.5 py-2 transition sm:py-2.5',
                                    'border-(--brand) bg-(--brand) text-(--brand-fg)' => $date === $day['date'],
                                    'border-(--site-border) bg-(--site-bg) hover:border-(--brand)' => $date !== $day['date'] && $day['available'],
                                    'border-dashed border-(--site-border) text-(--site-muted) hover:border-(--brand)' => $date !== $day['date'] && ! $day['available'] && $pickable,
                                    'cursor-not-allowed border-transparent text-(--site-muted) opacity-40' => ! $pickable,
                                ])>
                                <span class="text-[11px] font-medium uppercase tracking-wide opacity-75 sm:text-xs">{{ $day['dow'] }}</span>
                                <span @class(['text-lg font-semibold leading-tight sm:text-xl', 'line-through' => ! $pickable])>{{ $day['day'] }}</span>
                                <span class="flex h-4 items-center text-[10px] leading-4 sm:text-xs">
                                    @if (! $day['available'] && $pickable)
                                        Full
                                    @elseif ($day['heat'])
                                        {{-- How busy the day is: green plenty, amber filling up, red only a few left. --}}
                                        <span @class([
                                            'h-1.5 w-5 rounded-full ring-1 sm:w-6',
                                            'ring-white/70' => $date === $day['date'],
                                            'ring-transparent' => $date !== $day['date'],
                                            'bg-emerald-500' => $day['heat'] === 'lots',
                                            'bg-amber-400' => $day['heat'] === 'some',
                                            'bg-red-500' => $day['heat'] === 'few',
                                        ]) title="{{ ['lots' => 'Lots of times free', 'some' => 'Filling up', 'few' => 'Only a few times left'][$day['heat']] }}"></span>
                                    @endif
                                </span>
                            </button>
                        @endforeach
                    </div>

                    @endif

                    @if (collect($showMonth ? $this->month['days'] : $this->days)->contains(fn ($d) => $d['heat']))
                        <div class="-mt-4 mb-6 flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-xs text-(--site-muted)" aria-hidden="true">
                            <span class="inline-flex items-center gap-1.5"><span class="h-1.5 w-4 rounded-full bg-emerald-500"></span> Lots free</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-1.5 w-4 rounded-full bg-amber-400"></span> Filling up</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-1.5 w-4 rounded-full bg-red-500"></span> Few left</span>
                        </div>
                    @endif

                    <flux:error name="time" class="mb-4" />

                    <div wire:loading.class="opacity-50" wire:target="selectDate,changeWeek">
                        @forelse ($this->timeSlots as $period => $times)
                            <div class="mb-5">
                                <h3 class="mb-2 text-sm font-medium text-(--site-muted)">{{ $period }}</h3>
                                <div class="grid grid-cols-3 gap-2 sm:grid-cols-5">
                                    @foreach ($times as $t)
                                        <button type="button" wire:key="t-{{ $t }}" wire:click="selectTime('{{ $t }}')"
                                            class="rounded-(--site-radius) border border-(--site-border) bg-(--site-bg) py-2 text-sm font-medium transition hover:border-(--brand) hover:bg-(--brand) hover:text-(--brand-fg)">
                                            {{ $t }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            @if ($this->canJoinWaitlist)
                                @include('partials.waitlist-form')
                            @else
                                <div class="rounded-(--site-radius) border border-dashed border-(--site-border) p-8 text-center text-(--site-muted)">
                                    No availability on this day. Try another date{{ $staffId ? ' or choose "Anyone available"' : '' }}.
                                </div>
                            @endif
                        @endforelse
                    </div>
                @endif

                {{-- Step 4: details --}}
                @if ($step === 'details')
                    <h2 class="site-heading mb-4 text-xl font-semibold">Your details</h2>

                    @if (! $this->mustLogIn && Auth::guest())
                        <flux:callout icon="user" class="mb-6">
                            <flux:callout.text>
                                Have an account? <flux:link wire:click="login" class="cursor-pointer">Log in</flux:link> to manage all your bookings in one place. Otherwise just fill in your details.
                            </flux:callout.text>
                        </flux:callout>
                    @endif

                    <form wire:submit="book" class="space-y-5">
                        <flux:input wire:model="name" label="Full name" autocomplete="name" required />
                        <div class="grid gap-5 sm:grid-cols-2">
                            <flux:input wire:model.blur="email" type="email" label="Email" autocomplete="email" required />
                            <flux:input wire:model="phone" type="tel" label="Mobile number" autocomplete="tel" required />
                        </div>
                        @if (\App\Support\TextMessages::onFor($shop))
                            <flux:checkbox wire:model="textReminder" label="Text me a reminder the day before" />
                        @endif
                        <flux:textarea wire:model="notes" :label="'Notes for your '.$shop->staffNoun().' (optional)'" rows="3" :placeholder="match ($shop->business_type) { 'nail_salon' => 'e.g. almond shape, nude colour, short length', 'barber' => 'e.g. skin fade, keep length on top', default => 'e.g. anything we should know' }" />
                        @foreach ($this->questions as $i => $q)
                            <flux:input wire:model="answers.{{ $i }}" wire:key="q-{{ $i }}-{{ md5($q['question']) }}" :label="$q['question'].($q['required'] ? '' : ' (optional)')" maxlength="500" :required="$q['required']" />
                        @endforeach
                        @if ($shop->booking_photos)
                            @include('partials.booking-photos-field')
                        @endif

                        @if ($this->voucher)
                            <div class="flex items-center justify-between gap-3 rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) px-4 py-3 text-sm">
                                <span class="flex items-center gap-2"><flux:icon.gift class="size-5 text-(--btn)" /> Gift voucher {{ $this->voucher->displayCode() }}: <strong>{{ $shop->formatMoney($this->voucherCredit) }}</strong> off</span>
                                <button type="button" wire:click="removeVoucher" class="text-(--site-muted) underline hover:text-(--site-text)">Remove</button>
                            </div>
                        @elseif (\App\Services\GiftVouchers::redeemableOnline($shop))
                            <div x-data="{ open: @js($errors->has('voucherCode')) }">
                                <button type="button" x-show="! open" x-on:click="open = true; $nextTick(() => $refs.code.focus())" class="flex items-center gap-2 text-sm font-medium underline underline-offset-2">
                                    <flux:icon.gift class="size-4" /> Have a gift voucher?
                                </button>
                                <div x-show="open" x-cloak>
                                    <div class="flex items-end gap-2">
                                        <flux:input wire:model="voucherCode" x-ref="code" label="Gift voucher code" placeholder="e.g. 7KQ2-M9XD-HP4R" class="flex-1" autocomplete="off"
                                            x-on:keydown.enter.prevent="$wire.applyVoucher()" />
                                        <button type="button" wire:click="applyVoucher" class="rounded-(--site-radius) border border-(--site-border) px-4 py-2 text-sm font-semibold hover:border-(--btn)">Use</button>
                                    </div>
                                    <flux:error name="voucherCode" class="mt-1" />
                                </div>
                            </div>
                        @endif

                        <p class="text-sm text-(--site-muted)">
                            Free cancellation up to {{ $shop->cancellation_notice_hours }} hours before your appointment.
                            @if ($this->deposit > 0)
                                A deposit of <strong class="text-(--site-text)">{{ $shop->formatMoney($this->deposit) }}</strong> is taken now to secure your booking and deducted from your bill.
                            @elseif ($this->cardRequired)
                                {{ \App\Services\BookingFees::policySentence($shop) }} By continuing you agree {{ $shop->name }} may charge these fees to your card.
                            @endif
                        </p>

                        <button type="submit" class="w-full rounded-(--site-radius) bg-(--btn) px-4 py-3 text-sm font-semibold text-(--btn-fg) transition hover:opacity-90 disabled:opacity-60" wire:loading.attr="disabled" wire:target="book">
                            <span wire:loading.remove wire:target="book">{{ $this->deposit > 0 ? 'Continue to pay '.$shop->formatMoney($this->deposit).' deposit' : ($this->cardRequired ? 'Continue to save your card' : 'Confirm booking') }}</span>
                            <span wire:loading wire:target="book">Booking…</span>
                        </button>
                        <p class="text-center text-xs text-(--site-muted)">
                By booking you agree to {{ config('app.name') }}'s <a href="{{ \App\Support\MainSite::route('terms') }}" target="_blank" class="underline hover:text-(--site-text)">terms</a>
                and <a href="{{ \App\Support\MainSite::route('privacy') }}" target="_blank" class="underline hover:text-(--site-text)">privacy policy</a>.
            </p>
                    </form>
                @endif
            </div>

            <aside class="space-y-4">
                @if ($this->service)
                    <div class="rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-5 lg:sticky lg:top-[calc(var(--site-header-h)+1rem)]">
                        <h3 class="site-heading font-semibold">Your booking</h3>
                        <dl class="mt-4 space-y-3 text-sm">
                            <div class="flex justify-between gap-4">
                                <dt>{{ $this->service->name }}<span class="block text-(--site-muted)">{{ $this->service->formattedDuration() }}</span></dt>
                                <dd class="font-medium">{{ $this->service->formattedPrice() }}</dd>
                            </div>
                            @foreach ($this->extras as $extra)
                                <div class="flex justify-between gap-4" wire:key="sum-extra-{{ $extra->id }}">
                                    <dt>{{ $extra->name }}<span class="block text-(--site-muted)">{{ $extra->formattedDuration() }}</span></dt>
                                    <dd class="font-medium">{{ $extra->formattedPrice() }}</dd>
                                </div>
                            @endforeach
                            @if ($this->extras->isNotEmpty())
                                <div class="flex justify-between gap-4 border-t border-(--site-border) pt-3">
                                    <dt>Total<span class="block text-(--site-muted)">{{ trim((intdiv($this->totalMinutes, 60) ? intdiv($this->totalMinutes, 60).'h ' : '').($this->totalMinutes % 60 ? ($this->totalMinutes % 60).'min' : '')) }}</span></dt>
                                    @php($tbc = $this->service->price_tbc || $this->extras->contains('price_tbc', true))
                                    <dd class="font-semibold">{{ $tbc && ! $this->total ? 'Price TBC' : ($this->service->price_from || $this->extras->contains('price_from', true) ? 'from ' : '').$shop->formatMoney($this->total).($tbc ? ' + TBC' : '') }}</dd>
                                </div>
                            @endif
                            @if ($staffId !== null)
                                <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">With</dt><dd>{{ $this->selectedStaff?->name ?? 'Anyone available' }}</dd></div>
                            @endif
                            @if ($date && $time)
                                <div class="flex justify-between gap-4"><dt class="text-(--site-muted)">When</dt><dd>{{ \Carbon\Carbon::parse($date)->format('D j M') }}, {{ $time }}</dd></div>
                            @endif
                            @if ($this->voucherCredit > 0)
                                <div class="flex justify-between gap-4 border-t border-(--site-border) pt-3"><dt>Gift voucher</dt><dd class="font-semibold">−{{ $shop->formatMoney($this->voucherCredit) }}</dd></div>
                            @endif
                            @if ($this->deposit > 0)
                                <div class="flex justify-between gap-4 border-t border-(--site-border) pt-3"><dt>Deposit due now</dt><dd class="font-semibold">{{ $shop->formatMoney($this->deposit) }}</dd></div>
                            @endif
                            @if ($this->deposit > 0 || $this->voucherCredit > 0)
                                <div class="flex justify-between gap-4 text-(--site-muted)"><dt>Pay in shop</dt><dd>{{ $shop->formatMoney(max(0, $this->total - $this->voucherCredit - $this->deposit)) }}</dd></div>
                            @endif
                        </dl>
                    </div>
                @endif

                <div class="rounded-(--site-radius) border border-(--site-border) bg-(--site-surface) p-5 text-sm">
                    <h3 class="site-heading font-semibold">{{ $shop->name }}</h3>
                    @if ($shop->fullAddress())
                        <p class="mt-2 text-(--site-muted)">{{ $shop->fullAddress() }}</p>
                    @endif
                    @if ($shop->phone)
                        <a href="tel:{{ $shop->phone }}" class="mt-2 block hover:underline">{{ $shop->phone }}</a>
                    @endif
                </div>
            </aside>
        </div>
    @endif
</div>
