<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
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
}
