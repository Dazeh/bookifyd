<?php

namespace Tests\Feature;

use App\Models\CampaignPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Admins making landing pages for businesses in a town or region, e.g. Northern Ireland. */
class CampaignPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_admin' => true])->save();
    }

    public function test_admins_can_add_the_northern_ireland_drafts_and_publish_one(): void
    {
        $this->actingAs($this->admin)->get(route('admin.campaigns'))->assertOk()->assertSee('Add Northern Ireland pages');

        Volt::test('admin.campaigns')->call('addNorthernIreland')->call('addNorthernIreland');   // twice: no copies
        $this->assertSame(count(CampaignPage::northernIrelandStarters()), CampaignPage::count());
        $this->assertTrue(CampaignPage::where('slug', 'cookstown')->exists());
        $belfast = CampaignPage::where('slug', 'belfast')->sole();
        $this->assertFalse($belfast->is_published);

        // Drafts: admins can preview, nobody else can see them.
        $this->get('/in/belfast')->assertOk()->assertSee('Draft: only admins')->assertSee('noindex', false);
        auth()->logout();
        $this->get('/in/belfast')->assertNotFound();

        $this->actingAs($this->admin);
        Volt::test('admin.campaigns')->call('edit', $belfast->id)
            ->set('seoTitle', 'Salon booking software in Belfast')
            ->set('isPublished', true)
            ->call('save')->assertHasNoErrors();
        auth()->logout();

        $this->get('/in/belfast')->assertOk()
            ->assertSee('<title>Salon booking software in Belfast</title>', false)
            ->assertSee('Online booking for salons and barbers in Belfast')
            ->assertSee('Priced in pounds')
            ->assertDontSee('noindex', false)
            ->assertCookie(CampaignPage::COOKIE);
        $this->get(route('sitemap'))->assertSee(url('/in/belfast'))->assertDontSee(url('/in/derry'));
    }

    public function test_views_are_counted_and_sign_ups_are_credited_to_the_page(): void
    {
        $page = CampaignPage::create(['slug' => 'newry', 'area' => 'Newry', 'headline' => 'Booking in Newry', 'intro' => 'Hello Newry.', 'is_published' => true]);

        $this->get('/in/newry', ['Accept' => 'text/html', 'Accept-Language' => 'en-GB'])->assertOk();
        $this->assertSame(1, $page->fresh()->views);

        $owner = User::factory()->create();
        $this->actingAs($owner);
        \Livewire\Livewire::withCookie(CampaignPage::COOKIE, (string) $page->id);
        Volt::test('onboarding.create-shop')
            ->set('name', 'Newry Cuts')
            ->call('create')
            ->assertHasNoErrors();

        $this->assertSame($page->id, $owner->ownedShops()->sole()->campaign_page_id);
        $this->assertSame(1, $page->shops()->count());
    }

    public function test_addresses_must_be_unique_and_tidy(): void
    {
        CampaignPage::create(['slug' => 'bangor', 'area' => 'Bangor', 'headline' => 'x', 'intro' => 'y']);
        $this->actingAs($this->admin);

        Volt::test('admin.campaigns')->call('create')
            ->set('area', 'Bangor')->set('headline', 'Hi')->set('intro', 'There')
            ->call('save')->assertHasErrors('slug');

        Volt::test('admin.campaigns')->call('create')
            ->set('area', 'Derry~Londonderry')->assertSet('slug', 'derry')
            ->set('slug', 'Derry City')->set('headline', 'Hi')->set('intro', 'There')
            ->call('save')->assertHasNoErrors();
        $this->assertTrue(CampaignPage::where('slug', 'derry-city')->exists());
    }

    public function test_the_sitemap_updates_straight_away_when_a_page_is_unpublished(): void
    {
        $page = CampaignPage::create(['slug' => 'omagh', 'area' => 'Omagh', 'headline' => 'x', 'intro' => 'y', 'is_published' => true]);
        $this->get(route('sitemap'))->assertSee(url('/in/omagh'));

        $this->actingAs($this->admin);
        Volt::test('admin.campaigns')->call('togglePublished', $page->id);
        $this->get(route('sitemap'))->assertDontSee(url('/in/omagh'));
    }

    public function test_other_people_cannot_reach_the_admin_page(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.campaigns'))->assertNotFound();
    }
}
