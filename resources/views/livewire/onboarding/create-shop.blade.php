<?php

use App\Models\Shop;
use App\Models\WorkingHour;
use App\Support\CurrentShop;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Title('Set up your business')] class extends Component {
    public string $name = '';
    public string $business_type = 'barber';
    public string $phone = '';
    public string $address_line1 = '';
    public string $city = '';
    public string $postcode = '';
    public bool $i_work_here = true;
    public string $template = 'barber';

    /** Starter menus so a new shop can take bookings in minutes. */
    private const TEMPLATES = [
        'barber' => [
            'Haircuts' => [['Haircut', 30, 1800], ['Skin fade', 45, 2200], ['Buzz cut', 20, 1200], ['Kids cut (under 12)', 30, 1400]],
            'Beard' => [['Beard trim', 20, 1200], ['Hot towel shave', 30, 2000], ['Haircut & beard trim', 50, 2800]],
        ],
        'hair_salon' => [
            'Cut & style' => [['Ladies cut & blow dry', 60, 4500], ['Blow dry', 45, 3000], ['Gents cut', 30, 2200]],
            'Colour' => [['Root tint', 90, 5500], ['Full head highlights', 150, 9500], ['Toner', 30, 2500]],
        ],
        'nail_salon' => [
            'Manicures' => [['Classic manicure', 30, 2000], ['Gel manicure', 45, 2800], ['Gel removal', 20, 1000]],
            'Pedicures' => [['Classic pedicure', 45, 2800], ['Gel pedicure', 60, 3500]],
            'Extensions & art' => [['Acrylic full set', 75, 3800], ['Acrylic infills', 60, 3000], ['BIAB overlay', 60, 3500], ['Nail art (per nail)', 10, 300]],
        ],
        'none' => [],
    ];

    /** Suggest the matching starter menu when they pick their type of business. */
    public function updatedBusinessType(string $type): void
    {
        if (isset(self::TEMPLATES[$type])) {
            $this->template = $type;
        }
    }

    /** Owner admins can pause new businesses signing up (admin → Settings). Admins can still create shops. */
    public function closed(): bool
    {
        return ! config('platform.signups_open') && ! Auth::user()?->is_admin;
    }

    public function create(): void
    {
        abort_if($this->closed(), 403, "We're not taking new businesses right now.");

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'business_type' => ['required', 'in:'.implode(',', array_keys(Shop::BUSINESS_TYPES))],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'postcode' => ['nullable', 'string', 'max:20'],
            'template' => ['required', 'in:'.implode(',', array_keys(self::TEMPLATES))],
        ]);

        $user = Auth::user();

        $shop = DB::transaction(function () use ($validated, $user) {
            $shop = new Shop(collect($validated)->except('template')->all());
            $shop->slug = Shop::uniqueSlug($validated['name']);
            $shop->email = $user->email;
            $shop->owner_id = $user->id;
            $shop->save();

            // Default opening hours: Tue–Sat 9–5:30 (most barbers close Sun/Mon); edit in Opening hours.
            foreach ([1, 2, 3, 4, 5, 6] as $dow) {
                WorkingHour::create(['shop_id' => $shop->id, 'day_of_week' => $dow, 'starts_at' => '09:00', 'ends_at' => $dow === 6 ? '16:00' : '17:30']);
            }

            $staff = collect();
            if ($this->i_work_here) {
                $staff->push($shop->staff()->create([
                    'name' => $user->name,
                    'email' => $user->email,
                    'user_id' => $user->id,
                    'role' => 'manager',
                    'title' => ucfirst($shop->staffNoun()),
                ]));
            }

            $sort = 0;
            foreach (self::TEMPLATES[$validated['template']] as $categoryName => $services) {
                $category = $shop->serviceCategories()->create(['name' => $categoryName, 'sort_order' => $sort++]);
                foreach ($services as $i => [$svcName, $duration, $price]) {
                    $service = $shop->services()->create([
                        'service_category_id' => $category->id,
                        'name' => $svcName,
                        'duration_minutes' => $duration,
                        'price' => $price,
                        'sort_order' => $i,
                    ]);
                    $service->staff()->sync($staff->pluck('id'));
                }
            }

            return $shop;
        });

        CurrentShop::set($shop);

        session()->flash('status', 'Your business is set up! Check your services, team and hours, then publish your website.');

        // With billing on, the next step is adding a card to start the free trial.
        $this->redirectRoute($shop->isSubscribed() ? 'dashboard' : 'dashboard.billing', navigate: true);
    }
}; ?>

<div class="mx-auto max-w-2xl">
    <flux:heading size="xl">Set up your business</flux:heading>
    <flux:subheading>It takes about a minute. You can change everything later.</flux:subheading>

    @if ($this->closed())
        <flux:callout icon="pause-circle" variant="warning" class="mt-8" heading="We're not taking new businesses right now">
            <flux:callout.text>
                Please check back soon.
                @if (config('platform.support_email'))
                    Questions? Email <flux:link href="mailto:{{ config('platform.support_email') }}">{{ config('platform.support_email') }}</flux:link>.
                @endif
            </flux:callout.text>
        </flux:callout>
    @else
    <form wire:submit="create" class="mt-8 space-y-6">
        <flux:input wire:model="name" label="Business name" placeholder="e.g. Sharp Fade Barbers" required autofocus />

        <flux:radio.group wire:model.live="business_type" label="Type of business" variant="cards" class="grid grid-cols-2 sm:grid-cols-3">
            @foreach (Shop::BUSINESS_TYPES as $value => $label)
                <flux:radio :value="$value" :label="$label" />
            @endforeach
        </flux:radio.group>

        <div class="grid gap-6 sm:grid-cols-2">
            <flux:input wire:model="phone" label="Phone" type="tel" />
            <flux:input wire:model="address_line1" label="Street address" />
            <flux:input wire:model="city" label="Town / city" />
            <flux:input wire:model="postcode" label="Postcode" />
        </div>

        <flux:select wire:model="template" label="Start with a service menu">
            <flux:select.option value="barber">Barbershop menu (haircuts, fades, beards)</flux:select.option>
            <flux:select.option value="hair_salon">Hair salon menu (cut, colour, styling)</flux:select.option>
            <flux:select.option value="nail_salon">Nail salon menu (manicures, pedicures, extensions)</flux:select.option>
            <flux:select.option value="none">Start empty</flux:select.option>
        </flux:select>

        <flux:checkbox wire:model="i_work_here" label="I take appointments myself" description="Adds you to the team so customers can book with you." />

        <flux:button type="submit" variant="primary">Create business</flux:button>
    </form>
    @endif
</div>
