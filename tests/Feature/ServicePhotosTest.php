<?php

namespace Tests\Feature;

use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Shops can show examples of their work with each service. */
class ServicePhotosTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['livewire.temporary_file_upload.cleanup' => false]);   // the test clock is in 2027
        Storage::fake('public');
    }

    private function photo(string $name = 'cut.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 600, 400);
    }

    public function test_photos_are_uploaded_saved_and_shown_on_the_website(): void
    {
        $this->createShop(['is_published' => true]);
        $this->actingAs($this->owner);

        $form = Volt::test('dashboard.services')
            ->call('edit', $this->haircut->id)
            ->upload('photoUploads', [$this->photo('a.png'), $this->photo('b.png')], true)
            ->assertHasNoErrors();

        $paths = $form->get('photos');
        $this->assertCount(2, $paths);
        $form->call('photoFirst', 1)->call('save')->assertHasNoErrors();

        $this->assertSame([$paths[1], $paths[0]], $this->haircut->fresh()->photos);
        foreach ($paths as $path) {
            Storage::disk('public')->assertExists($path);
        }

        $this->get($this->shop->bookingUrl())->assertOk()->assertSee(Storage::disk('public')->url($paths[1]), false);

        // Removing one and saving deletes the file.
        Volt::test('dashboard.services')->call('edit', $this->haircut->id)->call('removeServicePhoto', 0)->call('save');
        $this->assertSame([$paths[0]], $this->haircut->fresh()->photos);
        Storage::disk('public')->assertMissing($paths[1]);
    }

    public function test_photos_from_a_form_that_was_never_saved_are_cleaned_up(): void
    {
        $this->createShop();
        $this->actingAs($this->owner);

        $form = Volt::test('dashboard.services')->call('create')->upload('photoUploads', [$this->photo()], true);
        $path = $form->get('photos')[0];
        Storage::disk('public')->assertExists($path);

        $form->call('create');   // opened again without saving
        Storage::disk('public')->assertMissing($path);
    }

    public function test_paths_from_elsewhere_are_ignored_and_the_limit_holds(): void
    {
        $this->createShop();
        $this->actingAs($this->owner);

        Volt::test('dashboard.services')->call('edit', $this->haircut->id)
            ->set('photos', ['logos/someone-else.png'])
            ->call('save');
        $this->assertNull($this->haircut->fresh()->photos);

        $files = array_map(fn ($n) => $this->photo("p$n.png"), range(1, Service::MAX_PHOTOS + 1));
        Volt::test('dashboard.services')->call('edit', $this->haircut->id)
            ->upload('photoUploads', $files, true)
            ->assertHasErrors('photoUploads')
            ->assertCount('photos', Service::MAX_PHOTOS);
    }

    public function test_deleting_a_service_deletes_its_photos(): void
    {
        $this->createShop();
        Storage::disk('public')->put('services/'.$this->shop->id.'/x.webp', 'x');
        $this->haircut->update(['photos' => ['services/'.$this->shop->id.'/x.webp']]);

        $this->haircut->delete();
        Storage::disk('public')->assertMissing('services/'.$this->shop->id.'/x.webp');
    }
}
