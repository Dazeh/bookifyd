<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Settings in four tabs, switches that save on their own, and going live from the website builder. */
class SettingsLayoutTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop(['is_published' => false]);
        $this->actingAs($this->owner);
    }

    public function test_settings_open_on_the_tab_asked_for(): void
    {
        $this->get(route('dashboard.settings'))->assertOk()
            ->assertSeeInOrder(['Business', 'Booking', 'Payments', 'Client messages'])
            ->assertSee('Business details')->assertDontSee('Tagline');

        $this->get(route('dashboard.settings', ['tab' => 'payments']))->assertSee("tab: 'payments'", false);
    }

    public function test_switches_and_drop_downs_save_straight_away(): void
    {
        Volt::test('dashboard.settings')
            ->set('waitlist_enabled', false)
            ->set('slot_interval', 30)
            ->set('rebook_reminder_weeks', 6)
            ->assertHasNoErrors();

        $shop = $this->shop->fresh();
        $this->assertFalse($shop->waitlist_enabled);
        $this->assertSame(30, $shop->slot_interval);
        $this->assertSame(6, $shop->rebook_reminder_weeks);

        // Something not allowed isn't saved.
        Volt::test('dashboard.settings')->set('slot_interval', 7)->assertHasErrors('slot_interval');
        $this->assertSame(30, $this->shop->fresh()->slot_interval);

        // Typed-in things still wait for Save.
        Volt::test('dashboard.settings')->set('birthday_messages', true)->set('birthday_offer', 'A free beard trim');
        $this->assertTrue($this->shop->fresh()->birthday_messages);
        $this->assertNull($this->shop->fresh()->birthday_offer);
    }

    public function test_the_website_goes_live_from_the_builder(): void
    {
        $this->get(route('dashboard'))->assertDontSee('Get booked from Google')->assertSee('Make your website live')->assertSee('href="'.route('dashboard.website').'"', false);

        Volt::test('dashboard.website')->assertSee('Make it live')->call('togglePublished');
        $this->assertTrue($this->shop->fresh()->is_published);

        Volt::test('dashboard.website')->assertSee('Hide site')->call('togglePublished');
        $this->assertFalse($this->shop->fresh()->is_published);
    }
}
