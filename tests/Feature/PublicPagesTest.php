<?php

namespace Tests\Feature;

use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_and_explore_list_published_shops_only(): void
    {
        Shop::factory()->create(['name' => 'Visible Barbers', 'city' => 'Newry']);
        Shop::factory()->create(['name' => 'Hidden Barbers', 'is_published' => false]);

        $this->get('/')->assertOk()->assertSee('Visible Barbers')->assertDontSee('Hidden Barbers');
        $this->get(route('explore', ['q' => 'newry']))->assertOk()->assertSee('Visible Barbers')->assertDontSee('Hidden Barbers');
    }
}
