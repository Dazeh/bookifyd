<?php

namespace Tests\Feature;

use App\Notifications\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ContactAndErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_missing_page_shows_the_branded_404(): void
    {
        $this->get('/no-such-page')->assertNotFound()
            ->assertSee("This page isn't booked in.", false)
            ->assertSee('Contact us')
            ->assertSee(route('explore'), false);
    }

    public function test_a_server_error_shows_the_friendly_page_without_any_details(): void
    {
        config(['app.debug' => false]);
        \Illuminate\Support\Facades\Route::get('/_boom', fn () => throw new \RuntimeException('secret database detail'));

        $this->get('/_boom')
            ->assertStatus(500)
            ->assertSee("We'll be right back.", false)
            ->assertSee('Try again')
            ->assertDontSee('secret database detail');
    }

    public function test_maintenance_shows_the_same_friendly_page(): void
    {
        config(['app.debug' => false]);
        \Illuminate\Support\Facades\Route::get('/_down', fn () => abort(503));

        $this->get('/_down')->assertStatus(503)->assertSee("We'll be right back.", false);
    }

    public function test_the_contact_form_emails_the_support_inbox(): void
    {
        Notification::fake();
        config(['platform.support_email' => 'help@example.com']);

        $this->get(route('contact'))->assertOk()->assertSee('Get in touch')->assertSee('help@example.com');

        Volt::test('public.contact')
            ->call('send')->assertHasErrors(['name', 'email', 'topic', 'message'])
            ->set('name', 'Pat Murphy')->set('email', 'Pat@Example.com')->set('topic', 'business')
            ->set('message', "Hi there,\n\nCan I import my clients from my old system?")
            ->call('send')->assertHasNoErrors()->assertSet('sent', true)->assertSee('Message sent');

        Notification::assertSentOnDemand(ContactMessage::class, function ($n, $channels, AnonymousNotifiable $to) {
            $mail = $n->toMail($to);

            return $to->routes['mail'] === 'help@example.com'
                && $mail->replyTo === [['pat@example.com', 'Pat Murphy']]
                && str_contains($mail->subject, 'I run a business')
                && in_array('Can I import my clients from my old system?', $mail->introLines, true);
        });
    }

    public function test_bots_and_floods_are_turned_away(): void
    {
        Notification::fake();
        config(['platform.support_email' => 'help@example.com']);

        // The hidden field filled in: looks sent, goes nowhere.
        Volt::test('public.contact')->set('name', 'Bot')->set('email', 'bot@example.com')->set('topic', 'other')
            ->set('message', 'Buy cheap things now please')->set('website', 'http://spam.example')
            ->call('send')->assertSet('sent', true);
        Notification::assertNothingSent();

        foreach (range(1, 4) as $i) {
            Volt::test('public.contact')->set('name', 'Pat')->set('email', 'pat@example.com')->set('topic', 'other')->set('message', 'A real question here')->call('send');
        }
        Volt::test('public.contact')->set('name', 'Pat')->set('email', 'pat@example.com')->set('topic', 'other')->set('message', 'A real question here')
            ->call('send')->assertHasErrors('message');
    }

    public function test_booking_questions_point_to_the_salon(): void
    {
        Volt::test('public.contact')->set('topic', 'booking')->assertSee('confirmation email');
        $this->get(route('contact', ['topic' => 'booking']))->assertSee('the salon can help best');
    }
}
