<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\Staff;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\InAppAlert;
use App\Notifications\TicketReplied;
use App\Support\Presence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Seeing which shops are online, and chatting with them through tickets. */
class LiveChatTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_using_the_app_marks_you_online_and_it_wears_off(): void
    {
        $this->createShop();
        $this->assertFalse($this->owner->isOnline());

        $this->actingAs($this->owner)->get(route('dashboard.support'))->assertOk();
        $this->assertTrue($this->owner->fresh()->isOnline());

        $this->travel(Presence::ONLINE_SECONDS + 1)->seconds();
        $this->assertFalse($this->owner->fresh()->isOnline());
    }

    public function test_an_admin_logged_in_as_the_owner_does_not_make_them_look_online(): void
    {
        $this->createShop();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.impersonate', $this->owner));
        $this->get(route('dashboard.support'))->assertOk();

        $this->assertNull($this->owner->fresh()->last_seen_at);
    }

    public function test_admin_sees_which_shops_are_online(): void
    {
        $this->createShop(['name' => 'Fade Studio']);
        $quiet = Shop::factory()->create(['name' => 'Quiet Cuts']);

        // A team member being around counts for the shop.
        $member = User::factory()->create(['last_seen_at' => now()]);
        Staff::factory()->create(['shop_id' => $this->shop->id, 'user_id' => $member->id]);

        $this->assertArrayHasKey($this->shop->id, Presence::lastSeenForShops([$this->shop->id, $quiet->id]));
        $this->assertArrayNotHasKey($quiet->id, Presence::lastSeenForShops([$this->shop->id, $quiet->id]));

        $this->actingAs($this->admin());
        Volt::test('admin.shops')->set('state', 'online')->assertSee('Fade Studio')->assertDontSee('Quiet Cuts');
        $this->get(route('admin.shops.show', $this->shop->id))->assertOk()->assertSee('Online');
    }

    public function test_admin_starts_a_chat_with_a_shop(): void
    {
        Notification::fake();
        $this->createShop();
        $admin = $this->admin();

        $this->actingAs($admin);
        Volt::test('admin.shop', ['shop' => $this->shop])
            ->set('chatSubject', 'Your deposits')
            ->set('chatBody', 'Hi! Want a hand setting up deposits?')
            ->call('startChat')
            ->assertRedirect();

        $ticket = SupportTicket::sole();
        $this->assertSame([$this->shop->id, $this->owner->id, 'answered'], [$ticket->shop_id, $ticket->user_id, $ticket->status]);
        $this->assertTrue($ticket->messages()->sole()->from_admin);
        // They're not online, so it's emailed as well as in the bell.
        Notification::assertSentTo($this->owner, InAppAlert::class);
        Notification::assertSentTo($this->owner, TicketReplied::class);

        // They see it in their Help & support and can answer.
        $this->actingAs($this->owner);
        Volt::test('dashboard.support-ticket', ['ticket' => $ticket])->set('body', 'Yes please!')->call('reply');
        $this->assertSame('open', $ticket->fresh()->status);
    }

    public function test_no_email_for_each_message_while_they_are_online(): void
    {
        Notification::fake();
        $this->createShop();
        $this->owner->forceFill(['last_seen_at' => now()])->save();
        $ticket = SupportTicket::open($this->owner, $this->shop, 'Quick one', 'question', 'Hello?');

        $ticket->addMessage($this->admin(), 'Hi, how can we help?', fromAdmin: true);

        Notification::assertSentTo($this->owner, InAppAlert::class);
        Notification::assertNotSentTo($this->owner, TicketReplied::class);
    }

    public function test_shops_see_when_support_is_online(): void
    {
        $this->createShop();
        $ticket = SupportTicket::open($this->owner, $this->shop, 'Help', 'question', 'Hello');

        $this->actingAs($this->owner);
        Volt::test('dashboard.support-ticket', ['ticket' => $ticket])->assertDontSee('Support is online');

        $this->admin()->forceFill(['last_seen_at' => now()])->save();
        Volt::test('dashboard.support-ticket', ['ticket' => $ticket])->assertSee('Support is online');
    }

    public function test_admin_gets_a_popup_for_new_shop_messages(): void
    {
        $this->createShop();
        $this->actingAs($this->admin());
        $component = Volt::test('admin.live-messages');

        $ticket = SupportTicket::open($this->owner, $this->shop, 'Card reader', 'problem', 'It will not connect');

        $component->call('check')->assertDispatched('live-alert', fn ($name, $params) => $params['body'] === 'It will not connect');
        // Not again, and not for the ticket you're already looking at.
        $component->call('check')->assertNotDispatched('live-alert');
        $ticket->addMessage($this->owner, 'Still stuck', fromAdmin: false);
        $component->call('check', $ticket->id)->assertNotDispatched('live-alert');
    }
}
