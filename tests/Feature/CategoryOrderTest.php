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
            ->call('moveCategory', $nails->id, 1)        // already last: nothing happens
            ->call('moveCategory', $nails->id, -1)
            ->assertSeeInOrder(['Nails', 'Hair']);

        $this->assertSame([0, 1], [$nails->fresh()->sort_order, $hair->fresh()->sort_order]);
        $this->get($this->shop->bookingUrl())->assertSeeInOrder(['Nails', 'Gel polish', 'Hair', 'Haircut']);
    }
}
