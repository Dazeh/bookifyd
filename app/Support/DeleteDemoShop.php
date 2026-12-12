<?php

namespace App\Support;

use App\Models\Service;
use App\Models\Shop;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes a demo shop for good: the database takes its bookings, clients, services, team, hours,
 * reviews and website with it; this also clears its uploaded photos. Only for demo shops, which are
 * free (no Stripe subscription) and full of made-up clients, so nobody real loses anything.
 */
class DeleteDemoShop
{
    public static function run(Shop $shop): void
    {
        abort_unless($shop->is_demo, 403, 'Only demo shops can be deleted.');

        $id = $shop->id;
        $folders = [ShopSite::uploadFolder($shop), Service::photoFolder($id)];

        // Single files kept in shared folders: the logo, cover and team photos, unless another shop uses them too.
        $files = collect([$shop->logo_path, $shop->cover_path])
            ->merge($shop->staff()->pluck('avatar_path'))
            ->filter()->unique()
            ->reject(fn (string $path) => Shop::whereKeyNot($id)->where(fn ($q) => $q->where('logo_path', $path)->orWhere('cover_path', $path))->exists()
                || Staff::where('shop_id', '!=', $id)->where('avatar_path', $path)->exists())
            ->reject(fn (string $path) => collect($folders)->contains(fn ($folder) => str_starts_with($path, $folder.'/')));

        DB::transaction(fn () => $shop->delete());

        $public = Storage::disk('public');
        foreach ($folders as $folder) {
            $public->deleteDirectory($folder);
        }
        $public->delete($files->values()->all());
        BookingPhotos::deleteForShop($shop);
        Storage::disk('local')->deleteDirectory("imports/{$id}");
    }
}
