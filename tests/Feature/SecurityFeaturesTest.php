<?php

namespace Tests\Feature;

use App\Models\ErrorReport;
use App\Models\Shop;
use App\Models\User;
use App\Notifications\ErrorOccurred;
use App\Support\ErrorMonitor;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Two-factor login, error alerts and "Download my data". */
class SecurityFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_codes_match_the_standard(): void
    {
        // RFC 6238's test secret ("12345678901234567890") at 59 seconds: 94287082, of which apps show the last six digits.
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', Totp::code($secret, Totp::step(59)));
        $this->assertSame(1, Totp::verify($secret, '287 082', time: 59));
        $this->assertSame(1, Totp::verify($secret, '287082', time: 89), 'one window late is allowed, for slow clocks');
        $this->assertNull(Totp::verify($secret, '287082', after: 1, time: 59), 'a code can only be used once');
        $this->assertNull(Totp::verify($secret, '000000', time: 59));
        $this->assertSame(32, strlen(Totp::newSecret()));
    }

    private function userWithTwoFactor(): User
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $user->forceFill(['two_factor_secret' => Totp::newSecret(), 'two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    public function test_logging_in_with_two_factor_on_asks_for_a_code(): void
    {
        $user = $this->userWithTwoFactor();
        $codes = $user->newRecoveryCodes();

        Volt::test('auth.login')->set('email', 'owner@example.com')->set('password', 'password')->call('login')
            ->assertRedirect(route('two-factor.login'));
        $this->assertGuest();

        Volt::test('auth.two-factor-challenge')->set('code', '000000')->call('verify')->assertHasErrors('code');
        $this->assertGuest();

        Volt::test('auth.two-factor-challenge')->set('code', Totp::code($user->two_factor_secret, Totp::step()))->call('verify')
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);

        // A recovery code works once.
        auth()->logout();
        Volt::test('auth.login')->set('email', 'owner@example.com')->set('password', 'password')->call('login');
        Volt::test('auth.two-factor-challenge')->call('toggleRecovery')->set('code', $codes[0])->call('verify')->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $this->assertNotContains($codes[0], $user->fresh()->two_factor_recovery_codes);
    }

    public function test_without_two_factor_logging_in_is_as_before(): void
    {
        $user = User::factory()->create(['email' => 'pat@example.com']);

        Volt::test('auth.login')->set('email', 'pat@example.com')->set('password', 'password')->call('login')
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);

        $this->get(route('two-factor.login'))->assertRedirect();   // nothing waiting for a code
    }

    public function test_turning_two_factor_on_and_off_in_settings(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $page = Volt::test('settings.two-factor')
            ->set('password', 'wrong')->call('start')->assertHasErrors('password')
            ->set('password', 'password')->call('start')->assertSet('settingUp', true);
        $this->assertFalse($user->fresh()->hasTwoFactor(), 'not on until a code proves the app is set up');

        $page->set('code', '123')->call('confirm')->assertHasErrors('code')
            ->set('code', Totp::code($user->fresh()->two_factor_secret, Totp::step()))->call('confirm');
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->assertCount(8, $page->get('recoveryCodes'));

        Volt::test('settings.two-factor')->set('password', 'password')->call('turnOff');
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_errors_are_recorded_and_admins_emailed_at_most_hourly(): void
    {
        Notification::fake();
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        // Always from this one line, so it's the same kind of error each time.
        $fail = fn () => report(new \RuntimeException('Stripe said no'));
        $fail();
        $fail();
        $fail();

        $report = ErrorReport::sole();
        $this->assertSame(3, $report->count);
        $this->assertSame('Stripe said no', $report->message);
        Notification::assertSentToTimes($admin, ErrorOccurred::class, 1);

        // An hour later it's emailed again if it keeps happening; marked fixed, it comes back as new.
        $this->travel(61)->minutes();
        $fail();
        Notification::assertSentToTimes($admin, ErrorOccurred::class, 2);

        $this->actingAs($admin)->get(route('admin.system'))->assertOk()->assertSee('RuntimeException')->assertSee('Stripe said no');
        Volt::test('admin.system')->call('resolveError', $report->id);
        $this->assertNotNull($report->fresh()->resolved_at);
        $this->actingAs($admin)->get(route('admin.system'))->assertDontSee('Stripe said no');

        // "Not found" pages aren't errors.
        $this->get('/no-such-page')->assertNotFound();
        $this->assertSame(1, ErrorReport::count());
    }

    public function test_recording_an_error_never_causes_another(): void
    {
        \Illuminate\Support\Facades\Schema::drop('error_reports');

        ErrorMonitor::record(new \RuntimeException('Database is down'));   // no exception thrown
        $this->assertTrue(true);
    }

    public function test_people_can_download_their_data(): void
    {
        $shop = Shop::factory()->create(['name' => 'Sharp Fade']);
        $user = User::factory()->create(['email' => 'pat@example.com', 'name' => 'Pat']);
        $staff = \App\Models\Staff::factory()->create(['shop_id' => $shop->id]);
        $service = \App\Models\Service::factory()->create(['shop_id' => $shop->id, 'name' => 'Skin fade']);
        $service->staff()->attach($staff);
        \Illuminate\Support\Carbon::setTestNow('2027-01-05 08:00');
        foreach (range(0, 6) as $dow) {
            \App\Models\WorkingHour::create(['shop_id' => $shop->id, 'day_of_week' => $dow, 'starts_at' => '09:00', 'ends_at' => '17:00']);
        }
        app(\App\Services\BookingService::class)->book($shop, $service, $staff,
            \Carbon\CarbonImmutable::parse('2027-01-06 10:00', 'Europe/London'), ['name' => 'Pat', 'email' => 'pat@example.com'], $user);

        $this->get(route('settings.export'))->assertRedirect(route('login'));

        $response = $this->actingAs($user)->get(route('settings.export'))->assertOk()->assertDownload();
        $data = json_decode($response->streamedContent(), true);

        $this->assertSame('pat@example.com', $data['account']['email']);
        $this->assertSame('Sharp Fade', $data['bookings'][0]['business']);
        $this->assertSame('Skin fade', $data['bookings'][0]['service']);
        $this->assertArrayNotHasKey('password', $data['account']);
        $this->assertStringNotContainsString('internal_notes', $response->streamedContent());
    }
}
