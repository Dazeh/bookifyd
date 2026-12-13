<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Shop;
use App\Models\User;
use App\Support\ShopSite;
use App\Support\SiteTransfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;
use ZipArchive;

class SiteTransferTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private Shop $target;

    /** A real (tiny) PNG, since imports check every photo is a genuine image. */
    private function png(): string
    {
        $img = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($img);

        return ob_get_clean();
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->createShop(['name' => 'Demo Barbers', 'business_type' => 'barber']);
        $this->shop->forceFill(['is_demo' => true])->save();
        $folder = ShopSite::uploadFolder($this->shop);
        Storage::disk('public')->put("$folder/hero.png", $this->png());
        Storage::disk('public')->put("$folder/cut.png", $this->png());

        $site = ShopSite::defaultFor($this->shop, 'bold')->toArray();
        $site['brand_color'] = '#dc2626';
        $site['seo'] = ['title' => 'Demo Barbers in Belfast', 'description' => 'Demo', 'image' => null, 'favicon' => null];
        foreach ($site['sections'] as &$section) {
            if ($section['type'] === 'hero') {
                $section['settings']['image'] = "$folder/hero.png";
                $section['settings']['subheading'] = 'Welcome to Demo Barbers';
            }
            if ($section['type'] === 'gallery') {
                $section['settings']['images'] = [['path' => "$folder/cut.png", 'caption' => 'Skin fade'], ['path' => "$folder/hero.png", 'caption' => '']];
            }
            if ($section['type'] === 'reviews') {
                $section['settings']['items'] = [['quote' => 'Best cut ever', 'name' => 'Made-up Mike']];
            }
            if ($section['type'] === 'visit') {
                $section['settings']['pin'] = '54.59,-5.93';
            }
        }
        $this->shop->forceFill(['site_draft' => ShopSite::fromArray($site, $this->shop)->toArray()])->save();

        $this->target = Shop::factory()->create(['name' => 'Real Cuts', 'business_type' => 'barber']);
        $this->target->forceFill(['site' => ShopSite::defaultFor($this->target, 'classic')->toArray()])->save();
    }

    private function admin(string $role = 'owner'): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true, 'admin_role' => $role === 'support' ? 'support' : null])->save();

        return $admin;
    }

    private function assertLandedIn(Shop $shop): void
    {
        $shop->refresh();
        $draft = $shop->site_draft;
        $sections = collect($draft['sections'])->keyBy('type');

        $this->assertSame(['bold', '#dc2626'], [$draft['template'], $draft['brand_color']]);
        $this->assertSame('Welcome to Real Cuts', $sections['hero']['settings']['subheading']);

        // Photos are the shop's own copies, each photo stored once.
        $hero = $sections['hero']['settings']['image'];
        $gallery = $sections['gallery']['settings']['images'];
        $this->assertStringStartsWith('sites/'.$shop->id.'/', $hero);
        $this->assertCount(2, $gallery);
        $this->assertSame('Skin fade', $gallery[0]['caption']);
        $this->assertSame($hero, $gallery[1]['path']);
        foreach ([$hero, $gallery[0]['path']] as $path) {
            Storage::disk('public')->assertExists($path);
        }
        $this->assertCount(2, Storage::disk('public')->files('sites/'.$shop->id));

        // The other shop's quotes, map pin and search text stay behind.
        $this->assertSame([], $sections['reviews']['settings']['items']);
        $this->assertEmpty($sections['visit']['settings']['pin']);
        $this->assertNotSame('Demo Barbers in Belfast', $draft['seo']['title']);

        // Live site untouched until someone publishes.
        $this->assertSame('classic', $shop->site['template']);
    }

    public function test_owner_admins_can_copy_a_design_to_another_shop(): void
    {
        $this->actingAs($this->admin());

        Volt::test('admin.shop', ['shop' => $this->shop])
            ->assertSee('Website design')->assertSee('Real Cuts')
            ->set('copyTo', (string) $this->target->id)->call('copyDesign')->assertHasNoErrors();

        $this->assertLandedIn($this->target);
        $this->assertTrue(ActivityLog::where('event', 'admin.site_copied')->where('shop_id', $this->target->id)->exists());

        // The demo keeps its own design and photos.
        $this->assertSame('Welcome to Demo Barbers', collect($this->shop->fresh()->site_draft['sections'])->firstWhere('type', 'hero')['settings']['subheading']);
        Storage::disk('public')->assertExists('sites/'.$this->shop->id.'/hero.png');
    }

    public function test_a_design_can_be_exported_and_imported_elsewhere(): void
    {
        $this->actingAs($this->admin());

        $zipPath = SiteTransfer::export($this->shop);
        $zip = new ZipArchive;
        $zip->open($zipPath);
        $this->assertNotFalse($zip->statName('design.json'));
        $this->assertSame(3, $zip->numFiles);   // design + two photos, the reused one once
        $this->assertStringNotContainsString('Made-up Mike', $zip->getFromName('design.json'));
        $zip->close();

        Volt::test('admin.shop', ['shop' => $this->shop])->call('exportDesign')->assertFileDownloaded('demo-barbers-website.zip');

        // Livewire's test uploads keep only a file's size, so put the real file back before importing.
        $page = Volt::test('admin.shop', ['shop' => $this->target])
            ->set('importFile', UploadedFile::fake()->create('demo-barbers-website.zip', 1));
        file_put_contents($page->get('importFile')->getRealPath(), file_get_contents($zipPath));
        $page->call('importDesign')->assertHasNoErrors();

        $this->assertLandedIn($this->target);
        $this->assertTrue(ActivityLog::where('event', 'admin.site_imported')->exists());
    }

    public function test_imports_reject_anything_that_is_not_a_clean_design_file(): void
    {
        $make = function (array $files): string {
            $path = tempnam(sys_get_temp_dir(), 't').'.zip';
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::CREATE);
            foreach ($files as $name => $contents) {
                $zip->addFromString($name, $contents);
            }
            $zip->close();

            return $path;
        };
        $design = fn (string $image) => json_encode(['format' => SiteTransfer::FORMAT, 'version' => 1, 'design' => [
            'template' => 'bold', 'sections' => [['id' => 'hero', 'type' => 'hero', 'settings' => ['image' => $image]]],
        ]]);

        $cases = [
            'not a zip' => (function () { $p = tempnam(sys_get_temp_dir(), 't'); file_put_contents($p, 'hello'); return $p; })(),
            'no design' => $make(['readme.txt' => 'hi']),
            'other json' => $make(['design.json' => '{"format":"something-else"}']),
            'path escape' => $make(['design.json' => $design('images/../../../.env'), 'images/x.png' => $this->png()]),
            'missing photo' => $make(['design.json' => $design('images/nope.png')]),
            'not an image' => $make(['design.json' => $design('images/x.png'), 'images/x.png' => '<?php echo 1;']),
        ];

        foreach ($cases as $label => $path) {
            try {
                SiteTransfer::import($path, $this->target);
                $this->fail("Imported: $label");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('importFile', $e->errors(), $label);
            }
        }

        $this->assertNull($this->target->fresh()->site_draft);
        $this->assertSame([], Storage::disk('public')->allFiles('sites/'.$this->target->id));
    }

    public function test_support_admins_can_export_but_not_change_other_shops(): void
    {
        $this->actingAs($this->admin('support'));

        Volt::test('admin.shop', ['shop' => $this->shop])
            ->assertSee('Website design')->assertDontSee('Copy to…')
            ->call('exportDesign')->assertFileDownloaded()
            ->set('copyTo', (string) $this->target->id)->call('copyDesign')->assertForbidden();

        $this->assertNull($this->target->fresh()->site_draft);
    }
}
