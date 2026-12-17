<?php

namespace App\Services;

use App\Models\InstagramAccount;
use App\Models\Shop;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Instagram API with Unified Login (Facebook Login for Business plus a configuration), used so a shop's
 * own reels play on its website in our player: autoplay, no Instagram frame, and the reel's own cover.
 *
 * Each shop connects its own Business or Creator account, logging in with Instagram or Facebook (no
 * Facebook Page needed). The login is set by a configuration in the Meta app (its config_id), which
 * also decides the permissions and how long the token lasts: create it with a token that never
 * expires, so nothing needs renewing. We get a system-user token for the shop's business and read
 * the Instagram account(s) it was given access to.
 *
 * Video and thumbnail URLs from Instagram's CDN expire, so they're never stored: a shop's recent
 * media is fetched when needed and cached for a while. If that fails, reels fall back to the
 * Instagram embed of their permalink, which is always stored.
 */
class Instagram
{
    private const VERSION = 'v27.0';
    private const AUTHORIZE = 'https://www.facebook.com/'.self::VERSION.'/dialog/oauth';
    private const GRAPH = 'https://graph.facebook.com/'.self::VERSION;

    /** How long a shop's media list (with its expiring CDN URLs) is cached. */
    private const MEDIA_TTL = 50 * 60;

    public static function configured(): bool
    {
        return filled(config('services.instagram.client_id'))
            && filled(config('services.instagram.client_secret'))
            && filled(config('services.instagram.config_id'));
    }

    public const MODES = ['chosen' => 'Only shops I choose', 'all' => 'All shops'];

    public static function mode(): string
    {
        return config('platform.instagram') === 'all' ? 'all' : 'chosen';
    }

    /**
     * This shop is offered "Connect Instagram". Until Meta's App Review is done only people with a
     * role on the app can log in, so admins turn it on for chosen shops first (admin → the shop).
     */
    public static function availableTo(Shop $shop): bool
    {
        return static::configured() && (static::mode() === 'all' || $shop->instagram_allowed);
    }

    public static function redirectUri(): string
    {
        return \App\Support\MainSite::route('dashboard.instagram.callback');
    }

    public static function authorizeUrl(string $state): string
    {
        return self::AUTHORIZE.'?'.http_build_query([
            'client_id' => config('services.instagram.client_id'),
            'config_id' => config('services.instagram.config_id'),
            'redirect_uri' => static::redirectUri(),
            'response_type' => 'code',
            'state' => $state,
            // Offers "Log in with Instagram" as well as Facebook.
            'prompt' => 'login',
        ]);
    }

    /**
     * Swap the code from the login screen for a token and save the shop's Instagram account.
     *
     * @throws RequestException|\RuntimeException
     */
    public static function connect(Shop $shop, string $code, ?int $userId): InstagramAccount
    {
        $code = Str::before($code, '#');

        $token = Http::timeout(15)->get(self::GRAPH.'/oauth/access_token', [
            'client_id' => config('services.instagram.client_id'),
            'client_secret' => config('services.instagram.client_secret'),
            'redirect_uri' => static::redirectUri(),
            'code' => $code,
        ])->throw()->json();
        if (empty($token['access_token'])) {
            throw new \RuntimeException('Meta did not return an access token.');
        }

        // The token is for the shop's business; it lists the Instagram account(s) they chose to share.
        $account = Http::timeout(15)->get(self::GRAPH.'/me/assigned_instagram_accounts', [
            'fields' => 'id,username',
            'access_token' => $token['access_token'],
        ])->throw()->json('data.0');
        if (empty($account['id'])) {
            throw new \RuntimeException('No Instagram account was shared.');
        }

        Cache::forget(static::cacheKey($shop));

        return InstagramAccount::updateOrCreate(['shop_id' => $shop->id], [
            'connected_by' => $userId,
            'ig_user_id' => (string) $account['id'],
            'username' => $account['username'] ?? null,
            'access_token' => $token['access_token'],
            // Absent or 0 when the configuration's token never expires.
            'token_expires_at' => empty($token['expires_in']) ? null : now()->addSeconds((int) $token['expires_in']),
            'token_refreshed_at' => now(),
            'error' => null,
        ]);
    }

    /**
     * The shop's recent reels and videos, newest first, keyed by media id:
     * [id => ['id', 'caption', 'video', 'poster', 'permalink', 'timestamp']]. Empty if not connected or Instagram fails.
     */
    public static function media(Shop $shop): array
    {
        return collect(static::recent($shop))
            ->filter(fn ($m) => ($m['media_type'] ?? null) === 'VIDEO' && ! empty($m['permalink']))
            ->mapWithKeys(fn ($m) => [(string) $m['id'] => [
                'id' => (string) $m['id'],
                'caption' => Str::limit((string) ($m['caption'] ?? ''), 140),
                // Missing for reels with licensed music: those fall back to the embed.
                'video' => $m['media_url'] ?? null,
                'poster' => $m['thumbnail_url'] ?? null,
                'permalink' => $m['permalink'],
                'reel' => str_contains($m['permalink'], '/reel/'),
                'timestamp' => $m['timestamp'] ?? null,
            ]])->all();
    }

    /**
     * The shop's recent posts of every kind, newest first, for the website's Instagram feed:
     * [['id', 'image', 'caption', 'permalink', 'video' => bool], …]. A video shows its cover.
     * Empty if not connected or Instagram fails.
     */
    public static function feed(Shop $shop): array
    {
        return collect(static::recent($shop))
            ->map(fn ($m) => [
                'id' => (string) $m['id'],
                'image' => ($m['media_type'] ?? null) === 'VIDEO' ? ($m['thumbnail_url'] ?? null) : ($m['media_url'] ?? null),
                'caption' => Str::limit((string) ($m['caption'] ?? ''), 140),
                'permalink' => $m['permalink'] ?? null,
                'video' => ($m['media_type'] ?? null) === 'VIDEO',
            ])
            ->filter(fn ($m) => $m['image'] && $m['permalink'])
            ->values()->all();
    }

    /** Everything Instagram returns for the shop's recent media, cached (its CDN URLs expire). */
    private static function recent(Shop $shop): array
    {
        $account = $shop->instagramAccount;
        if (! $account || $account->isExpired() || ! static::configured()) {
            return [];
        }

        return Cache::remember(static::cacheKey($shop), self::MEDIA_TTL, function () use ($account) {
            try {
                $items = Http::timeout(10)->get(self::GRAPH.'/'.rawurlencode($account->ig_user_id).'/media', [
                    'fields' => 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp',
                    'limit' => 50,
                    'access_token' => $account->access_token,
                ])->throw()->json('data', []);
            } catch (\Throwable $e) {
                $account->update(['error' => static::describe($e)]);

                return [];
            }

            if ($account->error) {
                $account->update(['error' => null]);
            }

            return array_values(array_filter((array) $items, fn ($m) => is_array($m) && isset($m['id'])));
        });
    }

    public static function forget(Shop $shop): void
    {
        Cache::forget(static::cacheKey($shop));
    }

    /**
     * Read Meta's signed_request (sent to the deauthorize and data deletion callbacks).
     * Returns its payload, or null if the signature doesn't match the app secret.
     */
    public static function parseSignedRequest(?string $signed): ?array
    {
        $secret = (string) config('services.instagram.client_secret');
        if (! $signed || $secret === '' || ! str_contains($signed, '.')) {
            return null;
        }

        [$sig, $payload] = explode('.', $signed, 2);
        $decode = fn ($v) => base64_decode(strtr($v, '-_', '+/'), true);
        $expected = hash_hmac('sha256', $payload, $secret, true);

        if (($given = $decode($sig)) === false || ! hash_equals($expected, $given)) {
            return null;
        }

        $data = json_decode((string) $decode($payload), true);

        return is_array($data) ? $data : null;
    }

    private static function cacheKey(Shop $shop): string
    {
        return 'instagram-recent:'.$shop->id;
    }

    private static function describe(\Throwable $e): string
    {
        $message = $e instanceof RequestException ? ($e->response->json('error.message') ?? $e->getMessage()) : $e->getMessage();

        return Str::limit($message, 240);
    }
}
