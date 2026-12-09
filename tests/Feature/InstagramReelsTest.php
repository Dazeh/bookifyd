<?php

namespace Tests\Feature;

use App\Models\InstagramAccount;
use App\Services\Instagram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Shops connect their Instagram and play their own reels on their website in our player. */
class InstagramReelsTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    private const SECRET = 'app-secret';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.instagram.client_id' => '123', 'services.instagram.client_secret' => self::SECRET, 'services.instagram.config_id' => '456']);
        $this->createShop(['is_published' => true]);
        $this->shop->forceFill(['instagram_allowed' => true])->save();
        $this->actingAs($this->owner);
    }

    private function fakeInstagram(): void
    {
        Http::fake([
            'graph.facebook.com/v27.0/oauth/access_token*' => Http::response(['access_token' => 'suat-token', 'token_type' => 'bearer']),
            'graph.facebook.com/v27.0/me/assigned_instagram_accounts*' => Http::response(['data' => [['id' => '1784', 'username' => 'emzobeauty']]]),
            'graph.facebook.com/v27.0/1784/media*' => Http::response(['data' => [
                ['id' => '17900000000000001', 'caption' => 'Soft glam for a wedding', 'media_type' => 'VIDEO',
                    'media_url' => 'https://scontent.cdninstagram.com/v/reel1.mp4', 'thumbnail_url' => 'https://scontent.cdninstagram.com/v/reel1.jpg',
                    'permalink' => 'https://www.instagram.com/reel/DAbcdef1234/', 'timestamp' => '2026-12-01T10:00:00+0000'],
                ['id' => '17900000000000002', 'caption' => 'A photo', 'media_type' => 'IMAGE', 'media_url' => 'https://scontent.cdninstagram.com/v/p.jpg',
                    'permalink' => 'https://www.instagram.com/p/DPhoto12345/'],
            ]]),
        ]);
    }

    private function connect(): void
    {
        $this->get(route('dashboard.instagram.connect'))->assertRedirectContains('facebook.com/v27.0/dialog/oauth')->assertRedirectContains('config_id=456');
        $state = session('instagram_connect')['state'];
        $this->get(route('dashboard.instagram.callback', ['code' => 'abc', 'state' => $state]))->assertRedirect(route('dashboard.website'));
    }

    public function test_connecting_saves_an_encrypted_token_and_the_shared_account(): void
    {
        $this->fakeInstagram();
        $this->connect();

        $account = $this->shop->fresh()->instagramAccount;
        $this->assertSame('emzobeauty', $account->username);
        $this->assertSame('1784', $account->ig_user_id);
        $this->assertSame('suat-token', $account->access_token);
        $this->assertNotSame('suat-token', \DB::table('instagram_accounts')->value('access_token'));   // encrypted at rest
        $this->assertNull($account->token_expires_at);   // the configuration's token never expires
        $this->assertFalse($account->isExpired());
        Http::assertSent(fn ($r) => str_contains($r->url(), 'oauth/access_token') && $r['code'] === 'abc');
    }

    public function test_a_wrong_state_is_refused(): void
    {
        $this->fakeInstagram();
        $this->get(route('dashboard.instagram.connect'));
        $this->get(route('dashboard.instagram.callback', ['code' => 'abc', 'state' => 'forged']))->assertRedirect(route('dashboard.website'));

        $this->assertNull($this->shop->fresh()->instagramAccount);
        Http::assertNothingSent();
    }

    public function test_chosen_reels_play_in_our_player_and_fall_back_to_the_embed(): void
    {
        $this->fakeInstagram();
        $this->connect();

        $builder = Volt::test('dashboard.website')->call('add', 'reels');
        $media = $builder->get('instagramMedia');
        $this->assertSame(['17900000000000001'], array_map('strval', array_keys($media)));   // videos only

        $builder->call('addInstagramReel', '17900000000000001')->call('addInstagramReel', '17900000000000001')->call('publish');
        $reels = collect($builder->get('site')['sections'])->firstWhere('type', 'reels')['settings']['urls'];
        $this->assertSame([['url' => 'https://www.instagram.com/reel/DAbcdef1234/', 'cover' => null, 'media' => '17900000000000001']], $reels);

        $this->get($this->shop->bookingUrl())
            ->assertSee('https://scontent.cdninstagram.com/v/reel1.mp4', false)
            ->assertSee('https://scontent.cdninstagram.com/v/reel1.jpg', false)
            ->assertDontSee('instagram.com/reel/DAbcdef1234/embed/', false);

        // Disconnected: the same reel plays as an Instagram embed of its link.
        Volt::test('dashboard.website')->call('disconnectInstagram');
        $this->assertNull($this->shop->fresh()->instagramAccount);
        $this->get($this->shop->bookingUrl())
            ->assertSee('https://www.instagram.com/reel/DAbcdef1234/embed/', false)
            ->assertDontSee('reel1.mp4', false);
    }

    public function test_meta_deauthorize_and_deletion_callbacks_delete_the_account(): void
    {
        InstagramAccount::create(['shop_id' => $this->shop->id, 'ig_user_id' => '1784', 'access_token' => 't', 'token_expires_at' => now()->addDays(30)]);

        $sign = function (array $data, string $secret = self::SECRET) {
            $payload = rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');

            return rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, $secret, true)), '+/', '-_'), '=').'.'.$payload;
        };

        // A forged signature does nothing.
        $this->post(route('instagram.deauthorize'), ['signed_request' => $sign(['user_id' => '1784'], 'wrong')])->assertStatus(400);
        $this->assertNotNull($this->shop->fresh()->instagramAccount);

        $response = $this->post(route('instagram.deletion'), ['signed_request' => $sign(['user_id' => '1784', 'algorithm' => 'HMAC-SHA256'])])->assertOk();
        $this->assertNull($this->shop->fresh()->instagramAccount);
        $this->get($response->json('url'))->assertOk()->assertSee($response->json('confirmation_code'));

        $this->assertNull(Instagram::parseSignedRequest('garbage'));
    }

    public function test_nothing_shows_until_the_app_is_configured(): void
    {
        config(['services.instagram.config_id' => null]);
        Volt::test('dashboard.website')->call('add', 'reels')->assertDontSee('Connect Instagram');
        $this->get(route('dashboard.instagram.connect'))->assertNotFound();
    }

    public function test_only_shops_an_admin_turns_it_on_for_can_connect_until_it_is_on_for_all(): void
    {
        $this->shop->forceFill(['instagram_allowed' => false])->save();
        Volt::test('dashboard.website')->call('add', 'reels')->assertDontSee('Connect Instagram');
        $this->get(route('dashboard.instagram.connect'))->assertNotFound();

        $admin = \App\Models\User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);
        Volt::test('admin.shop', ['shop' => $this->shop])->assertSee('Instagram reels')->call('toggleInstagram');
        $this->assertTrue($this->shop->fresh()->instagram_allowed);

        $this->actingAs($this->owner);
        Volt::test('dashboard.website')->call('add', 'reels')->assertSee('Connect Instagram');

        // On for every shop: no need to turn it on one by one.
        $this->shop->forceFill(['instagram_allowed' => false])->save();
        config(['platform.instagram' => 'all']);
        Volt::test('dashboard.website')->call('add', 'reels')->assertSee('Connect Instagram');
    }
}
