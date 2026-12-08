<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Admins changing what search engines show for the main pages. */
class PlatformSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_can_change_the_homepage_and_explore_titles_and_descriptions(): void
    {
        $this->get('/')->assertSee('<title>'.config('app.name').' – Book local appointments online</title>', false);

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        $this->get(route('admin.settings'))->assertOk()->assertSee('Search engines');

        Volt::test('admin.settings')
            ->set('homeTitle', 'Online booking for salons and barbers')
            ->set('homeDescription', "  Take bookings   around the clock.\n")
            ->set('exploreTitle', 'Find a salon near you')
            ->set('exploreDescription', 'Salons and barbers you can book tonight.')
            ->call('saveSeo')
            ->assertHasNoErrors()
            ->assertSee('Take bookings around the clock.');

        auth()->logout();
        $this->get('/')
            ->assertSee('<title>Online booking for salons and barbers</title>', false)
            ->assertSee('<meta name="description" content="Take bookings around the clock." />', false);
        $this->get(route('explore'))
            ->assertSee('<title>Find a salon near you</title>', false)
            ->assertSee('content="Salons and barbers you can book tonight."', false);

        // Emptied again: back to the built-in wording.
        $this->actingAs($admin);
        Volt::test('admin.settings')->set('homeTitle', '')->call('saveSeo');
        $this->get('/')->assertSee('<title>'.config('app.name').' – Book local appointments online</title>', false);
    }

    public function test_other_people_cannot_reach_the_settings(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.settings'))->assertNotFound();
    }
}
