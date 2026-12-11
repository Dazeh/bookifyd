<?php

namespace Tests\Feature;

use App\Models\Staff;
use App\Models\User;
use App\Notifications\NewSignup;
use App\Support\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Owner admins get an email when someone signs up, as chosen in admin → Settings. */
class SignupAlertsTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private User $admin;

    private User $support;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->createShop();
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->support = User::factory()->create(['is_admin' => true, 'admin_role' => 'support']);
    }

    private function register(string $type, string $email): void
    {
        Volt::test('auth.register')->call('chooseType', $type)
            ->set('name', 'New Person')->set('email', $email)
            ->set('password', 'password')->set('password_confirmation', 'password')
            ->call('register')->assertHasNoErrors();
        auth()->logout();
    }

    public function test_owner_admins_hear_about_every_kind_of_sign_up(): void
    {
        $this->register('business', 'owner@example.com');
        Notification::assertSentTo($this->admin, NewSignup::class, function (NewSignup $n) {
            $mail = $n->toMail($this->admin);

            return $n->kind === 'business'
                && str_contains($mail->subject, 'New business sign-up')
                && collect($mail->introLines)->contains(fn ($l) => str_contains($l, 'owner@example.com'));
        });
        Notification::assertNotSentTo($this->support, NewSignup::class);   // support admins aren't sent them

        $this->register('customer', 'client@example.com');
        Notification::assertSentTo($this->admin, NewSignup::class, fn (NewSignup $n) => $n->kind === 'client' && $n->user->email === 'client@example.com');

        // On a shop's own site.
        Volt::test('public.shop-login', ['shop' => $this->shop])
            ->set('name', 'Pat')->set('email', 'pat@example.com')->set('password', 'password')->set('password_confirmation', 'password')
            ->call('register');
        Notification::assertSentTo($this->admin, NewSignup::class, fn (NewSignup $n) => $n->user->email === 'pat@example.com'
            && $n->shop?->is($this->shop) && str_contains(implode(' ', $n->toMail($this->admin)->introLines), $this->shop->name));
        auth()->logout();

        // Joining a team from an invite.
        $sam = Staff::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Sam Kelly', 'email' => 'sam@example.com']);
        Livewire::withQueryParams(['for' => $sam->inviteFingerprint()])->test('team-join', ['staff' => $sam])
            ->set('password', 'a-good-password-1')->set('password_confirmation', 'a-good-password-1')->call('register')->assertHasNoErrors();
        Notification::assertSentTo($this->admin, NewSignup::class, fn (NewSignup $n) => $n->kind === 'team' && $n->user->email === 'sam@example.com');

        Notification::assertSentToTimes($this->admin, NewSignup::class, 4);
    }

    public function test_it_can_be_businesses_only_or_off(): void
    {
        PlatformSettings::set(['platform.signup_alerts' => 'business']);
        $this->register('customer', 'client@example.com');
        Notification::assertNotSentTo($this->admin, NewSignup::class);
        $this->register('business', 'owner@example.com');
        Notification::assertSentToTimes($this->admin, NewSignup::class, 1);

        PlatformSettings::set(['platform.signup_alerts' => 'off']);
        $this->register('business', 'owner2@example.com');
        Notification::assertSentToTimes($this->admin, NewSignup::class, 1);
    }

    public function test_owner_admins_choose_it_in_settings(): void
    {
        $this->actingAs($this->admin);

        Volt::test('admin.settings')->assertSee('Email me when someone signs up')
            ->set('signupAlerts', 'business')->call('save')->assertHasNoErrors();
        $this->assertSame('business', config('platform.signup_alerts'));
        $this->assertDatabaseHas('activity_log', ['description' => 'Platform settings: sign-up emails: businesses only']);

        Volt::test('admin.settings')->assertSet('signupAlerts', 'business')
            ->set('signupAlerts', 'loud')->call('save')->assertHasErrors('signupAlerts');
    }
}
