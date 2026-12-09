<?php

namespace Tests\Feature;

use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\TicketReceived;
use App\Notifications\TicketReplied;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Businesses asking us for help, and the notifications bell. */
class SupportTicketsTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_a_business_opens_a_ticket_and_we_reply(): void
    {
        Notification::fake();
        $this->createShop();
        $admin = $this->admin();

        $this->actingAs($this->owner);
        Volt::test('dashboard.support')
            ->set('subject', 'Deposits not showing')
            ->set('category', 'problem')
            ->set('body', 'I switched deposits on but clients are not asked for one.')
            ->call('create')
            ->assertRedirect();

        $ticket = SupportTicket::sole();
        $this->assertSame([$this->shop->id, $this->owner->id, 'open'], [$ticket->shop_id, $ticket->user_id, $ticket->status]);
        Notification::assertSentTo($admin, TicketReceived::class);

        // We reply from admin: they get an email and a notification, and it's their turn.
        $this->actingAs($admin);
        Volt::test('admin.ticket', ['ticket' => $ticket])->set('body', 'Thanks! Have you connected Stripe yet?')->call('reply');
        $this->assertSame('answered', $ticket->fresh()->status);
        Notification::assertSentTo($this->owner, TicketReplied::class);
        Notification::assertSentTo($this->owner, \App\Notifications\InAppAlert::class, fn ($n) => $n->extra === ['ticket_id' => $ticket->id]);

        // They reply back, and it's waiting for us again.
        $this->actingAs($this->owner);
        Volt::test('dashboard.support-ticket', ['ticket' => $ticket])->set('body', 'Ah, no. Doing that now.')->call('reply');
        $this->assertSame('open', $ticket->fresh()->status);
        $this->assertSame(3, $ticket->messages()->count());

        $this->get(route('dashboard.support.show', $ticket))->assertOk()->assertSee('Have you connected Stripe yet?');
        $this->actingAs($admin)->get(route('admin.tickets'))->assertOk()->assertSee('Deposits not showing');
    }

    public function test_tickets_are_private_to_their_business(): void
    {
        $this->createShop();
        $ticket = SupportTicket::open($this->owner, $this->shop, 'Help', 'question', 'Hello');

        $stranger = User::factory()->create();
        $other = \App\Models\Shop::factory()->create(['owner_id' => $stranger->id]);
        $this->actingAs($stranger)->withSession(['current_shop_id' => $other->id])
            ->get(route('dashboard.support.show', $ticket))->assertNotFound();

        // Not for non-admins in admin.
        $this->get(route('admin.tickets.show', $ticket))->assertNotFound();
    }

    public function test_the_bell_collects_bookings_and_replies(): void
    {
        // The bell mustn't wait for the queue: with no worker running, replies still show.
        config(['queue.default' => 'database']);
        $this->createShop();

        app(BookingService::class)->book($this->shop, $this->haircut, $this->barber,
            CarbonImmutable::parse('2027-01-06 10:00', 'Europe/London'), ['name' => 'Pat Kelly', 'email' => 'pat@example.com']);

        $ticket = SupportTicket::open($this->owner, $this->shop, 'Help', 'question', 'Hello');
        $ticket->addMessage($this->admin(), 'Here you go.', fromAdmin: true);

        $this->assertSame(2, $this->owner->unreadNotifications()->count());
        $this->assertSame('New booking: Pat Kelly', $this->owner->notifications()->oldest()->first()->data['title']);

        $this->actingAs($this->owner);
        $this->get(route('dashboard'))->assertOk()->assertSee('2 unread');

        // Opening the ticket reads its notification.
        $this->get(route('dashboard.support.show', $ticket))->assertOk();
        $this->assertSame(1, $this->owner->unreadNotifications()->count());

        $page = Volt::test('dashboard.notifications')->assertSee('New booking: Pat Kelly');
        $page->call('markAllRead');
        $this->assertSame(0, $this->owner->unreadNotifications()->count());

        $id = $this->owner->notifications()->first()->id;
        $page->call('open', $id)->assertRedirect();
    }

    public function test_new_notifications_pop_up_while_the_dashboard_is_open(): void
    {
        $this->createShop();
        $this->actingAs($this->owner);
        \App\Support\Alerts::forShop($this->shop, 'Before the page opened');

        $this->travel(5)->seconds();
        $alerts = Volt::test('dashboard.live-alerts');
        $alerts->call('check')->assertNotDispatched('live-alert')->assertDispatched('alerts-count', count: 1);

        $this->travel(5)->seconds();
        \App\Support\Alerts::forShop($this->shop, 'New booking: Pat', 'Haircut with Jo', route('dashboard.calendar'));
        \App\Support\Alerts::forShop(\App\Models\Shop::factory()->create(), 'Another business');   // not theirs

        $alerts->call('check')
            ->assertDispatched('live-alert', title: 'New booking: Pat', body: 'Haircut with Jo')
            ->assertDispatched('alerts-count', count: 2);

        // Shown once only.
        $alerts->call('check')->assertNotDispatched('live-alert');

        // Clicking it reads it.
        $id = $this->owner->notifications()->where('data->title', 'New booking: Pat')->value('id');
        $alerts->call('read', $id);
        $this->assertSame(1, $this->owner->unreadNotifications()->count());
    }
}
