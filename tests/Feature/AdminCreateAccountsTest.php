<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use App\Notifications\AccountCreated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Admins making accounts and shops for people. */
class AdminCreateAccountsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->admin = User::factory()->create(['email' => 'admin@example.com']);
        $this->admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($this->admin);
    }

    public function test_admins_can_add_a_user_who_is_emailed_a_link_to_choose_a_password(): void
    {
        $this->get(route('admin.users'))->assertOk()->assertSee('Add user')->assertSee('Add shop');

        Volt::test('admin.users')->set('newName', 'Jo Bloggs')->set('newEmail', 'jo@example.com')->call('addUser')
            ->assertHasNoErrors()->assertRedirect();

        $jo = User::where('email', 'jo@example.com')->sole();
        $this->assertFalse($jo->is_admin);
        Notification::assertSentTo($jo, AccountCreated::class, function (AccountCreated $n) use ($jo) {
            $this->assertStringContainsString('Choose your password', $n->toMail($jo)->render());

            return Password::broker()->tokenExists($jo, $n->token);
        });

        Volt::test('admin.users')->set('newName', 'Again')->set('newEmail', 'jo@example.com')->call('addUser')->assertHasErrors('newEmail');
        Volt::test('admin.users')->set('newName', 'Quiet')->set('newEmail', 'quiet@example.com')->set('sendWelcome', false)->call('addUser');
        Notification::assertNotSentTo(User::where('email', 'quiet@example.com')->sole(), AccountCreated::class);
    }

    public function test_admins_can_set_up_a_shop_for_a_new_owner(): void
    {
        Volt::test('onboarding.create-shop')->set('step', 5)->assertSee('Admin options')
            ->set('name', 'Fresh Cuts')->set('owner_email', 'sam@example.com')->call('create')->assertHasErrors('owner_name')
            ->set('owner_name', 'Sam Owner')->call('create')->assertHasNoErrors()->assertRedirect();

        $shop = Shop::where('name', 'Fresh Cuts')->sole();
        $sam = User::where('email', 'sam@example.com')->sole();
        $this->assertSame($sam->id, $shop->owner_id);
        $this->assertSame($sam->id, $shop->staff()->sole()->user_id, 'the owner, not the admin, joins the team');
        Notification::assertSentTo($sam, AccountCreated::class, fn (AccountCreated $n) => $n->shopName === 'Fresh Cuts');
        $this->assertTrue($sam->canAccessShop($shop));
    }

    public function test_admins_can_set_up_a_shop_for_an_existing_user(): void
    {
        $pat = User::factory()->create(['email' => 'pat@example.com']);

        Volt::test('onboarding.create-shop')->set('name', 'Pat Nails')->set('owner_email', 'PAT@example.com')->call('create')->assertHasNoErrors();

        $this->assertSame($pat->id, Shop::where('name', 'Pat Nails')->sole()->owner_id);
        Notification::assertNothingSent();
    }

    public function test_others_cannot_choose_an_owner_or_add_users(): void
    {
        $this->actingAs($someone = User::factory()->create());

        Volt::test('onboarding.create-shop')->assertDontSee('Admin options')
            ->set('name', 'My Shop')->set('owner_email', 'victim@example.com')->set('owner_name', 'Victim')->call('create');
        $this->assertSame($someone->id, Shop::where('name', 'My Shop')->sole()->owner_id);
        $this->assertFalse(User::where('email', 'victim@example.com')->exists());

        $this->get(route('admin.users'))->assertNotFound();   // admin pages don't admit they exist
    }

    public function test_a_demo_built_by_an_admin_can_be_handed_to_a_new_owner(): void
    {
        Volt::test('onboarding.create-shop')->set('name', 'Show Cuts')->set('demo', true)->call('create');
        $shop = Shop::where('name', 'Show Cuts')->sole();
        $staff = $shop->staff()->sole();
        $this->assertSame($this->admin->id, $staff->user_id);
        $bookings = $staff->bookings()->count();

        $this->get(route('admin.shops.show', $shop))->assertOk()->assertSee('Change owner');
        Volt::test('admin.shop', ['shop' => $shop])
            ->set('newOwnerEmail', 'admin@example.com')->call('changeOwner')->assertHasErrors('newOwnerEmail')
            ->set('newOwnerEmail', 'kim@example.com')->call('changeOwner')->assertHasErrors('newOwnerName')
            ->set('newOwnerName', 'Kim Real')->call('changeOwner')->assertHasNoErrors();

        $kim = User::where('email', 'kim@example.com')->sole();
        $shop->refresh();
        $this->assertSame($kim->id, $shop->owner_id);
        $this->assertSame('kim@example.com', $shop->email);
        $this->assertSame([$kim->id, 'Kim Real'], [$staff->fresh()->user_id, $staff->fresh()->name]);
        $this->assertSame($bookings, $staff->fresh()->bookings()->count(), 'the bookings go with the team place');
        $this->assertFalse($shop->staff()->where('user_id', $this->admin->id)->exists());
        Notification::assertSentTo($kim, AccountCreated::class);
        $this->assertTrue(\App\Models\ActivityLog::where('shop_id', $shop->id)->where('description', 'like', '%Kim Real%')->exists());
    }

    public function test_the_old_owner_can_stay_on_the_team(): void
    {
        Volt::test('onboarding.create-shop')->set('name', 'Team Cuts')->call('create');
        $shop = Shop::where('name', 'Team Cuts')->sole();
        $pat = User::factory()->create(['email' => 'pat@example.com']);

        Volt::test('admin.shop', ['shop' => $shop])->set('newOwnerEmail', 'pat@example.com')->set('passTeamPlace', false)->call('changeOwner');

        $this->assertSame($pat->id, $shop->fresh()->owner_id);
        $this->assertTrue($shop->staff()->where('user_id', $this->admin->id)->exists());
        Notification::assertNothingSent();
    }
}
