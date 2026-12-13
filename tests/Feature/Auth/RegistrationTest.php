<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->get('/register')
            ->assertStatus(200)
            ->assertSee("I'm booking an appointment", false)
            ->assertSee('I run a business')
            ->assertSee('<title>Sign up · '.config('app.name').'</title>', false);
    }

    public function test_registration_screen_can_preselect_business(): void
    {
        $this->get('/register?type=business')
            ->assertStatus(200)
            ->assertSee('Register your business');
    }

    public function test_customers_can_register(): void
    {
        Volt::test('auth.register')
            ->call('chooseType', 'customer')
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->set('password', 'password')
            ->set('password_confirmation', 'password')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('explore', absolute: false));

        $this->assertAuthenticated();
    }

    public function test_businesses_can_register_and_are_sent_to_shop_setup(): void
    {
        Volt::test('auth.register')
            ->call('chooseType', 'business')
            ->set('name', 'Shop Owner')
            ->set('email', 'owner@example.com')
            ->set('password', 'password')
            ->set('password_confirmation', 'password')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('shop.create', absolute: false));

        $this->assertAuthenticated();
    }

    public function test_account_type_is_required(): void
    {
        Volt::test('auth.register')
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->set('password', 'password')
            ->set('password_confirmation', 'password')
            ->call('register')
            ->assertHasErrors(['account_type']);

        $this->assertGuest();
    }
}
