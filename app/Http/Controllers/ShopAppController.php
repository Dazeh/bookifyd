<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Support\ImageUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * A shop's website as an app on a client's phone (Add to Home Screen): its name, colours and
 * icon (the shop's favicon or logo, made square), opening on the booking page.
 */
class ShopAppController extends Controller
{
    public const SIZES = [192, 512];

    public function manifest(Shop $shop): JsonResponse
    {
        abort_unless($shop->is_published, 404);
        $site = $shop->site();
        $palette = $site->templateConfig()['palette'];

        return response()->json([
            'name' => $shop->name,
            'short_name' => mb_strimwidth($shop->name, 0, 14, '…'),
            'description' => 'Book with '.$shop->name,
            'id' => '/',
            'start_url' => '/?source=app',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => $palette['bg'],
            'theme_color' => $site->brandColor,
            'icons' => collect(self::SIZES)->map(fn ($size) => [
                'src' => route('shop.app-icon', ['shop' => $shop->slug, 'size' => $size]),
                'sizes' => "{$size}x{$size}",
                'type' => 'image/png',
                'purpose' => 'any',
            ])->all(),
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function icon(Shop $shop, int $size): Response
    {
        abort_unless(in_array($size, self::SIZES, true), 404);

        $path = $shop->site()->seo['favicon'] ?? null ?: $shop->logo_path;
        $png = $path ? Cache::remember("shop-app-icon:{$shop->id}:".md5($path).":{$size}", now()->addDay(), function () use ($path, $size) {
            $disk = Storage::disk('public');
            $bytes = $disk->exists($path) ? ImageUpload::square($disk->path($path), $size) : null;

            return $bytes ? base64_encode($bytes) : null;
        }) : null;

        // No picture of their own (or one we can't read): the platform's icon.
        if (! $png) {
            return response()->file(public_path("icons/icon-{$size}.png"), ['Cache-Control' => 'public, max-age=86400']);
        }

        return response(base64_decode($png), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }
}
