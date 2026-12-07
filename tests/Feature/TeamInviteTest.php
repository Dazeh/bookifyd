<?php

namespace Tests\Feature;

use App\Models\Staff;
use App\Models\User;
use App\Notifications\TeamInvite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Emailing a new team member a link to set up their login. */
class TeamInviteTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop(['name' => 'Sharp Fade Barbers']);
        Notification::fake();
    }

    private function joinPage(Staff $staff)
    {
        return Livewire::withQueryParams(['for' => $staff->inviteFingerprint()])->test('team-join', ['staff' => $staff]);
    }

    public function test_adding_someone_with_an_email_sends_them_an_invite(): void
    {
        $this->actingAs($this->owner);

        Volt::test('dashboard.staff')
            ->set('name', 'Sam Kelly')->set('email', 'Sam@Example.com')
            ->call('create')->assertHasNoErrors();

        $sam = Staff::where('name', 'Sam Kelly')->sole();
        $this->assertNotNull($sam->invited_at);
        $this->assertTrue($sam->invitePending());

        Notification::assertSentOnDemand(TeamInvite::class, function ($n, $channels, AnonymousNotifiable $to) use ($sam) {
            $mail = $n->toMail($to);

            return $to->routes['mail'] === 'sam@example.com'
                && $mail->subject === 'Join Sharp Fade Barbers on '.config('app.name')
                && str_contains($mail->actionUrl, '/team/join/'.$sam->id);
        });

        $this->get(route('dashboard.staff'))->assertSee('Invited');

        // Leaving the box unticked, or no email: no invite.
        Volt::test('dashboard.staff')->set('name', 'Lee')->set('email', 'lee@example.com')->set('invite', false)->call('create');
        Volt::test('dashboard.staff')->set('name', 'Ana')->call('create');
        Notification::assertSentOnDemandTimes(TeamInvite::class, 1);
    }

    public function test_a_new_person_sets_a_password_and_lands_in_the_diary(): void
    {
        $sam = Staff::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Sam Kelly', 'email' => 'sam@example.com']);

        $this->get($sam->inviteUrl())->assertOk()
            ->assertSee('Join Sharp Fade Barbers')->assertSee('sam@example.com')->assertSee('Create login and join');

        $this->joinPage($sam)
            ->set('password', 'a-good-password-1')->set('password_confirmation', 'a-good-password-1')
            ->call('register')->assertHasNoErrors()->assertRedirect(route('dashboard'));

        $user = User::where('email', 'sam@example.com')->sole();
        $this->assertSame('Sam Kelly', $user->name);
        $this->assertNotNull($user->email_verified_at);   // the link proved it's their inbox
        $this->assertSame($user->id, $sam->fresh()->user_id);
        $this->assertAuthenticatedAs($user);

        $this->get(route('dashboard'))->assertOk()->assertSee('Sharp Fade Barbers');

        // The link takes them straight in from now on.
        $this->get($sam->inviteUrl())->assertRedirect(route('dashboard'));
    }

    public function test_someone_with_a_login_signs_in_and_is_added(): void
    {
        $user = User::factory()->create(['email' => 'sam@example.com']);
        $sam = Staff::factory()->create(['shop_id' => $this->shop->id, 'email' => 'sam@example.com']);
        $url = $sam->inviteUrl();

        $this->get($url)->assertOk()->assertSee('Log in to join');
        $this->assertSame(url($url), session('url.intended'));

        // Back from logging in: joined without another click.
        $this->actingAs($user);
        $this->joinPage($sam)->assertRedirect(route('dashboard'));
        $this->assertSame($user->id, $sam->fresh()->user_id);
    }

    public function test_signed_in_with_a_different_email_they_confirm_first(): void
    {
        $user = User::factory()->create(['email' => 'sam.personal@example.com']);
        $sam = Staff::factory()->create(['shop_id' => $this->shop->id, 'email' => 'sam@example.com']);

        $this->actingAs($user);
        $this->joinPage($sam)->assertSee('sam.personal@example.com')->assertSee('Use a different login')
            ->call('join')->assertRedirect(route('dashboard'));

        $sam->refresh();
        $this->assertSame($user->id, $sam->user_id);
        $this->assertSame('sam.personal@example.com', $sam->email);   // so saving their profile keeps them linked
    }

    public function test_old_tampered_and_used_links_do_not_work(): void
    {
        $sam = Staff::factory()->create(['shop_id' => $this->shop->id, 'email' => 'sam@example.com']);
        $url = $sam->inviteUrl();

        $this->get(str_replace('/team/join/'.$sam->id, '/team/join/'.$this->barber->id, $url))->assertForbidden();
        $this->get(route('team.join', ['staff' => $sam->id, 'for' => $sam->inviteFingerprint()]))->assertForbidden();   // unsigned

        // Their email was changed after the invite: the old link is dead.
        $sam->update(['email' => 'samuel@example.com']);
        $this->get($url)->assertOk()->assertSee('This invite has expired');
        Livewire::withQueryParams(['for' => (new Staff(['email' => 'sam@example.com']))->inviteFingerprint()])
            ->test('team-join', ['staff' => $sam])
            ->set('password', 'a-good-password-1')->set('password_confirmation', 'a-good-password-1')
            ->call('register')->assertForbidden();
        $this->assertNull($sam->fresh()->user_id);

        // Someone else already set it up.
        $sam->update(['user_id' => User::factory()->create()->id]);
        $this->get($sam->inviteUrl())->assertSee('already been used');
    }

    public function test_invites_can_be_resent_from_their_page(): void
    {
        $sam = Staff::factory()->create(['shop_id' => $this->shop->id, 'email' => 'sam@example.com']);
        $this->actingAs($this->owner);

        Volt::test('dashboard.staff-edit', ['staff' => $sam->fresh()])->assertSee('Send invite')->call('sendInvite');
        Notification::assertSentOnDemandTimes(TeamInvite::class, 1);

        Volt::test('dashboard.staff-edit', ['staff' => $sam->fresh()])->assertSee('Resend invite')->call('sendInvite');   // too soon
        Notification::assertSentOnDemandTimes(TeamInvite::class, 1);

        $this->travel(2)->minutes();
        Volt::test('dashboard.staff-edit', ['staff' => $sam->fresh()])->call('sendInvite');
        Notification::assertSentOnDemandTimes(TeamInvite::class, 2);

        // A changed email has to be saved before inviting.
        Volt::test('dashboard.staff-edit', ['staff' => $sam->fresh()])->set('email', 'new@example.com')->call('sendInvite')->assertHasErrors('email');
    }
}
