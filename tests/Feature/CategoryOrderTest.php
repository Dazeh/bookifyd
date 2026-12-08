<?php

namespace Tests\Feature;

use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Businesses putting their service categories in the order they want. */
class CategoryOrderTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    public function test_a_category_added_last_can_be_moved_first(): void
    {
        $this->createShop();
        $hair = $this->shop->serviceCategories()->create(['name' => 'Hair', 'sort_order' => 0]);
        $nails = $this->shop->serviceCategories()->create(['name' => 'Nails', 'sort_order' => 1]);
        $this->haircut->update(['service_category_id' => $hair->id]);
        $gel = Service::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Gel polish', 'service_category_id' => $nails->id]);
        $gel->staff()->attach($this->barber);

        $this->get($this->shop->bookingUrl())->assertSeeInOrder(['Hair', 'Haircut', 'Nails', 'Gel polish']);

        $this->actingAs($this->owner);
        Volt::test('dashboard.services')
            ->call('sortCategory', $nails->id, 0)
            ->assertSeeInOrder(['Nails', 'Hair']);

        $this->assertSame([0, 1], [$nails->fresh()->sort_order, $hair->fresh()->sort_order]);
        $this->get($this->shop->bookingUrl())->assertSeeInOrder(['Nails', 'Gel polish', 'Hair', 'Haircut']);
    }

    public function test_services_can_be_reordered_within_their_category(): void
    {
        $this->createShop();
        $brows = $this->shop->serviceCategories()->create(['name' => 'Brows', 'sort_order' => 0]);
        foreach (['Brow shape', 'Lash lift', 'Brow lamination'] as $order => $name) {
            Service::factory()->create(['shop_id' => $this->shop->id, 'name' => $name, 'service_category_id' => $brows->id, 'sort_order' => $order])
                ->staff()->attach($this->barber);
        }
        $lamination = Service::where('name', 'Brow lamination')->first();

        $this->get($this->shop->bookingUrl())->assertSeeInOrder(['Brow shape', 'Lash lift', 'Brow lamination']);

        $this->actingAs($this->owner);
        Volt::test('dashboard.services')
            ->call('sortService', $lamination->id, 0)
            ->assertSeeInOrder(['Brow lamination', 'Brow shape', 'Lash lift']);

        $this->get($this->shop->bookingUrl())->assertSeeInOrder(['Brow lamination', 'Brow shape', 'Lash lift']);

        // Dragged past the end: it lands last.
        Volt::test('dashboard.services')->call('sortService', $lamination->id, 99);
        $this->get($this->shop->bookingUrl())->assertSeeInOrder(['Brow shape', 'Lash lift', 'Brow lamination']);
    }
}
