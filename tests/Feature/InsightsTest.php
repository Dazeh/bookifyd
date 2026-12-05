<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Service;
use App\Models\Shop;
use App\Models\Staff;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\BookingService;
use App\Services\InsightsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

class InsightsTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected Service $beard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop();   // "now" is Tue 5 Jan 2027 08:00
        Notification::fake();

        $this->beard = Service::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Beard trim', 'duration_minutes' => 15, 'price' => 800]);
        $this->beard->staff()->attach($this->barber);
        $this->haircut->addOns()->attach($this->beard);

        $this->book('2027-01-04 10:00', extras: [$this->beard]);              // £28, with an extra
        $this->book('2027-01-03 11:00');                                      // £20
        $this->book('2027-01-02 15:00')->update(['status' => BookingStatus::Cancelled]);
        $this->book('2026-11-20 10:00');                                      // previous 30 days: £20
        $this->book('2027-01-06 10:00');                                      // upcoming
    }

    private function book(string $when, array $extras = [])
    {
        return app(BookingService::class)->book($this->shop, $this->haircut, $this->barber,
            CarbonImmutable::parse($when, 'Europe/London'), ['name' => 'Pat '.$when], source: 'dashboard', force: true, extras: $extras);
    }

    public function test_shop_figures_add_up(): void
    {
        $i = app(InsightsService::class)->forShop($this->shop, '30d');

        $this->assertSame(4800, $i['revenue']);
        $this->assertSame(140, $i['revenueChange']);          // £48 vs £20
        $this->assertSame(2, $i['bookings']);
        $this->assertSame(2400, $i['average']);
        $this->assertSame(800, $i['addOnRevenue']);
        $this->assertEquals(50, $i['addOnUptake']);
        $this->assertSame(1, $i['lostCount']);
        $this->assertSame(2000, $i['aheadValue']);
        $this->assertCount(30, $i['series']);                  // a column for every day, gaps included
        $this->assertSame(2800, collect($i['series'])->firstWhere('label', 'Mon 4 Jan')['value']);

        // The extra is counted under its own name; the haircut gets the rest.
        $this->assertSame(['Haircut' => 4000, 'Beard trim' => 800], collect($i['byService'])->pluck('value', 'name')->all());
        $this->assertSame(['Jo' => 4800], collect($i['byStaff'])->pluck('value', 'name')->all());

        $this->assertSame([10, 11], $i['heatmap']['hours']);
        $this->assertSame(1, $i['heatmap']['rows']['Mon'][0]);   // Monday 10am
    }

    public function test_longer_ranges_group_by_week_and_month(): void
    {
        $weeks = app(InsightsService::class)->forShop($this->shop, '90d');
        $this->assertSame('week', $weeks['period']['bucket']);
        $this->assertSame(6800, $weeks['revenue']);

        $months = app(InsightsService::class)->forShop($this->shop, '12m');
        $this->assertCount(12, $months['series']);
        $this->assertSame(4800, collect($months['series'])->firstWhere('label', 'January 2027')['value']);
    }

    public function test_owner_sees_the_insights_page(): void
    {
        $this->actingAs($this->owner)->get(route('dashboard.insights'))
            ->assertOk()
            ->assertSee('Earned')
            ->assertSee('£48')
            ->assertSee('Beard trim')
            ->assertSee('Busiest times');

        Volt::test('dashboard.insights')->set('range', '7d')->assertSee('vs previous 7 days')
            ->set('range', 'nonsense')->assertSet('range', '30d');
    }

    public function test_staff_cannot_see_earnings(): void
    {
        $user = User::factory()->create();
        Staff::factory()->create(['shop_id' => $this->shop->id, 'user_id' => $user->id, 'role' => 'staff']);

        $this->actingAs($user)->get(route('dashboard.insights'))->assertForbidden();
    }

    public function test_admin_insights_show_platform_income_and_bookings(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        SubscriptionPayment::create(['shop_id' => $this->shop->id, 'stripe_invoice_id' => 'in_1', 'amount' => 2900, 'currency' => 'gbp', 'paid_at' => now()->subDays(3)]);
        SubscriptionPayment::create(['shop_id' => $this->shop->id, 'stripe_invoice_id' => 'in_0', 'amount' => 2900, 'currency' => 'gbp', 'paid_at' => now()->subDays(40)]);
        Shop::factory()->create(['currency' => 'eur']);

        $i = app(InsightsService::class)->forPlatform('30d');
        $this->assertSame(2900, $i['income']);
        $this->assertSame(0, $i['incomeChange']);
        $this->assertSame(4800, $i['gmv']);
        $this->assertSame(1, $i['otherCurrencyShops']);
        $this->assertSame($this->shop->name, $i['topShops'][0]['name']);

        $this->actingAs($admin)->get(route('admin.insights'))
            ->assertOk()
            ->assertSee('Subscription income')
            ->assertSee('£29')
            ->assertSee($this->shop->name);

        $this->actingAs($this->owner)->get(route('admin.insights'))->assertNotFound();
    }

    public function test_a_custom_date_range_can_be_chosen(): void
    {
        // 3-4 Jan only: £48 earned; the 2 days before (1-2 Jan) had just the cancellation.
        $i = app(InsightsService::class)->forShop($this->shop, 'custom', '2027-01-03', '2027-01-04');
        $this->assertSame(4800, $i['revenue']);
        $this->assertCount(2, $i['series']);
        $this->assertSame('vs the 2 days before', $i['period']['compare']);

        // A range in the past ends on its last day; long ones group by month.
        $past = app(InsightsService::class)->forShop($this->shop, 'custom', '2026-06-01', '2026-12-31');
        $this->assertSame('month', $past['period']['bucket']);
        $this->assertSame(2000, $past['revenue']);   // only the 20 Nov booking

        $this->actingAs($this->owner);
        Volt::test('dashboard.insights')
            ->call('startPicking')
            ->assertSet('picking', true)
            ->assertSet('from', '2026-12-07')            // pre-filled with the 30 days on screen
            ->set('from', '2027-01-03')->set('to', '2027-01-04')
            ->call('applyDates')
            ->assertHasNoErrors()
            ->assertSet('range', 'custom')
            ->assertSee('3 Jan – 4 Jan 2027')
            ->assertSee('£48')
            ->call('choosePreset', '7d')
            ->assertSet('range', '7d')
            ->assertSet('from', '');
    }

    public function test_custom_ranges_are_checked(): void
    {
        $this->actingAs($this->owner);

        Volt::test('dashboard.insights')->call('startPicking')
            ->set('from', '2027-01-04')->set('to', '2027-01-01')->call('applyDates')->assertHasErrors('to')
            ->set('from', '2027-02-01')->set('to', '2027-02-02')->call('applyDates')->assertHasErrors('from')   // future
            ->set('from', '2020-01-01')->set('to', '2027-01-01')->call('applyDates')->assertHasErrors('to')     // > 3 years
            ->assertSet('range', '30d');

        // Nonsense in the URL falls back to the last 30 days.
        Volt::withQueryParams(['range' => 'custom', 'from' => 'bad', 'to' => '2027-01-01'])
            ->test('dashboard.insights')->assertSee('vs previous 30 days');
    }

    public function test_admin_can_pick_a_custom_range(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        Volt::test('admin.insights')->call('startPicking')
            ->set('from', '2027-01-03')->set('to', '2027-01-04')->call('applyDates')
            ->assertHasNoErrors()
            ->assertSee('vs the 2 days before');
    }

    public function test_owner_can_export_the_summary_and_bookings_as_csv(): void
    {
        $this->actingAs($this->owner);
        $slug = Str::slug($this->shop->name);
        $page = Volt::test('dashboard.insights')->call('startPicking')
            ->set('from', '2027-01-01')->set('to', '2027-01-04')->call('applyDates');

        $page->call('export', 'summary')->assertFileDownloaded("$slug-insights-2027-01-01-to-2027-01-04.csv");
        $summary = $this->csv($page);
        $this->assertContains(['Totals', 'Earned', '48.00', ''], $summary);
        $this->assertContains(['Earnings by service', 'Beard trim', '8.00', '17% of total'], $summary);

        $page->call('export', 'bookings')->assertFileDownloaded("$slug-bookings-2027-01-01-to-2027-01-04.csv");
        $bookings = $this->csv($page);
        $this->assertCount(4, $bookings);   // header + 3 bookings, the cancelled one included
        $this->assertSame(['2027-01-02', 'Cancelled'], [$bookings[1][1], $bookings[1][3]]);
        $this->assertSame(['Beard trim', '28.00', '8.00'], [$bookings[3][8], $bookings[3][10], $bookings[3][11]]);
    }

    public function test_csv_cells_cannot_run_as_formulas(): void
    {
        Booking::where('shop_id', $this->shop->id)->where('starts_at', '<', now())->latest('starts_at')->first()->customer->update(['name' => '=HYPERLINK("http://evil.test")']);
        $this->actingAs($this->owner);

        $page = Volt::test('dashboard.insights')->call('export', 'bookings');
        $this->assertContains('\'=HYPERLINK("http://evil.test")', array_column($this->csv($page), 4));
    }

    public function test_admin_can_export_platform_figures_and_payments(): void
    {
        SubscriptionPayment::create(['shop_id' => $this->shop->id, 'stripe_invoice_id' => 'in_csv', 'amount' => 2900, 'currency' => 'gbp', 'paid_at' => now()->subDay()]);
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        $page = Volt::test('admin.insights')->call('export', 'summary');
        $this->assertContains(['Totals', 'Subscription income', '29.00', ''], $this->csv($page));

        $page->call('export', 'payments');
        $this->assertSame([$this->shop->name, '29.00', 'GBP', 'in_csv'], array_slice($this->csv($page)[1], 1));
    }

    /** The rows of the file the last Livewire call downloaded. */
    private function csv($component): array
    {
        $content = base64_decode($component->effects['download']['content']);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $lines = preg_split('/\R/', trim(substr($content, 3)));

        return array_map(fn ($line) => str_getcsv($line, escape: ''), $lines);
    }
}
