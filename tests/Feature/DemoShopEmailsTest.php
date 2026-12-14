<?php

namespace Tests\Feature;

use App\Notifications\NewSignup;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Demo shops send no emails: real mail goes through the array mailer here, not a fake. */
class DemoShopEmailsTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private function sent(): int
    {
        return app('mailer')->getSymfonyTransport()->messages()->count();
    }

    private function book(): void
    {
        app(BookingService::class)->book($this->shop, $this->haircut, $this->barber, CarbonImmutable::parse('2027-01-06 10:00', 'Europe/London'),
            ['name' => 'Real Visitor', 'email' => 'visitor@example.com', 'phone' => '07700 900000']);
    }

    public function test_a_normal_shop_emails_the_client_and_the_shop(): void
    {
        $this->createShop(['email' => 'shop@example.com']);
        $this->book();

        $this->assertGreaterThanOrEqual(2, $this->sent());
    }

    public function test_a_demo_shop_sends_nothing(): void
    {
        $this->createShop(['email' => 'shop@example.com']);
        $this->shop->forceFill(['is_demo' => true])->save();
        $this->book();

        $this->assertSame(0, $this->sent());
    }

    public function test_admin_alerts_about_a_demo_shop_still_go(): void
    {
        $this->createShop();
        $this->shop->forceFill(['is_demo' => true])->save();

        Notification::route('mail', 'admin@example.com')->notify(new NewSignup($this->owner, 'shop', $this->shop));

        $this->assertSame(1, $this->sent());
    }
}
