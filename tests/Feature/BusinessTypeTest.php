<?php

namespace Tests\Feature;

use App\Models\BusinessType;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Platform admins manage the types of business shops choose from. */
class BusinessTypeTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop(['business_type' => 'barber']);
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    public function test_admins_add_and_edit_types(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('admin.business-types'))->assertOk()->assertSee('Unisex salon')->assertSee('nail technicians');

        Volt::test('admin.business-types')->call('create')
            ->set('name', 'Lash & brow studio')->set('staff_noun', 'Lash Technician')
            ->call('save')->assertHasNoErrors();

        $lash = BusinessType::where('name', 'Lash & brow studio')->sole();
        $this->assertSame('lash_brow_studio', $lash->key);
        $this->assertSame('Lash & brow studios', $lash->plural);   // made from the name
        $this->assertSame('lash technician', $lash->staff_noun);

        // Offered straight away, at sign-up and in search.
        $this->assertArrayHasKey('lash_brow_studio', BusinessType::names());
        $this->get(route('explore'))->assertSee('Lash &amp; brow studio', false);

        Volt::test('admin.business-types')->call('edit', $lash->id)->set('plural', 'Lash bars')->call('save');
        $this->assertSame('Lash bars', BusinessType::plurals()['lash_brow_studio']);

        // A shop of that type uses its wording.
        $this->shop->update(['business_type' => 'lash_brow_studio']);
        $this->assertSame('lash technician', $this->shop->fresh()->staffNoun());
        $this->assertSame('Lash & brow studio', $this->shop->fresh()->typeName());

        Volt::test('admin.business-types')->call('create')->set('name', 'Barbershop')->call('save')->assertHasErrors('name');
    }

    public function test_hidden_types_leave_sign_up_but_shops_keep_them(): void
    {
        $unisex = BusinessType::where('key', 'unisex')->sole();
        $this->shop->update(['business_type' => 'unisex']);

        $this->actingAs($this->admin);
        Volt::test('admin.business-types')->call('toggle', $unisex->id);
        $this->assertFalse($unisex->fresh()->is_active);

        $this->assertArrayNotHasKey('unisex', BusinessType::names());
        $this->get(route('home'))->assertDontSee('Unisex salons');
        $this->assertSame('Unisex salon', $this->shop->fresh()->typeName());

        // Their own settings still show it, and saving keeps it.
        $this->actingAs($this->owner);
        Volt::test('dashboard.settings')->assertSee('Unisex salon')->call('saveProfile')->assertHasNoErrors();
        $this->assertSame('unisex', $this->shop->fresh()->business_type);

        // New businesses can't pick it.
        $this->actingAs(User::factory()->create());
        Volt::test('onboarding.create-shop')->assertDontSee('Unisex salon')
            ->set('name', 'New Place')->set('business_type', 'unisex')->call('create')->assertHasErrors('business_type');
    }

    public function test_removing_a_type_moves_its_shops(): void
    {
        $unisex = BusinessType::where('key', 'unisex')->sole();
        $this->shop->update(['business_type' => 'unisex']);
        $other = Shop::factory()->create(['business_type' => 'unisex']);
        $hair = BusinessType::where('key', 'hair_salon')->sole();

        $this->actingAs($this->admin);
        Volt::test('admin.business-types')->call('confirmRemove', $unisex->id)
            ->assertSee('2 shops use this type')
            ->set('moveTo', (string) $hair->id)->call('remove')->assertHasNoErrors();

        $this->assertNull(BusinessType::find($unisex->id));
        $this->assertSame('hair_salon', $this->shop->fresh()->business_type);
        $this->assertSame('hair_salon', $other->fresh()->business_type);

        // One with no shops just goes.
        $beauty = BusinessType::where('key', 'beauty')->sole();
        Volt::test('admin.business-types')->call('confirmRemove', $beauty->id)->assertSee('No shops use it')->call('remove');
        $this->assertNull(BusinessType::find($beauty->id));
    }

    public function test_types_can_be_reordered_and_one_must_stay(): void
    {
        $this->actingAs($this->admin);
        $nails = BusinessType::where('key', 'nail_salon')->sole();

        Volt::test('admin.business-types')->call('move', $nails->id, -1)->call('move', $nails->id, -1);
        $this->assertSame('nail_salon', array_key_first(BusinessType::names()));

        BusinessType::where('key', '!=', 'barber')->update(['is_active' => false]);
        \Illuminate\Support\Facades\Cache::forget('business-types');
        Volt::test('admin.business-types')->call('toggle', BusinessType::where('key', 'barber')->value('id'));
        $this->assertTrue(BusinessType::where('key', 'barber')->value('is_active'));
    }

    public function test_only_owner_admins_manage_types(): void
    {
        $this->actingAs($this->owner)->get(route('admin.business-types'))->assertNotFound();   // the admin area doesn't reveal itself
    }
}
