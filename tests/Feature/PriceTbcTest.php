<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\DepositType;
use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** "Price TBC" services: no price shown or taken up front, agreed with the client later. */
class PriceTbcTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->createShop(['is_published' => true]);
    }

    public function test_a_service_can_be_set_to_price_tbc_and_back(): void
    {
        $this->actingAs($this->owner);

        Volt::test('dashboard.services')->call('edit', $this->haircut->id)
            ->assertSet('priceShow', 'fixed')
            ->set('priceShow', 'tbc')->set('price', '')
            ->call('save')->assertHasNoErrors();

        $service = $this->haircut->fresh();
        $this->assertTrue($service->price_tbc);
        $this->assertSame(0, $service->price);
        $this->assertSame('Price TBC', $service->formattedPrice());

        Volt::test('dashboard.services')->call('edit', $this->haircut->id)->assertSet('priceShow', 'tbc')
            ->set('priceShow', 'from')->set('price', '')->call('save')->assertHasErrors('price')   // a price is needed again
            ->set('price', '30')->call('save')->assertHasNoErrors();
        $this->assertSame('from £30', $this->haircut->fresh()->formattedPrice());
        $this->assertFalse($this->haircut->fresh()->price_tbc);
    }

    public function test_clients_see_price_tbc_and_pay_no_deposit(): void
    {
        $this->haircut->update(['price' => 0, 'price_tbc' => true]);
        $this->shop->forceFill(['stripe_account_id' => 'acct_test', 'stripe_charges_enabled' => true, 'deposit_type' => DepositType::Fixed, 'deposit_value' => 1000])->save();

        $this->get($this->shop->bookingUrl())->assertOk()->assertSee('Price TBC')->assertDontSee('£0');

        Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id)
            ->call('selectDate', '2027-01-06')->call('selectTime', '10:00')
            ->assertSee('Price TBC')
            ->set('name', 'Pat')->set('email', 'pat@example.com')->set('phone', '0770')
            ->call('book')->assertHasNoErrors();

        $booking = Booking::sole();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);   // nothing to pay first
        $this->assertSame(0, (int) $booking->deposit_amount);
        $this->assertSame('TBC', $booking->formattedPrice());

        $this->actingAs($this->owner);
        $this->get(route('dashboard.bookings'))->assertSee('TBC');
        $this->get($booking->manageUrl())->assertSee('TBC')->assertDontSee('£0');
    }

    public function test_search_engines_get_no_price_for_it(): void
    {
        $this->haircut->update(['price' => 0, 'price_tbc' => true]);

        $offers = collect(\App\Support\StructuredData::shop($this->shop->fresh())['hasOfferCatalog']['itemListElement']);
        $offer = $offers->firstWhere('itemOffered.name', $this->haircut->name);

        $this->assertNotNull($offer);
        $this->assertArrayNotHasKey('price', $offer);
        $this->assertArrayNotHasKey('priceSpecification', $offer);
    }
}
