<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Setting up a new business: one step at a time, without the dashboard's sidebar. */
class OnboardingStepsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_setup_page_has_no_dashboard_menus(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('shop.create'))->assertOk()
            ->assertSee('Step 1 of 5')
            ->assertSee("Let's set up your business", false)
            ->assertSee('Log out')
            ->assertDontSee('Back to dashboard')   // nothing to go back to yet
            ->assertDontSee('Opening hours</', false)
            ->assertDontSee('href="'.route('dashboard.services').'"', false);   // no dashboard menu
    }

    public function test_it_goes_step_by_step_and_checks_each_one(): void
    {
        $user = User::factory()->create(['name' => 'Ana Ruiz']);
        $this->actingAs($user);

        Volt::test('onboarding.create-shop')
            ->assertSee('Step 1 of 5')
            ->call('next')->assertHasErrors('name')->assertSet('step', 1)   // a name is needed
            ->set('name', 'Glow Studio')->set('business_type', 'beauty')
            ->call('next')->assertHasNoErrors()->assertSet('step', 2)->assertSee('Where do clients find you?')
            ->call('next')->assertSet('step', 3)   // the address is optional (Skip)
            ->assertSee('What do you offer?')->assertSet('template', 'beauty')
            ->call('next')->assertSet('step', 4)->assertSee('When are you open?')
            // Closing before opening isn't allowed.
            ->set('hours.1.ends', '08:00')->call('next')->assertHasErrors('hours.1.ends')->assertSet('step', 4)
            ->set('hours.1.ends', '18:00')->set('hours.6.open', false)->set('hours.0.open', true)->set('hours.0.starts', '10:00')->set('hours.0.ends', '14:00')
            ->call('next')->assertHasNoErrors()->assertSet('step', 5)
            ->assertSee('do you see clients?')->assertSee('Glow Studio')->assertSee('Mon, Tue, Wed, Thu, Fri, Sun')
            // Back, and jumping back from the progress bar.
            ->call('back')->assertSet('step', 4)
            ->call('goTo', 1)->assertSet('step', 1)
            ->call('goTo', 4)->assertSet('step', 1)   // can't jump ahead
            ->set('step', 5)->call('create')->assertHasNoErrors()->assertRedirect(route('dashboard'));

        $shop = Shop::where('owner_id', $user->id)->sole();
        $hours = $shop->openingHours()->orderBy('day_of_week')->get();
        $this->assertSame([0, 1, 2, 3, 4, 5], $hours->pluck('day_of_week')->all());
        $this->assertSame('10:00', substr($hours[0]->starts_at, 0, 5));
        $this->assertSame('18:00', substr($hours[1]->ends_at, 0, 5));
        $this->assertTrue($shop->services()->where('name', 'Lash lift & tint')->exists());
    }

    public function test_creating_goes_back_to_any_step_with_a_problem(): void
    {
        $this->actingAs(User::factory()->create());

        Volt::test('onboarding.create-shop')->set('step', 5)->set('name', 'Fine Cuts')
            ->set('hours.2.starts', 'noon')->call('create')
            ->assertHasErrors('hours.2.starts')->assertSet('step', 4);

        $this->assertSame(0, Shop::count());
    }

    public function test_with_billing_on_the_last_step_is_the_free_trial(): void
    {
        config(['services.stripe.secret' => 'sk_test_fake', 'billing.base_price' => 'price_base', 'billing.extra_barber_price' => 'price_extra']);
        \Illuminate\Support\Facades\Cache::put('billing.prices.price_base.price_extra', ['base' => 2900, 'extra' => 1000, 'currency' => 'gbp'], 60);
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('onboarding.create-shop')->set('name', 'Trial Cuts')->call('create')->assertRedirect(route('onboarding.trial'));

        $this->get(route('onboarding.trial'))->assertOk()
            ->assertSee('Trial Cuts is set up')
            ->assertSee('services on your menu')
            ->assertSee('Open 6 days a week')
            ->assertSee('Add card and start free trial')
            ->assertSee('£29 a month')
            ->assertDontSee('Back to dashboard')
            ->assertDontSee('href="'.route('dashboard.services').'"', false);   // no dashboard menu

        // Leaving and coming back lands on the same step, not the dashboard.
        $this->get(route('dashboard'))->assertRedirect(route('onboarding.trial'));

        // Adding a second business offers a way back.
        $this->get(route('shop.create'))->assertSee('Back to dashboard');
    }
}
