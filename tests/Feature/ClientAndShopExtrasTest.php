<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\DepositType;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\Package;
use App\Models\Staff;
use App\Models\User;
use App\Notifications\BookingMoved;
use App\Notifications\DailySchedule;
use App\Notifications\HappyBirthday;
use App\Notifications\TimeAvailable;
use App\Services\BookingService;
use App\Services\GapFiller;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Clients moving bookings, favourites, repeats, tips, gaps, packages, photos, questions, blocking, daily and birthday emails, payments, the shop app. */
class ClientAndShopExtrasTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop();
        Notification::fake();
    }

    private function book(string $when, string $email = 'pat@example.com', ?Staff $staff = null, string $source = 'online'): Booking
    {
        return app(BookingService::class)->book(
            $this->shop, $this->haircut, $staff ?? $this->barber,
            CarbonImmutable::parse($when, 'Europe/London'),
            ['name' => 'Pat Client', 'email' => $email, 'phone' => '07700 900000'],
            source: $source,
        );
    }

    private function client(string $email = 'pat@example.com'): User
    {
        return User::factory()->create(['email' => $email, 'name' => 'Pat Client']);
    }

    public function test_clients_move_their_own_booking_to_a_free_time(): void
    {
        $user = $this->client();
        $booking = $this->book('2027-01-07 10:00');
        $booking->customer->update(['user_id' => $user->id]);
        $this->book('2027-01-08 11:00', 'other@example.com');   // taken

        // Guests and other people can't.
        Volt::test('public.booking', ['booking' => $booking])->assertDontSee('Change time');
        Volt::test('public.booking', ['booking' => $booking])->call('startMove')->assertForbidden();

        $this->actingAs($user);
        $page = Volt::test('public.booking', ['booking' => $booking])->assertSee('Change time')
            ->call('startMove')->assertSet('moving', true)
            ->call('pickMoveDate', '2027-01-08');
        $this->assertNotContains('11:00', $page->instance()->moveTimes, 'Times others have are not offered.');

        $this->assertContains('14:30', $page->instance()->moveTimes);
        Volt::test('public.booking', ['booking' => $booking])->call('startMove')->call('pickMoveDate', '2027-01-08')
            ->set('moveTime', '11:00')->call('move')->assertStatus(422);
        $page->set('moveTime', '14:30')->call('move')->assertHasNoErrors()->assertSee('Moved to Friday 8 January at 14:30');

        $this->assertSame('2027-01-08 14:30', $booking->fresh()->localStart()->format('Y-m-d H:i'));
        Notification::assertSentTo($booking->customer, BookingMoved::class);
        Notification::assertSentOnDemand(BookingMoved::class, fn ($n) => $n->forShop);

        // Inside the cancellation window it's too late, as for cancelling.
        $this->travelTo(CarbonImmutable::parse('2027-01-08 08:00', 'Europe/London'));
        $this->assertFalse($booking->fresh()->canBeMovedBy($user));
    }

    public function test_book_again_goes_to_the_same_service_and_person_and_the_usual_shows(): void
    {
        $user = $this->client();
        $booking = $this->book('2027-01-05 10:00');
        $booking->customer->update(['user_id' => $user->id]);
        $this->travelTo(CarbonImmutable::parse('2027-01-20 09:00', 'Europe/London'));

        $this->assertStringContainsString('/haircut?staff='.$this->barber->id, $booking->bookAgainUrl());
        Volt::test('public.booking', ['booking' => $booking])->assertSee('Book Haircut with Jo again');

        $this->actingAs($user);
        Volt::test('public.shop', ['shop' => $this->shop])->assertSee('Your usual')->assertSee('Book your usual');
        Volt::test('public.shop-bookings', ['shop' => $this->shop])->assertSee('Book this again');
    }

    public function test_a_favourite_team_member_is_picked_when_booking(): void
    {
        $sam = Staff::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Sam']);
        $this->haircut->staff()->attach($sam);
        $user = $this->client();
        $this->book('2027-01-05 10:00')->customer->update(['user_id' => $user->id]);
        $this->actingAs($user);

        Volt::test('public.shop', ['shop' => $this->shop])->call('selectService', $this->haircut->id)->assertSet('step', 'staff');

        Volt::test('public.shop-bookings', ['shop' => $this->shop])
            ->set('favouriteStaffId', $sam->id)->call('saveFavourite')->assertSee('Sam is now your favourite');
        $this->assertSame($sam->id, Customer::sole()->favourite_staff_id);

        Volt::test('public.shop', ['shop' => $this->shop])->call('selectService', $this->haircut->id)
            ->assertSet('step', 'time')->assertSet('staffId', $sam->id);

        // Only someone at this shop.
        $elsewhere = Staff::factory()->create();
        Volt::test('public.shop-bookings', ['shop' => $this->shop])->set('favouriteStaffId', $elsewhere->id)->call('saveFavourite')->assertStatus(422);
    }

    public function test_repeat_bookings_skip_clashes_and_cancel_together(): void
    {
        $this->book('2027-01-19 10:00', 'busy@example.com');   // the third week is taken
        $this->actingAs($this->owner);

        $page = Volt::test('dashboard.calendar')->set('date', '2027-01-05')->call('openNew')
            ->set('newServiceId', $this->haircut->id)->set('newStaffId', $this->barber->id)->set('newTime', '10:00')
            ->set('newName', 'Regular Ray')->set('repeatWeeks', 1)->set('repeatTimes', 4)
            ->call('createBooking')->assertHasNoErrors();

        $series = Booking::where('series', '!=', null)->orderBy('starts_at')->get();
        $this->assertSame(['2027-01-05', '2027-01-12', '2027-01-26'], $series->map(fn ($b) => $b->localStart()->format('Y-m-d'))->all());
        $this->assertCount(1, $series->pluck('series')->unique());

        $page->call('select', $series[1]->id)->call('cancelSeries');
        $this->assertSame([BookingStatus::Confirmed, BookingStatus::Cancelled, BookingStatus::Cancelled], $series->map(fn ($b) => $b->fresh()->status)->all());
    }

    public function test_tips_are_offered_after_the_visit_and_recorded_once(): void
    {
        $booking = $this->book('2027-01-05 10:00');
        $this->assertFalse($booking->canBeTipped(), 'Off by default.');

        $this->shop->forceFill(['tips_enabled' => true, 'stripe_account_id' => 'acct_1', 'stripe_charges_enabled' => true])->save();
        $this->assertFalse($booking->fresh()->canBeTipped(), 'Not before the visit.');

        $this->travelTo(CarbonImmutable::parse('2027-01-05 12:00', 'Europe/London'));
        $booking = $booking->fresh();
        $this->assertTrue($booking->canBeTipped());
        Volt::test('public.booking', ['booking' => $booking])->assertSee('Leave Jo a tip?')->assertSee('tip(200)', false)->assertSee('tip(300)', false)->assertSee('tip(400)', false);

        // Only the amounts offered, or one typed in.
        Volt::test('public.booking', ['booking' => $booking])->call('tip', 777)->assertStatus(422);

        app(BookingService::class)->recordOnlineTip($booking, 300, 'pi_1');
        app(BookingService::class)->recordOnlineTip($booking, 300, 'pi_1');
        $this->assertSame(300, $booking->fresh()->online_tip);
        $this->assertSame(300, $booking->fresh()->tip_amount);
        $this->assertFalse($booking->fresh()->canBeTipped());
        Volt::test('public.booking', ['booking' => $booking->fresh()])->assertSee('Thank you for your £3 tip');
    }

    public function test_fill_a_gap_emails_clients_who_are_due(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'Europe/London'));
        $due = $this->book('2026-12-01 11:00', 'due@example.com');
        $this->book('2026-12-01 12:00', 'booked@example.com');
        $this->book('2026-12-01 13:00', 'blocked@example.com');
        $this->book('2026-12-01 14:00', 'optout@example.com');
        $this->travelTo(CarbonImmutable::parse('2026-12-30 10:00', 'Europe/London'));
        $this->book('2026-12-31 10:00', 'recent@example.com');   // visited recently
        $this->travelTo(CarbonImmutable::parse('2027-01-05 08:00', 'Europe/London'));
        $this->book('2027-01-09 10:00', 'booked@example.com');   // already booked again
        Customer::where('email', 'blocked@example.com')->update(['blocked_at' => now()]);
        Customer::where('email', 'optout@example.com')->update(['emails_opt_out_at' => now()]);

        $this->assertSame(['due@example.com'], app(GapFiller::class)->recipients($this->shop)->pluck('email')->all());

        $this->actingAs($this->owner);
        Volt::test('dashboard.calendar')->call('openGap')
            ->set('gapTime', '07:00')->call('sendGap')->assertHasErrors('gapTime')
            ->set('gapTime', '15:00')->set('gapOffer', '£5 off today')->call('sendGap')->assertHasNoErrors();

        Notification::assertSentTo($due->customer, TimeAvailable::class, fn ($n) => $n->offer === '£5 off today' && $n->localStart->format('H:i') === '15:00');
        $mail = (new TimeAvailable($this->shop, $this->barber, CarbonImmutable::parse('2027-01-05 15:00', 'Europe/London')))->toMail($due->customer);
        $this->assertStringContainsString('staff='.$this->barber->id, $mail->actionUrl);
        $this->assertStringContainsString('date=2027-01-05', $mail->actionUrl);

        // One a week at most.
        $this->assertCount(0, app(GapFiller::class)->recipients($this->shop));
    }

    public function test_packages_pay_for_bookings_and_come_back_on_cancelling(): void
    {
        $this->shop->update(['deposit_type' => DepositType::Fixed, 'deposit_value' => 500]);
        $first = $this->book('2027-01-05 10:00');
        $customer = $first->customer;
        $package = $this->shop->packages()->create(['service_id' => $this->haircut->id, 'name' => '3 haircuts', 'sessions' => 3, 'price' => 5000, 'valid_months' => 6]);
        $this->assertSame(1000, $package->savingAmount());

        $this->actingAs($this->owner);
        Volt::test('dashboard.customer', ['customer' => $customer])->set('packageId', $package->id)->set('packageMethod', 'cash')->call('sellPackage')->assertHasNoErrors();
        $sold = CustomerPackage::sole();
        $this->assertSame(3, $sold->remaining());
        $this->assertSame('2027-07-05', $sold->expires_at->format('Y-m-d'));

        // Booked online: the package pays, so there's no deposit to take.
        $booking = $this->book('2027-01-12 10:00');
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame(0, $booking->deposit_amount);
        $this->assertSame(2000, $booking->package_amount);
        $this->assertSame(0, $booking->balanceDue());
        $this->assertSame(2, $sold->fresh()->remaining());

        app(BookingService::class)->cancel($booking, 'customer');
        $this->assertSame(3, $sold->fresh()->remaining());
        $this->assertSame(0, $booking->fresh()->package_amount);

        // Used up, or expired: paid for as usual.
        $sold->update(['used' => 3]);
        $this->assertNull($customer->packageFor($this->haircut));
        $sold->update(['used' => 0, 'expires_at' => now()->subDay()]);
        $this->assertNull($customer->packageFor($this->haircut));

        // Managed on the Services page.
        Volt::test('dashboard.packages')->assertSee('3 haircuts')->call('toggle', $package->id);
        $this->assertFalse($package->fresh()->is_active);
    }

    public function test_client_photos_are_private_to_the_team(): void
    {
        Storage::fake('local');
        $customer = $this->book('2027-01-05 10:00')->customer;
        $this->actingAs($this->owner);

        $this->assertSame(1, $customer->addPhotos([UploadedFile::fake()->image('cut.jpg')], '#2 on the sides'));
        Volt::test('dashboard.customer', ['customer' => $customer->fresh()])->assertSee('#2 on the sides');
        Volt::test('dashboard.customer', ['customer' => $customer->fresh()])
            ->set('newPhotos', [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])->assertHasErrors('newPhotos.0');

        $photo = $customer->fresh()->photos[0];
        Storage::disk('local')->assertExists($photo['path']);
        $this->get($customer->photoUrl(0))->assertOk();

        $this->actingAs(User::factory()->create())->get($customer->photoUrl(0))->assertRedirect();   // not on the team: off to set up a shop
        auth()->logout();
        $this->get($customer->photoUrl(0))->assertRedirect(route('login'));

        $this->actingAs($this->owner);
        Volt::test('dashboard.customer', ['customer' => $customer])->call('removePhoto', 0);
        Storage::disk('local')->assertMissing($photo['path']);
    }

    public function test_notes_and_photos_are_added_to_the_client_from_the_calendar(): void
    {
        Storage::fake('local');
        $booking = $this->book('2027-01-05 10:00');
        $booking->customer->update(['notes' => 'Likes it short.']);
        $this->actingAs($this->owner);

        $page = Volt::test('dashboard.calendar')->call('select', $booking->id)->assertSee('Likes it short.')
            ->call('addClientNote')->assertHasErrors('clientNote')
            ->set('clientNote', '#2 on the sides')->call('addClientNote')->assertHasNoErrors()
            ->set('clientPhotos', [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])->assertHasErrors('clientPhotos.0');
        $booking->customer->fresh()->addPhotos([UploadedFile::fake()->image('fade.jpg')], $booking->serviceSummary());
        $page = Volt::test('dashboard.calendar')->call('select', $booking->id);

        $customer = $booking->customer->fresh();
        $this->assertSame("Likes it short.\n5 Jan 2027, {$this->owner->name}: #2 on the sides", $customer->notes, 'Added to the end, dated, keeping what was there.');
        $this->assertCount(1, $customer->photos);
        $this->assertSame('Haircut', $customer->photos[0]['note'], 'Captioned with the service when no caption is given.');
        Storage::disk('local')->assertExists($customer->photos[0]['path']);
        $page->assertSee($customer->photoUrl(0), false);

        // Long notes keep the newest lines.
        $customer->update(['notes' => str_repeat('x', 1990)]);
        $customer->appendNote('newest');
        $this->assertStringEndsWith(': newest', $customer->fresh()->notes);
        $this->assertSame(2000, mb_strlen($customer->fresh()->notes));
    }

    public function test_booking_questions_are_asked_and_answered(): void
    {
        $this->shop->update(['booking_questions' => [
            ['question' => 'Any allergies?', 'required' => true, 'new_only' => false],
            ['question' => 'How did you hear about us?', 'required' => false, 'new_only' => true],
        ]]);

        $page = Volt::test('public.shop', ['shop' => $this->shop])->call('selectService', $this->haircut->id)
            ->call('selectDate', '2027-01-06')->call('selectTime', '10:00')
            ->assertSee('Any allergies?')->assertSee('How did you hear about us? (optional)')
            ->set('name', 'Pat')->set('email', 'pat@example.com')->set('phone', '07700 900000')
            ->call('book')->assertHasErrors('answers.0')
            ->set('answers.0', 'Nuts')->call('book')->assertHasNoErrors();

        $this->assertSame([['question' => 'Any allergies?', 'answer' => 'Nuts']], Booking::sole()->answers);

        // Coming back: the new-client question isn't asked again.
        $this->assertSame(['Any allergies?'], collect($this->shop->bookingQuestions(Customer::sole()))->pluck('question')->all());

        // And they're set up in Settings.
        $this->actingAs($this->owner);
        Volt::test('dashboard.settings')->assertSet('questions.0.question', 'Any allergies?')
            ->call('removeQuestion', 1)->call('addQuestion')->set('questions.1.question', 'Patch test done?')->call('saveRules')->assertHasNoErrors();
        $this->assertSame(['Any allergies?', 'Patch test done?'], collect($this->shop->fresh()->booking_questions)->pluck('question')->all());
    }

    public function test_blocked_clients_cannot_book_online_and_some_always_pay_a_deposit(): void
    {
        $customer = $this->book('2027-01-05 10:00')->customer;
        $this->actingAs($this->owner);
        Volt::test('dashboard.customer', ['customer' => $customer])->set('blocked', true)->set('always_deposit', true)->set('birthday', '1990-03-14')->call('save')->assertHasNoErrors();
        $customer->refresh();
        $this->assertTrue($customer->isBlocked());
        $this->assertSame('14 March', $customer->birthdayLabel());
        auth()->logout();

        Volt::test('public.shop', ['shop' => $this->shop])->call('selectService', $this->haircut->id)
            ->call('selectDate', '2027-01-06')->call('selectTime', '10:00')
            ->set('name', 'Pat')->set('email', 'PAT@example.com')->set('phone', '07700 900000')
            ->call('book')->assertHasErrors('email');
        $this->assertSame(1, Booking::count());

        // The shop can still book them in.
        $this->book('2027-01-06 10:00', source: 'dashboard');
        $this->assertSame(2, Booking::count());

        // Unblocked but "always ask": a deposit even though the shop only asks after no-shows.
        $customer->update(['blocked_at' => null]);
        $this->shop->update(['deposit_type' => DepositType::Fixed, 'deposit_value' => 500, 'deposit_no_show_threshold' => 2]);
        $this->assertTrue($this->shop->asksDepositFrom($customer->fresh()));
        $this->assertFalse($this->shop->asksDepositFrom($this->book('2027-01-07 10:00', 'new@example.com')->customer));
    }

    public function test_team_members_get_their_day_by_email_once(): void
    {
        $this->barber->update(['email' => 'jo@example.com']);
        $off = Staff::factory()->create(['shop_id' => $this->shop->id, 'email' => 'off@example.com', 'daily_email' => false]);
        $this->haircut->staff()->attach($off);
        $this->book('2027-01-05 10:00');
        $this->book('2027-01-05 11:00', 'b@example.com', $off, 'dashboard');

        $this->travelTo(CarbonImmutable::parse('2027-01-05 06:30', 'Europe/London'));
        $this->artisan('staff:send-daily-schedule');   // too early
        Notification::assertSentOnDemandTimes(DailySchedule::class, 0);

        $this->travelTo(CarbonImmutable::parse('2027-01-05 07:15', 'Europe/London'));
        $this->artisan('staff:send-daily-schedule');
        $this->artisan('staff:send-daily-schedule');   // only once

        Notification::assertSentOnDemandTimes(DailySchedule::class, 1);
        Notification::assertSentOnDemand(DailySchedule::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'jo@example.com' && $n->bookings->count() === 1);
    }

    public function test_birthday_messages_go_once_on_the_day(): void
    {
        $customer = $this->book('2027-01-05 10:00')->customer;
        $customer->update(['birthday' => '1990-01-05']);
        $this->book('2027-01-05 11:00', 'other@example.com')->customer->update(['birthday' => '1990-01-06']);

        $this->artisan('clients:send-birthday-messages');
        Notification::assertNotSentTo($customer, HappyBirthday::class);   // off by default, and it's only 8am

        $this->shop->update(['birthday_messages' => true, 'birthday_offer' => '20% off this month']);
        $this->travelTo(CarbonImmutable::parse('2027-01-05 09:30', 'Europe/London'));
        $this->artisan('clients:send-birthday-messages');
        $this->artisan('clients:send-birthday-messages');

        Notification::assertSentToTimes($customer, HappyBirthday::class, 1);
        $this->assertStringContainsString('20% off this month', implode(' ', (new HappyBirthday($this->shop))->toMail($customer)->introLines));
        Notification::assertNotSentTo(Customer::where('email', 'other@example.com')->sole(), HappyBirthday::class);
    }

    public function test_payment_taken_in_the_shop_completes_the_visit(): void
    {
        $booking = $this->book('2027-01-05 10:00');
        $this->actingAs($this->owner);

        Volt::test('dashboard.calendar')->call('select', $booking->id)->assertSet('payAmount', '20.00')
            ->set('payTip', '3')->set('payMethod', 'cash')->call('takePayment')->assertHasNoErrors();

        $booking->refresh();
        $this->assertSame(BookingStatus::Completed, $booking->status);
        $this->assertSame(2000, $booking->paid_amount);
        $this->assertSame(300, $booking->tip_amount);
        $this->assertSame('cash', $booking->paid_method);
    }
}
