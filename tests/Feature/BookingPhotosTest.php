<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Staff;
use App\Models\User;
use App\Notifications\NewBookingForShop;
use App\Support\BookingPhotos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Clients adding photos (inspiration) when they book, if the business turns it on. */
class BookingPhotosTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShop();
        Notification::fake();
        Storage::fake(BookingPhotos::DISK);
        // The clock is set to 2027, so Livewire would see fresh uploads as old and tidy them away.
        config(['livewire.temporary_file_upload.cleanup' => false]);
    }

    private function bookingForm()
    {
        return Volt::test('public.shop', ['shop' => $this->shop])
            ->call('selectService', $this->haircut->id)
            ->call('selectDate', '2027-01-06')
            ->call('selectTime', '10:00')
            ->set('name', 'Pat Client')
            ->set('email', 'pat@example.com')
            ->set('phone', '07700 900000');
    }

    public function test_photos_are_off_unless_the_shop_turns_them_on(): void
    {
        $this->bookingForm()->assertDontSee('Add photos')->call('book')->assertHasNoErrors();
        $this->assertNull(Booking::sole()->photos);

        $this->actingAs($this->owner);
        Volt::test('dashboard.settings')->assertSet('booking_photos', false)->set('booking_photos', true)->call('saveRules')->assertHasNoErrors();
        $this->assertTrue($this->shop->fresh()->booking_photos);
    }

    public function test_clients_can_add_photos_which_only_the_team_can_see(): void
    {
        $this->shop->update(['booking_photos' => true]);

        $form = $this->bookingForm()->assertSee('Add photos')
            ->set('newPhotos', [UploadedFile::fake()->image('fade.jpg'), UploadedFile::fake()->image('side.png')])
            ->assertHasNoErrors()
            ->set('newPhotos', [UploadedFile::fake()->image('back.jpg'), UploadedFile::fake()->image('extra.jpg')]);
        $this->assertCount(BookingPhotos::MAX, $form->get('photos'), 'no more than the limit');

        $form->call('removePhoto', 2)->call('book')->assertHasNoErrors();

        $booking = Booking::sole();
        $this->assertCount(2, $booking->photos);
        foreach ($booking->photos as $path) {
            Storage::disk(BookingPhotos::DISK)->assertExists($path);
            $this->assertStringStartsWith("booking-photos/{$this->shop->id}/", $path);
        }

        Notification::assertSentOnDemand(NewBookingForShop::class, function (NewBookingForShop $n) {
            return str_contains($n->toMail(new \stdClass)->render(), '2 photos added');
        });

        // The team sees them, in the calendar and at their private address.
        $this->actingAs($this->owner)->get(BookingPhotos::url($booking, 0))->assertOk();
        $this->get(BookingPhotos::url($booking, 5))->assertNotFound();
        Volt::test('dashboard.calendar')->call('select', $booking->id)->assertSee(BookingPhotos::url($booking, 1));

        // Nobody else does.
        auth()->logout();
        $this->get(BookingPhotos::url($booking, 0))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(BookingPhotos::url($booking, 0))->assertRedirect();   // no business: off to set one up
        $otherOwner = User::factory()->create();
        \App\Models\Shop::factory()->create(['owner_id' => $otherOwner->id]);
        $this->actingAs($otherOwner)->get(BookingPhotos::url($booking, 0))->assertNotFound();
    }

    public function test_team_members_limited_to_their_own_bookings_only_see_their_clients_photos(): void
    {
        $this->shop->update(['booking_photos' => true]);
        $this->bookingForm()->set('newPhotos', [UploadedFile::fake()->image('fade.jpg')])->call('book');
        $booking = Booking::sole();

        $colleague = User::factory()->create();
        Staff::factory()->create(['shop_id' => $this->shop->id, 'user_id' => $colleague->id]);

        $this->actingAs($colleague)->get(BookingPhotos::url($booking, 0))->assertNotFound();

        $this->shop->update(['staff_see_all_bookings' => true]);
        $this->get(BookingPhotos::url($booking, 0))->assertOk();
    }

    public function test_only_images_are_accepted(): void
    {
        $this->shop->update(['booking_photos' => true]);

        $this->bookingForm()
            ->set('newPhotos', [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])->assertHasErrors('newPhotos.0')
            ->set('newPhotos', [UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml')])->assertHasErrors('newPhotos.0')
            ->assertSet('photos', []);
    }

    public function test_photos_are_deleted_after_the_appointment_and_with_the_booking(): void
    {
        $this->shop->update(['booking_photos' => true]);
        $this->bookingForm()->set('newPhotos', [UploadedFile::fake()->image('fade.jpg')])->call('book');
        $booking = Booking::sole();
        $path = $booking->photos[0];

        $this->travel(BookingPhotos::KEEP_DAYS - 2)->days();
        $this->assertSame(0, BookingPhotos::prune());
        Storage::disk(BookingPhotos::DISK)->assertExists($path);

        $this->travel(4)->days();   // the appointment was the day after booking
        $this->assertSame(1, BookingPhotos::prune());
        Storage::disk(BookingPhotos::DISK)->assertMissing($path);
        $this->assertNull($booking->fresh()->photos);

        // Deleting a booking (or the business) takes its photos with it.
        $kept = UploadedFile::fake()->image('a.jpg')->store(BookingPhotos::folder($this->shop->id), BookingPhotos::DISK);
        $booking->forceFill(['photos' => [$kept]])->save();
        $booking->delete();
        Storage::disk(BookingPhotos::DISK)->assertMissing($kept);

        $other = UploadedFile::fake()->image('b.jpg')->store(BookingPhotos::folder($this->shop->id), BookingPhotos::DISK);
        $this->shop->delete();
        Storage::disk(BookingPhotos::DISK)->assertMissing($other);
    }
}
