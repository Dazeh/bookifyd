<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use App\Services\Importer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Bringing clients and bookings across from another system's CSV export. */
class ImportTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private function csv(string $content): UploadedFile
    {
        // Livewire clears out uploads "older" than a day, which, with the clock at 2027, is every one.
        config(['livewire.temporary_file_upload.cleanup' => false]);
        $file = UploadedFile::fake()->create('export.csv', 1, 'text/csv');
        file_put_contents($file->getRealPath(), $content);

        return $file;
    }

    public function test_clients_are_imported_and_matched_to_existing_ones(): void
    {
        $this->createShop();
        Customer::forceCreate(['shop_id' => $this->shop->id, 'name' => 'Pat Kelly', 'email' => 'pat@example.com', 'phone' => null]);
        $this->actingAs($this->owner);

        $file = "\xEF\xBB\xBFFirst Name,Last Name,Email,Mobile Number,Notes,Accepts Marketing\n"
            ."Pat,Kelly,PAT@example.com,07700 900123,,no\n"
            ."Sam,Doyle,sam@example.com,+44 7700 900456,Likes a skin fade,yes\n"
            ."Sam,Doyle,,07700900456,,\n"
            .",,,,,\n"
            ."Alex,Byrne,not-an-email,,,\n";

        $page = Volt::test('dashboard.import')->upload('file', [$this->csv($file)]);
        $page->assertHasNoErrors();

        $this->assertSame(['name' => '', 'first_name' => '0', 'last_name' => '1', 'email' => '2', 'phone' => '3', 'notes' => '4', 'marketing' => '5'], $page->get('mapping'));
        $preview = $page->instance()->preview;
        $this->assertSame([2, 1], [$preview['created'], $preview['updated']]);
        $this->assertSame(1, Customer::count(), 'The preview saves nothing.');

        $page->call('import');

        $this->assertSame(3, Customer::where('shop_id', $this->shop->id)->count());
        $this->assertSame('07700 900123', Customer::where('email', 'pat@example.com')->value('phone'));
        $sam = Customer::where('email', 'sam@example.com')->first();
        $this->assertSame('Likes a skin fade', $sam->notes);
        $this->assertTrue($sam->marketing_opt_in);
        $this->assertSame('Alex Byrne', Customer::whereNull('email')->value('name'));
        $this->assertSame([], Storage::disk('local')->files("imports/{$this->shop->id}"), 'The upload is deleted afterwards.');
        $this->assertDatabaseHas('activity_log', ['shop_id' => $this->shop->id, 'event' => 'shop.imported']);
    }

    public function test_bookings_are_imported_with_their_services_team_and_clients(): void
    {
        Notification::fake();
        $this->createShop();
        $this->actingAs($this->owner);

        $file = "Date,Time,Client,Email,Service,Staff,Duration,Price,Status\n"
            ."20/12/2026,10:30,Pat Kelly,pat@example.com,Mens haircut,Jo Smith,45,£25.00,Completed\n"
            ."21/12/2026,2:15 PM,Sam Doyle,,Mens haircut,Jo Smith,,,Cancelled\n"
            ."22/12/2026,11:00,Lee,,Mens haircut,Jo Smith,,,no show\n"
            ."12/01/2027,09:00,Pat Kelly,pat@example.com,Mens haircut,Jo Smith,,,Booked\n"
            ."12/01/2027,09:00,Pat Kelly,pat@example.com,Mens haircut,Jo Smith,,,Booked\n"
            ."13/01/2027,09:00,Pat Kelly,pat@example.com,Gel nails,Jo Smith,,,Booked\n"
            ."31/02/2027,09:00,Pat Kelly,pat@example.com,Mens haircut,Jo Smith,,,Booked\n";

        $page = Volt::test('dashboard.import')
            ->set('type', 'bookings')
            ->upload('file', [$this->csv($file)]);

        $this->assertSame(['Gel nails', 'Mens haircut'], $page->get('serviceNames'));
        $this->assertSame(['', (string) $this->haircut->id], $page->get('serviceChoice'), 'Matched by name where it can be.');
        $this->assertSame([(string) $this->barber->id], $page->get('staffChoice'));

        $page->call('import');
        $result = $page->get('result');
        $this->assertSame([4, 3, 3], [$result['created'], $result['clients'], $result['skipped']]);

        $bookings = Booking::where('shop_id', $this->shop->id)->orderBy('starts_at')->get();
        $this->assertCount(4, $bookings);

        [$done, $cancelled, $noShow, $upcoming] = $bookings;
        $this->assertSame('2026-12-20 10:30', $done->starts_at->setTimezone('Europe/London')->format('Y-m-d H:i'));
        $this->assertSame(45, (int) $done->starts_at->diffInMinutes($done->ends_at));
        $this->assertSame(2500, $done->price);
        $this->assertSame(BookingStatus::Completed, $done->status);
        $this->assertNotNull($done->review_requested_at, 'Past bookings never ask for a review.');
        $this->assertSame('14:15', $cancelled->starts_at->setTimezone('Europe/London')->format('H:i'));
        $this->assertSame(BookingStatus::Cancelled, $cancelled->status);
        $this->assertSame(BookingStatus::NoShow, $noShow->status);
        $this->assertSame(BookingStatus::Confirmed, $upcoming->status);
        $this->assertSame(2000, $upcoming->price, 'Missing prices come from the service.');
        $this->assertNotNull($upcoming->reminder_sent_at, 'No reminders unless asked for.');
        $this->assertSame('import', $upcoming->source);
        $this->assertSame($done->customer_id, $upcoming->customer_id);

        Notification::assertNothingSent();

        // Importing the same file again adds nothing.
        Volt::test('dashboard.import')->set('type', 'bookings')->upload('file', [$this->csv($file)])->call('import');
        $this->assertSame(4, Booking::where('shop_id', $this->shop->id)->count());
    }

    public function test_reading_dates_times_and_amounts(): void
    {
        $tz = 'Europe/London';
        $this->assertSame('2027-03-04 09:05', Importer::when('2027-03-04', '9:05', $tz)->format('Y-m-d H:i'));
        $this->assertSame('2027-04-03 21:00', Importer::when('03/04/2027 9pm', null, $tz)->format('Y-m-d H:i'));
        $this->assertSame('2027-03-04 12:30', Importer::when('03/04/27', '12:30 pm', $tz, 'mdy')->format('Y-m-d H:i'));
        $this->assertSame('2027-03-04 10:00', Importer::when('2027-03-04T10:00:00Z', null, $tz)->format('Y-m-d H:i'));
        $this->assertSame('2027-03-04 00:15', Importer::when('4 March 2027', '12:15am', $tz)->format('Y-m-d H:i'));
        $this->assertNull(Importer::when('31/02/2027', '10:00', $tz));
        $this->assertNull(Importer::when('soon', null, $tz));

        $this->assertSame(90, Importer::minutes('1h 30m'));
        $this->assertSame(90, Importer::minutes('1:30'));
        $this->assertSame(45, Importer::minutes('45 mins'));
        $this->assertSame(1250, Importer::pence('£12.50'));
        $this->assertSame(120000, Importer::pence('1,200.00'));

        $this->assertSame(['name' => 0, 'first_name' => null, 'last_name' => null, 'email' => 2, 'phone' => 1, 'notes' => null, 'marketing' => null],
            Importer::guessMapping('clients', ['Customer Name', 'Phone', 'E-mail']));
    }

    public function test_only_managers_can_import(): void
    {
        $this->createShop();
        $member = User::factory()->create();
        $this->barber->update(['user_id' => $member->id]);

        $this->actingAs($member)->get(route('dashboard.import'))->assertForbidden();
        $this->actingAs($this->owner)->get(route('dashboard.import'))->assertOk()->assertSee('Import clients and bookings');
    }
}
