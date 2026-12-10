<?php

namespace Tests\Feature;

use App\Notifications\ShopEnquiry;
use App\Services\DemoData;
use App\Support\ShopSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Website builder sections: Numbers & awards, Gift vouchers and the Enquiry form. */
class NewSectionsTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop(['name' => 'Glow Studio', 'email' => 'hello@glow.test', 'phone' => '028 9000 0000', 'is_published' => true]);
        $this->actingAs($this->owner);
    }

    private function sectionIndex($builder, string $type): int
    {
        return collect($builder->get('site')['sections'])->search(fn ($s) => $s['type'] === $type);
    }

    public function test_numbers_and_awards_show_the_figures_awards_and_star_rating(): void
    {
        $builder = Volt::test('dashboard.website')->assertSee('Need a hand with your website?')->assertSee(route('dashboard.support'))->call('add', 'stats');
        $i = $this->sectionIndex($builder, 'stats');
        $id = $builder->get('site')['sections'][$i]['id'];

        // Nothing filled in and no reviews yet: the section stays off the page.
        $builder->call('publish');
        $this->get($this->shop->bookingUrl())->assertDontSee('Years in business');

        $builder->call('addItem', $id, 'items')->call('addItem', $id, 'items')
            ->set("site.sections.$i.settings.items.0.value", '12')
            ->set("site.sections.$i.settings.items.0.label", 'Years in business')
            ->set("site.sections.$i.settings.items.1.value", '')   // half filled: not shown
            ->set("site.sections.$i.settings.items.1.label", 'Half done')
            ->call('addItem', $id, 'awards')
            ->set("site.sections.$i.settings.awards.0.text", 'Hair Awards finalist 2025')
            ->call('publish');

        $this->get($this->shop->bookingUrl())
            ->assertSee('Years in business')->assertSee('Hair Awards finalist 2025')
            ->assertDontSee('Half done')->assertDontSee('reviews</dt>', false);

        // With enough reviews, the star rating leads.
        app(DemoData::class)->fill($this->shop);
        $rating = $this->shop->rating();
        $this->assertGreaterThanOrEqual(ShopSite::STATS_MIN_REVIEWS, $rating['count']);
        $this->get($this->shop->bookingUrl())->assertSeeInOrder([number_format($rating['average'], 1), 'from '.$rating['count'].' reviews', 'Years in business']);
    }

    public function test_gift_vouchers_show_the_amounts_and_a_safe_buy_link(): void
    {
        $builder = Volt::test('dashboard.website')->call('add', 'vouchers');
        $i = $this->sectionIndex($builder, 'vouchers');

        $builder->set("site.sections.$i.settings.amounts", '50, £25, 0, 100.50, 25')
            ->set("site.sections.$i.settings.link", 'javascript:alert(1)')
            ->call('publish');

        $this->get($this->shop->bookingUrl())
            ->assertSeeInOrder(['£25', '£50', '£100.50'])
            ->assertDontSee('javascript:alert', false)
            ->assertSee('028 9000 0000')   // no link: call or ask in person
            ->assertDontSee('Buy a voucher');

        $builder->set("site.sections.$i.settings.link", 'glow.test/vouchers')->call('publish');
        $this->get($this->shop->bookingUrl())->assertSee('href="https://glow.test/vouchers"', false)->assertSee('Buy a voucher');

        $this->assertSame([2500, 5000, 10050], ShopSite::voucherAmounts(['settings' => ['amounts' => '50, £25, 0, 100.50, 25']]));
    }

    public function test_an_enquiry_is_emailed_to_the_shop(): void
    {
        Notification::fake();
        $builder = Volt::test('dashboard.website')->call('add', 'enquiry')->assertSee('Enquiries are emailed to hello@glow.test');
        $builder->call('publish');
        $this->get($this->shop->bookingUrl())->assertSee('Get in touch')->assertSee('Send enquiry');

        auth()->logout();
        Volt::test('public.enquiry', ['shop' => $this->shop])
            ->set('name', 'Aoife Byrne')->set('email', 'Aoife@Example.com')->set('phone', '07700 900123')
            ->set('date', '2027-06-12')->set('message', 'Bridal hair for me and three bridesmaids, please.')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Thanks, Aoife!');

        Notification::assertSentOnDemand(ShopEnquiry::class, function (ShopEnquiry $n, array $channels, object $notifiable) {
            $mail = $n->toMail($notifiable);

            return $notifiable->routes['mail'] === 'hello@glow.test'
                && $n->email === 'aoife@example.com'
                && $mail->replyTo[0][0] === 'aoife@example.com'
                && str_contains(implode(' ', $mail->introLines), 'Saturday 12 June 2027');
        });
        Notification::assertSentTo($this->owner, \App\Notifications\InAppAlert::class, fn ($alert) => $alert->title === 'New enquiry from Aoife Byrne');
    }

    public function test_enquiries_are_checked_and_bots_and_previews_send_nothing(): void
    {
        Notification::fake();
        auth()->logout();

        Volt::test('public.enquiry', ['shop' => $this->shop])
            ->set('email', 'not-an-email')->set('message', 'Hi')->set('date', '2020-01-01')
            ->call('send')
            ->assertHasErrors(['name', 'email', 'message', 'date']);

        // A bot filling the hidden box is thanked, but nothing is sent.
        Volt::test('public.enquiry', ['shop' => $this->shop])
            ->set('name', 'Bot')->set('email', 'bot@example.com')->set('message', 'Buy cheap followers now!!')->set('website', 'spam.example')
            ->call('send')->assertSet('sent', true);

        // The builder's preview never sends.
        Volt::test('public.enquiry', ['shop' => $this->shop, 'preview' => true])
            ->set('name', 'Owner')->set('email', 'owner@example.com')->set('message', 'Just trying it out.')
            ->call('send')->assertSet('sent', false);

        Notification::assertNothingSent();
    }

    public function test_the_enquiry_form_is_hidden_without_an_email_to_send_to(): void
    {
        $this->shop->forceFill(['email' => null])->save();
        $this->owner->forceFill(['email' => ''])->save();

        $builder = Volt::test('dashboard.website')->call('add', 'enquiry')->assertSee('so enquiries have somewhere to go');
        $builder->call('publish');
        $this->get($this->shop->bookingUrl())->assertDontSee('Send enquiry');
    }

    public function test_the_shop_header_has_a_menu_for_smaller_screens(): void
    {
        $this->get($this->shop->bookingUrl())
            ->assertSee('aria-label="Menu"', false)
            ->assertSee('id="site-menu"', false)
            ->assertSeeInOrder(['id="site-menu"', 'tel:028 9000 0000'], false);   // the phone number is in the menu too
    }
}
