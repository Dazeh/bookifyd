<?php

namespace Tests\Feature;

use App\Models\Staff;
use App\Support\SocialLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

class StaffProfileTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->createShop();
        $this->actingAs($this->owner);
    }

    public function test_social_links_accept_handles_and_links(): void
    {
        $this->assertSame('https://www.instagram.com/jo.cuts', SocialLinks::normalise('instagram', '@jo.cuts'));
        $this->assertSame('https://www.instagram.com/jo.cuts', SocialLinks::normalise('instagram', 'jo.cuts'));
        $this->assertSame('https://www.tiktok.com/@jocuts', SocialLinks::normalise('tiktok', '@jocuts'));
        $this->assertSame('https://www.facebook.com/JoCutsDublin', SocialLinks::normalise('facebook', 'JoCutsDublin'));
        $this->assertSame('https://instagram.com/jo', SocialLinks::normalise('instagram', 'instagram.com/jo'));
        $this->assertSame('https://www.tiktok.com/@jo', SocialLinks::normalise('tiktok', 'http://www.tiktok.com/@jo'));
        $this->assertSame('https://m.facebook.com/jo', SocialLinks::normalise('facebook', 'https://m.facebook.com/jo'));
        $this->assertSame('', SocialLinks::normalise('instagram', '  '));

        $this->assertNull(SocialLinks::normalise('instagram', 'https://evil.test/jo'));        // wrong site
        $this->assertNull(SocialLinks::normalise('instagram', 'https://instagram.com.evil.test/jo'));
        $this->assertNull(SocialLinks::normalise('tiktok', 'https://www.instagram.com/jo'));
        $this->assertNull(SocialLinks::normalise('facebook', 'javascript:alert(1)'));
        $this->assertNull(SocialLinks::normalise('instagram', 'two words'));
    }

    public function test_a_new_team_member_can_have_socials(): void
    {
        Volt::test('dashboard.staff')
            ->set('name', 'Sam Fade')
            ->set('instagram', '@samfades')
            ->set('tiktok', 'https://www.tiktok.com/@samfades')
            ->call('create')
            ->assertHasNoErrors();

        $sam = Staff::where('name', 'Sam Fade')->firstOrFail();
        $this->assertSame(['Instagram' => 'https://www.instagram.com/samfades', 'TikTok' => 'https://www.tiktok.com/@samfades'], $sam->socialLinks());
    }

    public function test_editing_saves_socials_and_can_remove_the_photo(): void
    {
        Storage::disk('public')->put('avatars/jo.png', 'x');
        $this->barber->update(['avatar_path' => 'avatars/jo.png']);

        $page = Volt::test('dashboard.staff-edit', ['staff' => $this->barber->fresh()])
            ->set('facebook', 'facebook.com/jocuts')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('facebook', 'https://facebook.com/jocuts');   // shown as saved
        $this->assertSame('https://facebook.com/jocuts', $this->barber->fresh()->facebook_url);

        $page->call('removePhoto');
        $this->assertNull($this->barber->fresh()->avatar_path);
        Storage::disk('public')->assertMissing('avatars/jo.png');

        // Clearing a link removes it.
        $page->set('facebook', '')->call('save');
        $this->assertNull($this->barber->fresh()->facebook_url);
    }

    public function test_a_new_photo_replaces_the_old_file(): void
    {
        // (Livewire's test upload loses file contents on Windows, so this drives the model directly.)
        $this->barber->replaceAvatar($this->png('first.png'));
        $first = $this->barber->fresh()->avatar_path;
        $this->assertStringStartsWith('avatars/', $first);
        Storage::disk('public')->assertExists($first);

        $this->barber->replaceAvatar($this->png('second.png'));
        $second = $this->barber->fresh()->avatar_path;
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertExists($second);
        Storage::disk('public')->assertMissing($first);

        // Deleting the team member tidies the picture away too.
        $this->barber->delete();
        Storage::disk('public')->assertMissing($second);
    }

    public function test_bad_photos_and_links_are_refused(): void
    {
        Volt::test('dashboard.staff-edit', ['staff' => $this->barber->fresh()])
            ->upload('photo', [UploadedFile::fake()->create('cv.pdf', 50, 'application/pdf')])
            ->assertHasErrors('photo')
            ->set('photo', null)
            ->set('instagram', 'https://evil.test/jo')
            ->call('save')
            ->assertHasErrors('instagram');

        $this->assertNull($this->barber->fresh()->instagram_url);
    }

    public function test_the_website_shows_the_photo_and_socials(): void
    {
        $this->barber->update(['instagram_url' => 'https://www.instagram.com/jocuts', 'avatar_path' => 'avatars/jo.jpg', 'bio' => 'Fades and beards.']);
        $this->shop->update(['is_published' => true]);

        $html = $this->get($this->shop->bookingUrl())->assertOk()->getContent();

        $this->assertStringContainsString('href="https://www.instagram.com/jocuts"', $html);
        $this->assertStringContainsString('aria-label="Jo on Instagram"', $html);
        $this->assertStringContainsString('avatars/jo.jpg', $html);
        $this->assertStringNotContainsString('TikTok', $html);
    }

    /** A real 1x1 PNG (GD isn't needed to make it). */
    private function png(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        ));
    }
}
