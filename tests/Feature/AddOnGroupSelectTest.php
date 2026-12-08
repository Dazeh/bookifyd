<?php

namespace Tests\Feature;

use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Ticking a whole category of services as add-ons in one go. */
class AddOnGroupSelectTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    public function test_a_whole_category_can_be_selected_and_cleared(): void
    {
        $this->createShop();
        $nails = $this->shop->serviceCategories()->create(['name' => 'Nails', 'sort_order' => 0]);
        $brows = $this->shop->serviceCategories()->create(['name' => 'Brows', 'sort_order' => 1]);
        $gel = Service::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Gel polish', 'service_category_id' => $nails->id]);
        $art = Service::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Nail art', 'service_category_id' => $nails->id]);
        $tint = Service::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Brow tint', 'service_category_id' => $brows->id]);

        $this->actingAs($this->owner);
        $page = Volt::test('dashboard.services')
            ->call('edit', $this->haircut->id)
            ->set('addOnIds', [(string) $gel->id])
            ->call('toggleAddOnGroup', $nails->id);

        $this->assertEqualsCanonicalizing([(string) $gel->id, (string) $art->id], $page->get('addOnIds'));

        $page->call('toggleAddOnGroup', $brows->id);
        $this->assertCount(3, $page->get('addOnIds'));

        $page->call('toggleAddOnGroup', $nails->id);
        $this->assertSame([(string) $tint->id], array_values($page->get('addOnIds')));

        $page->call('save');
        $this->assertSame([$tint->id], $this->haircut->addOns()->pluck('services.id')->all());
    }
}
