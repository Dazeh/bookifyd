<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\EmailLog;
use App\Models\SmsLog;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Sms;
use App\Support\PlatformSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/** Reminder texts through Twilio: off until an admin turns them on, and limited to an allowance a month. */
class TextRemindersTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    /** What Twilio answers: [body, status]. */
    private array $twilio = [['sid' => 'SM1', 'status' => 'queued'], 201];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop(['name' => 'Sharp Fade Barbers', 'is_published' => true, 'phone' => '028 9000 0000']);

        config(['services.twilio' => ['sid' => 'AC123', 'token' => 'twilio-secret', 'from' => 'Bookifyd']]);
        Http::preventStrayRequests();
        Http::fake(['api.twilio.com/*' => fn () => Http::response(...$this->twilio)]);
    }

    private function turnOn(string $mode = 'all', int $allowance = 100): void
    {
        PlatformSettings::set(['platform.sms' => $mode, 'platform.sms_allowance' => $allowance]);
    }

    /** Booked now (Tue 5 Jan, 08:00) for Thursday at $time. */
    private function book(string $time = '10:00', string $phone = '07700 900123', bool $textReminder = true): Booking
    {
        return app(BookingService::class)->book($this->shop, $this->haircut, null, CarbonImmutable::parse("2027-01-07 $time", 'Europe/London'),
            ['name' => 'Pat Client', 'email' => 'pat'.str_replace(':', '', $time).'@example.com', 'phone' => $phone], textReminder: $textReminder);
    }

    /** The day before: Wednesday 11:00, when Thursday's reminders go. */
    private function sendReminders(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-06 11:00', 'Europe/London'));
        $this->artisan('bookings:send-reminders')->assertSuccessful();
    }

    public function test_numbers_sender_names_and_message_length(): void
    {
        $this->assertSame('+447700900123', Sms::mobileNumber('07700 900123'));
        $this->assertSame('+447700900123', Sms::mobileNumber('+44 (0)7700 900123'));
        $this->assertSame('+447700900123', Sms::mobileNumber('0044 7700 900123'));
        $this->assertSame('+353871234567', Sms::mobileNumber('087 123 4567', 'IE'));
        $this->assertSame('+353871234567', Sms::mobileNumber('087 123 4567'));     // an Irish mobile at a UK shop
        $this->assertNull(Sms::mobileNumber('028 9000 0000'));                     // a landline
        $this->assertNull(Sms::mobileNumber('+1 202 555 0100'));                   // abroad: not texted
        $this->assertNull(Sms::mobileNumber(''));

        $this->assertSame('Sharp Fade', Sms::senderName('Sharp Fade Barbers'));
        $this->assertSame('Cafe Coiffe', Sms::senderName('Café Coiffé!'));
        $this->assertNull(Sms::senderName('123 456'));                             // needs a letter

        $this->assertSame(1, Sms::segments(str_repeat('a', 160)));
        $this->assertSame(2, Sms::segments(str_repeat('a', 161)));
        $this->assertSame(2, Sms::segments(str_repeat('a', 150).'{}{}{}'));      // braces take two places
        $this->assertSame(2, Sms::segments(str_repeat('a', 70).'✂'));             // an emoji: 70 a part
    }

    public function test_nothing_is_texted_until_an_admin_turns_texts_on(): void
    {
        $this->book();
        $this->get($this->shop->serviceUrl($this->haircut))->assertDontSee('Text me a reminder');
        $this->sendReminders();

        Http::assertNothingSent();
        $this->assertSame(0, SmsLog::count());
    }

    public function test_a_reminder_text_goes_with_the_email_from_the_shops_name(): void
    {
        $this->turnOn();
        $booking = $this->book();
        $this->sendReminders();

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/Accounts/AC123/Messages.json')
            && $request['To'] === '+447700900123'
            && $request['From'] === 'Sharp Fade'
            && $request['Body'] === "Reminder: Haircut at Sharp Fade Barbers, Thu 7 Jan at 10:00am. Can't make it? Call 028 9000 0000.");

        $log = SmsLog::sole();
        $this->assertSame(['sent', 'SM1', 1, $booking->id], [$log->status, $log->provider_id, $log->segments, $log->booking_id]);
        $this->assertSame(1, EmailLog::where('booking_id', $booking->id)->where('notification', \App\Notifications\BookingReminder::class)->count());
    }

    public function test_only_chosen_shops_text_when_texts_are_on_for_chosen_shops(): void
    {
        $this->turnOn('chosen');
        $this->book('10:00');
        $this->sendReminders();
        Http::assertNothingSent();

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);
        Volt::test('admin.shop', ['shop' => $this->shop])->assertSee('Not turned on for this shop')->call('toggleTexts');
        $this->assertTrue($this->shop->fresh()->sms_allowed);

        Carbon::setTestNow(Carbon::parse('2027-01-05 08:00', 'Europe/London'));
        $this->book('11:00');
        $this->sendReminders();
        Http::assertSentCount(1);
    }

    public function test_no_text_when_the_client_opts_out_booked_recently_or_the_owner_switches_them_off(): void
    {
        $this->turnOn();

        // Unticked on the booking form.
        Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id)->call('selectDate', '2027-01-07')->call('selectTime', '10:00')
            ->assertSee('Text me a reminder the day before')
            ->set('name', 'Pat Client')->set('email', 'pat@example.com')->set('phone', '07700 900123')->set('textReminder', false)
            ->call('book')->assertHasNoErrors();
        $this->assertFalse(Booking::sole()->text_reminder);

        $this->book('11:00', phone: '028 9000 1111');                    // a landline
        Carbon::setTestNow(Carbon::parse('2027-01-06 01:00', 'Europe/London'));
        $this->book('12:00');                                             // booked 10 hours before the reminder
        $this->sendReminders();
        Http::assertNothingSent();

        // The owner turns them off.
        $this->actingAs($this->owner);
        Volt::test('dashboard.settings')->assertSee('Text clients a reminder the day before')
            ->set('sms_reminders', false)->set('sms_sender', 'SharpFade')->call('saveRules')->assertHasNoErrors();
        $this->assertSame([false, 'SharpFade'], [$this->shop->fresh()->sms_reminders, $this->shop->fresh()->sms_sender]);
        Volt::test('dashboard.settings')->set('sms_sender', 'Far too long a name')->call('saveRules')->assertHasErrors('sms_sender');
    }

    public function test_texts_stop_at_the_monthly_allowance(): void
    {
        $this->turnOn('all', allowance: 1);
        $this->book('10:00');
        $this->book('11:00', phone: '07700 900456');
        $this->sendReminders();

        Http::assertSentCount(1);
        $this->assertEqualsCanonicalizing(['sent', 'over_limit'], SmsLog::pluck('status')->all());

        // Next month the allowance starts again.
        $this->assertSame(0, \App\Support\TextMessages::remaining($this->shop));
        Carbon::setTestNow(Carbon::parse('2027-02-01 09:00', 'Europe/London'));
        $this->assertSame(1, \App\Support\TextMessages::remaining($this->shop));
    }

    public function test_a_refused_text_is_logged_and_the_email_still_goes(): void
    {
        $this->twilio = [['code' => 21211, 'message' => "The 'To' number is not a valid phone number."], 400];
        $this->turnOn();
        $booking = $this->book();
        $this->sendReminders();

        $this->assertSame(['failed', "The 'To' number is not a valid phone number."], [SmsLog::sole()->status, SmsLog::sole()->error]);
        $this->assertNotNull($booking->fresh()->reminder_sent_at);
        $this->assertSame(1, EmailLog::where('booking_id', $booking->id)->where('notification', \App\Notifications\BookingReminder::class)->count());
    }

    public function test_twilio_reports_delivery_with_a_signed_request(): void
    {
        URL::forceScheme('https');
        $this->turnOn();
        $this->book();
        $this->sendReminders();
        Http::assertSent(fn (Request $request) => $request['StatusCallback'] === route('twilio.status'));

        $params = ['MessageSid' => 'SM1', 'MessageStatus' => 'delivered'];
        $signature = base64_encode(hash_hmac('sha1', route('twilio.status').'MessageSidSM1MessageStatusdelivered', 'twilio-secret', true));

        $this->post(route('twilio.status'), $params, ['X-Twilio-Signature' => 'forged'])->assertForbidden();
        $this->post(route('twilio.status'), $params, ['X-Twilio-Signature' => $signature])->assertNoContent();
        $this->assertSame('delivered', SmsLog::sole()->status);
    }

    public function test_resending_the_reminder_email_does_not_text_again(): void
    {
        $this->turnOn();
        $this->book();
        $this->sendReminders();
        Http::assertSentCount(1);

        EmailLog::where('notification', \App\Notifications\BookingReminder::class)->sole()->resend();
        Http::assertSentCount(1);
        $this->assertSame(2, EmailLog::where('notification', \App\Notifications\BookingReminder::class)->count());
    }

    public function test_admins_turn_texts_on_and_see_the_volume_and_cost(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        Volt::test('admin.settings')->assertSee('Text message reminders')->assertSee('Twilio')
            ->set('smsMode', 'all')->set('smsAllowance', 75)->set('smsPartCost', '3.5')->call('save')->assertHasNoErrors();
        $this->assertSame(['all', 75], [config('platform.sms'), config('platform.sms_allowance')]);

        $this->book();
        $this->sendReminders();

        Volt::test('admin.texts')
            ->assertSee('Texts sent')->assertSee('Sharp Fade Barbers')
            ->assertSee('£0.04')                                   // one part at 3.5p
            ->assertSee("Reminder: Haircut at Sharp Fade Barbers");
        Volt::test('admin.shop', ['shop' => $this->shop])->assertSee('1 of 75 used this month');
    }
}
