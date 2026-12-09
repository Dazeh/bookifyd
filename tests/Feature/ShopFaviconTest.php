<?php

namespace Tests\Feature;

use App\Support\ImageUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** A shop's own browser icon for its website. */
class ShopFaviconTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private function png(int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 130, 76, 156));
        $path = tempnam(sys_get_temp_dir(), 'ico').'.png';
        imagepng($image, $path);
        config(['livewire.temporary_file_upload.cleanup' => false]);   // the test clock is in 2027

        $file = UploadedFile::fake()->create('icon.png', 1, 'image/png');
        file_put_contents($file->getRealPath(), file_get_contents($path));

        return $file;
    }

    public function test_the_icon_is_squared_and_used_once_published(): void
    {
        if (! function_exists('imagepng')) {
            $this->markTestSkipped('GD is needed.');
        }
        Storage::fake('public');
        $this->createShop(['is_published' => true, 'logo_path' => 'logos/logo.png']);
        $this->actingAs($this->owner);

        // Without one, the logo is the icon.
        $this->get($this->shop->bookingUrl())->assertSee('<link rel="icon" href="'.Storage::disk('public')->url('logos/logo.png').'"', false);

        $builder = Volt::test('dashboard.website')->upload('faviconUpload', [$this->png(400, 300)])->assertHasNoErrors();
        $path = $builder->get('site.seo.favicon');
        $this->assertStringStartsWith('sites/'.$this->shop->id.'/icon-', $path);
        $this->assertSame([180, 180], array_slice(getimagesizefromstring(Storage::disk('public')->get($path)), 0, 2));

        // Like everything in the builder, it goes live when published.
        $builder->call('publish');
        $this->get($this->shop->bookingUrl())->assertSee('<link rel="icon" href="'.Storage::disk('public')->url($path).'"', false);

        $builder->call('removeFavicon')->call('publish');
        $this->get($this->shop->bookingUrl())->assertSee('<link rel="icon" href="'.Storage::disk('public')->url('logos/logo.png').'"', false);
    }

    public function test_svg_and_other_files_are_refused(): void
    {
        $this->createShop();
        $this->actingAs($this->owner);
        config(['livewire.temporary_file_upload.cleanup' => false]);

        $svg = UploadedFile::fake()->createWithContent('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        Volt::test('dashboard.website')->upload('faviconUpload', [$svg])->assertHasErrors('faviconUpload');
    }

    public function test_square_crops_from_the_middle(): void
    {
        if (! function_exists('imagepng')) {
            $this->markTestSkipped('GD is needed.');
        }
        $wide = imagecreatetruecolor(300, 100);
        imagefill($wide, 0, 0, imagecolorallocate($wide, 255, 0, 0));
        imagefilledrectangle($wide, 100, 0, 199, 99, imagecolorallocate($wide, 0, 0, 255));   // blue middle
        $path = tempnam(sys_get_temp_dir(), 'sq').'.png';
        imagepng($wide, $path);

        $square = imagecreatefromstring(ImageUpload::square($path, 32));
        $this->assertSame(32, imagesx($square));
        $this->assertSame(['red' => 0, 'green' => 0, 'blue' => 255, 'alpha' => 0], imagecolorsforindex($square, imagecolorat($square, 16, 16)));
    }
}
