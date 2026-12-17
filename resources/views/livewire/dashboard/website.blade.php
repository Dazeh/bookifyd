<?php

use App\Models\Shop;
use App\Models\SiteVersion;
use App\Support\CurrentShop;
use App\Support\Geocoder;
use App\Support\ImageUpload;
use App\Support\ShopSite;
use App\Services\Instagram;
use Flux\Flux;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * Website builder: pick a template, then arrange, show/hide and edit sections.
 * Every change saves to the shop's draft and refreshes the preview; visitors
 * only see it after "Publish". Changes can be undone, and each published
 * version is kept so it can be restored.
 */
new #[Title('Website')] class extends Component {
    use WithFileUploads;

    /** Photos up to this size (KB) are accepted; they're shrunk before saving. */
    private const MAX_UPLOAD_KB = 10240;

    /** Undo steps remembered per person and shop. */
    private const UNDO_STEPS = 30;

    /** The draft being edited: ['template', 'brand_color', 'fonts', 'seo', 'sections' => [...]]. */
    public array $site = [];

    /** Id of the section whose settings are open. */
    public ?string $editing = null;

    #[Url(except: 'sections')]
    public string $tab = 'sections';

    public bool $showHistory = false;

    /** The "Add a section" picker is open. */
    public bool $showAdd = false;

    public $heroUpload;

    public array $galleryUploads = [];

    /** Before & after photos being uploaded: [pair index => ['before' => file, 'after' => file]]. */
    public array $pairUploads = [];

    /** Reel cover photos being uploaded: [reel index => file]. */
    public array $reelUploads = [];

    public $shareUpload;

    public $faviconUpload;

    // The shop's tagline and social links: shown on the site, saved straight to the shop (not the draft).
    public string $tagline = '';

    public string $instagram_url = '';

    public string $facebook_url = '';

    public string $tiktok_url = '';

    #[Computed]
    public function shop(): Shop
    {
        return CurrentShop::getOrFail();
    }

    public function mount(): void
    {
        foreach (['tagline', 'instagram_url', 'facebook_url', 'tiktok_url'] as $field) {
            $this->{$field} = (string) $this->shop->{$field};
        }
        $this->site = $this->shop->site(draft: true)->toArray();

        // Back from connecting Instagram.
        if ($message = session('instagram')) {
            Flux::toast(text: $message);
        }
    }

    /* ------------------------------------------------------------ instagram */

    #[Computed]
    public function instagram(): ?\App\Models\InstagramAccount
    {
        return $this->shop->instagramAccount;
    }

    /** The connected account's videos, newest first, for choosing reels. */
    #[Computed]
    public function instagramMedia(): array
    {
        return $this->instagram ? Instagram::media($this->shop) : [];
    }

    /** Add a reel chosen from the connected Instagram to the open Reels section (filling a blank row first). */
    public function addInstagramReel(string $mediaId): void
    {
        $media = $this->instagramMedia[$mediaId] ?? abort(404);
        $i = $this->indexOf($this->editing);
        abort_unless($this->site['sections'][$i]['type'] === 'reels', 404);

        $items = $this->site['sections'][$i]['settings']['urls'];
        if (collect($items)->contains('media', $mediaId)) {
            return;
        }
        $item = ['url' => $media['permalink'], 'cover' => null, 'media' => $mediaId];
        $blank = collect($items)->search(fn ($r) => blank($r['url'] ?? null));

        if ($blank !== false) {
            $items[$blank] = $item;
        } elseif (count($items) < ShopSite::MAX_REELS) {
            $items[] = $item;
        } else {
            Flux::toast(variant: 'warning', text: 'A Reels section can have up to '.ShopSite::MAX_REELS.' reels.');

            return;
        }

        $this->site['sections'][$i]['settings']['urls'] = $items;
        $this->saveDraft();
    }

    public function disconnectInstagram(): void
    {
        if ($account = $this->instagram) {
            Instagram::forget($this->shop);
            $account->delete();
            unset($this->instagram, $this->instagramMedia);
            $this->saveDraft();   // reels from it go back to playing as Instagram embeds
            Flux::toast(text: 'Instagram disconnected.');
        }
    }

    /* ------------------------------------------------------------ sections */

    public function updated(string $property): void
    {
        if (! str_starts_with($property, 'site.')) {
            return;
        }

        // Text inside a section redraws just the sections; anything that changes the page's
        // header, colours or fonts reloads the preview.
        $soft = preg_match('/^site\.sections\.\d+\.(settings\.|options\.background)/', $property);
        $this->saveDraft($soft ? 'soft' : 'full', coalesce: $property);

        // Turning the map on: put the pin on the shop's address to start with.
        if (preg_match('/^site\.sections\.(\d+)\.settings\.map$/', $property, $m)
            && ($section = $this->site['sections'][$m[1]] ?? null) && $section['settings']['map'] && ! $section['settings']['pin']) {
            $this->findPin($section['id']);
        }
    }

    /** Drop the map pin on the shop's address. */
    public function findPin(string $id): void
    {
        $i = $this->indexOf($id);
        $this->resetErrorBag("site.sections.$i.settings.pin");

        if (! $this->shop->fullAddress()) {
            $this->addError("site.sections.$i.settings.pin", 'Add your address in Settings first, or tap the map where your shop is.');

            return;
        }

        if (! $found = Geocoder::forShop($this->shop)) {
            $this->addError("site.sections.$i.settings.pin", "We couldn't find your address on the map. Tap the map where your shop is instead.");

            return;
        }

        $this->setPin($id, implode(',', $found));
    }

    /** Called by the map picker when the pin is dragged or the map tapped; '' removes the pin. */
    public function setPin(string $id, string $pin): void
    {
        $i = $this->indexOf($id);
        $this->site['sections'][$i]['settings']['pin'] = $pin;
        $this->saveDraft('soft', coalesce: "pin.$id");   // dragging the pin about is one undo step

        if ($this->site['sections'][$i]['settings']['pin']) {
            $this->resetErrorBag("site.sections.$i.settings.pin");
        }
    }

    /** The map picker isn't redrawn by Livewire, so tell it where the pin is now (after undo, restore and so on). */
    private function syncPins(): void
    {
        foreach ($this->site['sections'] as $section) {
            if ($section['type'] === 'visit') {
                $this->dispatch('site-pin', id: $section['id'], pin: ShopSite::pin($section));
            }
        }
    }

    /** wire:sort callback: $id was dropped at $position. */
    public function reorder(string $id, int $position): void
    {
        $index = $this->indexOf($id);
        $section = array_splice($this->site['sections'], $index, 1)[0];
        array_splice($this->site['sections'], max(0, $position), 0, [$section]);

        $this->saveDraft();
    }

    /** Keyboard- and phone-friendly alternative to dragging. */
    public function move(string $id, int $by): void
    {
        $this->reorder($id, max(0, min(count($this->site['sections']) - 1, $this->indexOf($id) + $by)));
    }

    public function edit(string $id): void
    {
        $this->open($this->editing === $id ? null : $id);
    }

    /** Open a section's settings (also used when it's clicked in the preview). */
    public function open(?string $id): void
    {
        if ($id !== null) {
            $this->indexOf($id);
        }

        $this->editing = $id;
        $this->tab = 'sections';
        $this->resetValidation();
        $this->dispatch('site-editing', id: $id);
    }

    public function toggle(string $id): void
    {
        $i = $this->indexOf($id);
        if (! ShopSite::SECTIONS[$this->site['sections'][$i]['type']]['required']) {
            $this->site['sections'][$i]['enabled'] = ! $this->site['sections'][$i]['enabled'];
            $this->saveDraft();
        }
    }

    public function remove(string $id): void
    {
        $i = $this->indexOf($id);
        abort_if(ShopSite::SECTIONS[$this->site['sections'][$i]['type']]['required'], 403);

        array_splice($this->site['sections'], $i, 1);
        $this->editing = null;
        $this->saveDraft();
    }

    /** Add a section, or open it if the site can only have one. $style picks a header banner look from the picker. */
    public function add(string $type, ?string $style = null): void
    {
        abort_unless(isset(ShopSite::SECTIONS[$type]), 404);
        abort_if($type === 'news' && ! config('booking.news_enabled'), 404);
        $this->showAdd = false;
        $look = $type === 'hero' && $style ? (ShopSite::HERO_STYLES[$style][2] ?? []) : [];

        // One-off sections that already exist are just opened (and, for the banner, switched to the look picked).
        if (! ShopSite::SECTIONS[$type]['multiple'] && ($existing = collect($this->site['sections'])->firstWhere('type', $type))) {
            if ($look) {
                $i = $this->indexOf($existing['id']);
                $this->site['sections'][$i]['settings'] = array_merge($this->site['sections'][$i]['settings'], $look);
                $this->site['sections'][$i]['enabled'] = true;
                $this->saveDraft();
            }
            $this->open($existing['id']);

            return;
        }

        if (! $this->hasRoom()) {
            return;
        }

        $section = ShopSite::newSection($type, $this->shop, $this->site['template']);
        $section['settings'] = array_merge($section['settings'], $look);
        $this->insert($section, $this->positionFor($type));
        $this->open($section['id']);
        $this->saveDraft();
    }

    /** A copy of a repeatable section (a text block, a video), placed just below it. */
    public function duplicate(string $id): void
    {
        $i = $this->indexOf($id);
        $original = $this->site['sections'][$i];
        abort_unless(ShopSite::SECTIONS[$original['type']]['multiple'], 403);

        if (! $this->hasRoom()) {
            return;
        }

        $copy = ['id' => ShopSite::newId()] + $original;
        $this->insert($copy, $i + 1);
        $this->open($copy['id']);
        $this->saveDraft();
    }

    /** Show or hide a section in the website's header menu. */
    public function setMenu(string $id, bool $show): void
    {
        $this->site['sections'][$this->indexOf($id)]['options']['menu'] = $show;
        $this->saveDraft();
    }

    /* ------------------------------------------------------------ lists inside sections */

    public function addItem(string $id, string $field): void
    {
        $i = $this->indexOf($id);
        $type = $this->site['sections'][$i]['type'];
        $config = ShopSite::SECTIONS[$type]['fields'][$field] ?? abort(404);

        $blank = match ($config['type']) {
            'reviews' => ['quote' => '', 'name' => ''],
            'faq' => ['question' => '', 'answer' => ''],
            'pairs' => ['before' => null, 'after' => null, 'caption' => ''],
            'reels' => ['url' => '', 'cover' => null, 'media' => null],
            'stats' => ['value' => '', 'label' => ''],
            'awards' => ['text' => ''],
            'jobs' => ['title' => '', 'kind' => '', 'details' => ''],
            default => abort(404),
        };

        if (count($this->site['sections'][$i]['settings'][$field]) < $config['max']) {
            $this->site['sections'][$i]['settings'][$field][] = $blank;
        }
        // Not saved until something is typed or uploaded: a blank item is never shown anyway.
    }

    public function removeItem(string $id, string $field, int $index): void
    {
        $i = $this->indexOf($id);
        array_splice($this->site['sections'][$i]['settings'][$field], $index, 1);
        $this->pairUploads = [];
        $this->saveDraft('soft');
    }

    /** Move an item (a photo, question, review…) earlier or later in its list. */
    public function moveItem(string $id, string $field, int $index, int $to): void
    {
        $i = $this->indexOf($id);
        $items = $this->site['sections'][$i]['settings'][$field] ?? abort(404);
        if (! isset($items[$index])) {
            return;
        }

        $item = array_splice($items, $index, 1)[0];
        array_splice($items, max(0, min(count($items), $to)), 0, [$item]);
        $this->site['sections'][$i]['settings'][$field] = $items;
        $this->saveDraft('soft');
    }

    /** wire:sort callback for the open gallery's photos. */
    public function sortPhotos(string $index, int $position): void
    {
        $this->moveItem($this->editing, 'images', (int) $index, $position);
    }

    public function addOffer(string $id, $serviceId): void
    {
        $i = $this->indexOf($id);
        $serviceId = (int) $serviceId;
        if ($serviceId && $this->shop->services()->whereKey($serviceId)->exists()) {
            $this->site['sections'][$i]['settings']['items'][] = ['service' => $serviceId, 'badge' => ''];
            $this->saveDraft('soft');
        }
    }

    /* ------------------------------------------------------------ images */

    public function updatedHeroUpload(): void
    {
        $this->validate(['heroUpload' => ['image', 'max:'.self::MAX_UPLOAD_KB]], $this->photoMessages('heroUpload'));

        $i = $this->indexOf($this->editing);
        $this->site['sections'][$i]['settings']['image'] = ImageUpload::store($this->heroUpload, ShopSite::uploadFolder($this->shop));
        $this->site['sections'][$i]['settings']['focus'] = '50,50';
        $this->heroUpload = null;
        $this->saveDraft('soft');
    }

    public function removeHeroImage(string $id): void
    {
        $this->site['sections'][$this->indexOf($id)]['settings']['image'] = null;
        $this->saveDraft('soft');
    }

    public function updatedGalleryUploads(): void
    {
        $this->validate(['galleryUploads.*' => ['image', 'max:'.self::MAX_UPLOAD_KB]], $this->photoMessages('galleryUploads.*'));

        $i = $this->indexOf($this->editing);
        // The Gallery's photos, or Brands we use's logos.
        $max = ShopSite::SECTIONS[$this->site['sections'][$i]['type']]['fields']['images']['max'] ?? abort(404);
        $images = $this->site['sections'][$i]['settings']['images'];

        foreach ($this->galleryUploads as $upload) {
            if (count($images) >= $max) {
                Flux::toast(variant: 'warning', text: "This section holds up to $max pictures.");
                break;
            }
            $images[] = ['path' => ImageUpload::store($upload, ShopSite::uploadFolder($this->shop)), 'caption' => ''];
        }

        $this->site['sections'][$i]['settings']['images'] = $images;
        $this->galleryUploads = [];
        $this->saveDraft('soft');
    }

    public function removeGalleryImage(string $id, int $index): void
    {
        $this->removeItem($id, 'images', $index);
    }

    /** $key is "<pair index>.before" or "<pair index>.after". */
    public function updatedPairUploads($value, string $key): void
    {
        if (! preg_match('/^(\d+)\.(before|after)$/', $key, $m)) {
            return;
        }

        $this->validate(["pairUploads.$key" => ['image', 'max:'.self::MAX_UPLOAD_KB]], $this->photoMessages("pairUploads.$key"));

        $i = $this->indexOf($this->editing);
        if (isset($this->site['sections'][$i]['settings']['items'][$m[1]])) {
            $this->site['sections'][$i]['settings']['items'][$m[1]][$m[2]] = ImageUpload::store($value, ShopSite::uploadFolder($this->shop));
        }

        $this->pairUploads = [];
        $this->saveDraft('soft');
    }

    /** $key is the reel's index in the open Reels section. */
    public function updatedReelUploads($value, string $key): void
    {
        if (! ctype_digit($key)) {
            return;
        }

        $this->validate(["reelUploads.$key" => ['image', 'max:'.self::MAX_UPLOAD_KB]], $this->photoMessages("reelUploads.$key"));

        $i = $this->indexOf($this->editing);
        if (isset($this->site['sections'][$i]['settings']['urls'][$key])) {
            $this->site['sections'][$i]['settings']['urls'][$key]['cover'] = ImageUpload::store($value, ShopSite::uploadFolder($this->shop), 900);
        }

        $this->reelUploads = [];
        $this->saveDraft('soft');
    }

    public function removeReelCover(string $id, int $index): void
    {
        $i = $this->indexOf($id);
        if (isset($this->site['sections'][$i]['settings']['urls'][$index])) {
            $this->site['sections'][$i]['settings']['urls'][$index]['cover'] = null;
            $this->saveDraft('soft');
        }
    }

    public function removePairImage(string $id, int $index, string $side): void
    {
        abort_unless(in_array($side, ['before', 'after'], true), 404);
        $this->site['sections'][$this->indexOf($id)]['settings']['items'][$index][$side] = null;
        $this->saveDraft('soft');
    }

    public function updatedShareUpload(): void
    {
        $this->validate(['shareUpload' => ['image', 'max:'.self::MAX_UPLOAD_KB]], $this->photoMessages('shareUpload'));

        $this->site['seo']['image'] = ImageUpload::store($this->shareUpload, ShopSite::uploadFolder($this->shop), 1200);
        $this->shareUpload = null;
        $this->saveDraft();
    }

    public function updatedFaviconUpload(): void
    {
        // Not SVG: it could carry scripts, and it's served from the site's own address.
        $this->validate(['faviconUpload' => ['file', 'mimes:png,jpg,jpeg,webp,gif,ico', 'max:2048']], [
            'faviconUpload.mimes' => 'Use a PNG, JPG, WebP, GIF or ICO file.',
            'faviconUpload.max' => 'The icon must be 2 MB or smaller.',
        ]);

        $this->site['seo']['favicon'] = ImageUpload::icon($this->faviconUpload, ShopSite::uploadFolder($this->shop));
        $this->faviconUpload = null;
        $this->saveDraft();
    }

    public function removeFavicon(): void
    {
        $this->site['seo']['favicon'] = null;
        $this->saveDraft();
    }

    public function removeShareImage(): void
    {
        $this->site['seo']['image'] = null;
        $this->saveDraft();
    }

    /* ------------------------------------------------------------ style */

    public function useTemplate(string $template): void
    {
        abort_unless(isset(ShopSite::TEMPLATES[$template]), 404);

        $this->site['brand_color'] = ShopSite::brandForTemplate($this->site['brand_color'], $this->site['template'], $template);
        $this->site['template'] = $template;
        $this->saveDraft();
    }

    /** Replace the sections with the template's starting set. Can be undone. */
    public function resetToTemplate(): void
    {
        $site = ShopSite::defaultFor($this->shop, $this->site['template'])->toArray();
        $site['brand_color'] = $this->site['brand_color'];
        $site['fonts'] = $this->site['fonts'];
        $site['seo'] = $this->site['seo'];
        $site['header'] = $this->site['header'];
        $site['colors'] = $this->site['colors'] ?? [];
        $this->site = $site;
        $this->editing = null;
        $this->saveDraft();
    }

    /**
     * A whole fresh design for the shop's type of business: look, sections and wording.
     * Their photos and words come along, and it can be undone.
     */
    public function designForMe(): void
    {
        $this->site = \App\Support\SiteDesigner::design($this->shop, $this->site);
        $this->editing = null;
        $this->saveDraft();

        Flux::toast(heading: 'A fresh design, made for you', text: 'Not quite right? Press it again for another, or Undo to go back.');
    }

    /* ------------------------------------------------------------ undo & history */

    public function undo(): void
    {
        $this->stepHistory('undo', 'redo');
    }

    public function redo(): void
    {
        $this->stepHistory('redo', 'undo');
    }

    #[Computed]
    public function canUndo(): bool
    {
        return ! empty($this->history()['undo']);
    }

    #[Computed]
    public function canRedo(): bool
    {
        return ! empty($this->history()['redo']);
    }

    #[Computed]
    public function versions()
    {
        return SiteVersion::where('shop_id', $this->shop->id)->with('user:id,name')->latest('id')->get();
    }

    /** Put a published version back in the editor. It goes live when published again. */
    public function restoreVersion(int $id): void
    {
        $version = SiteVersion::where('shop_id', $this->shop->id)->findOrFail($id);

        $this->site = $version->site;
        $this->editing = null;
        $this->showHistory = false;
        $this->saveDraft();

        Flux::toast(text: 'Restored to the editor. Publish when you\'re ready for visitors to see it.');
    }

    /* ------------------------------------------------------------ publishing */

    /** Make the site public, or hide it again (it stays open to the team). */
    public function togglePublished(): void
    {
        $this->shop->update(['is_published' => ! $this->shop->is_published]);
        unset($this->shop);

        Flux::toast(variant: 'success', text: $this->shop->is_published ? 'Your website is live!' : 'Website hidden. Only you and your team can see it.');
    }

    public function saveWebsite(): void
    {
        $data = $this->validate([
            'tagline' => ['nullable', 'string', 'max:120'],
            'instagram_url' => ['nullable', 'url:https', 'max:255'],
            'facebook_url' => ['nullable', 'url:https', 'max:255'],
            'tiktok_url' => ['nullable', 'url:https', 'max:255'],
        ], [
            '*.url' => 'Enter the full link, starting with https://',
        ]);

        $this->shop->update(array_map(fn ($v) => $v === '' ? null : $v, $data));
        Flux::toast(variant: 'success', text: 'Saved.');
    }

    public function publish(): void
    {
        $shop = $this->shop;
        $site = ShopSite::fromArray($this->site, $shop)->toArray();

        // Keep what was live before the first recorded publish, so there's something to go back to.
        if ($shop->site && ! SiteVersion::where('shop_id', $shop->id)->exists()) {
            SiteVersion::record($shop, $shop->site()->toArray(), null);
        }

        $shop->update(['site' => $site]);
        SiteVersion::record($shop, $site, auth()->user());
        unset($this->shop, $this->versions);

        Flux::toast(variant: 'success', text: $this->shop->is_published ? 'Your changes are live!' : 'Saved. Press "Make it live" when you\'re ready for visitors to see it.');
    }

    public function discard(): void
    {
        $this->remember($this->site);
        $this->shop->update(['site_draft' => null]);
        unset($this->shop, $this->canUndo, $this->canRedo);

        $this->site = $this->shop->site()->toArray();
        $this->editing = null;
        $this->dispatch('site-draft-saved', mode: 'full');
        $this->syncPins();
        Flux::toast(text: 'Changes discarded. Use Undo if you change your mind.');
    }

    #[Computed]
    public function hasChanges(): bool
    {
        return $this->shop->hasUnpublishedSiteChanges();
    }

    /* ------------------------------------------------------------ helpers */

    /**
     * Clean the draft (so the editor always shows what will be saved), store it, remember the
     * previous version for Undo, and tell the preview ('soft' redraws the sections, 'full' reloads).
     * Typing in one field counts as one undo step while it carries on.
     */
    private function saveDraft(string $mode = 'full', ?string $coalesce = null, bool $remember = true): void
    {
        $before = $this->shop->site(draft: true)->toArray();
        $typed = $coalesce ? data_get($this->site, substr($coalesce, 5)) : null;
        $this->site = $clean = ShopSite::fromArray($this->site, $this->shop)->toArray();

        // Leave the box being typed in as it is, so a pause doesn't eat the space at the end.
        // The saved copy is still the tidied one.
        if (is_string($typed) && $typed !== ($tidy = data_get($clean, substr($coalesce, 5))) && is_string($tidy) && trim($typed) === $tidy) {
            data_set($this->site, substr($coalesce, 5), $typed);
        }

        if ($remember && $before != $clean) {
            $this->remember($before, $coalesce);
        }

        $this->shop->update(['site_draft' => $clean]);
        unset($this->shop, $this->hasChanges, $this->canUndo, $this->canRedo);

        $this->dispatch('site-draft-saved', mode: $mode);
        $this->syncPins();
    }

    private function remember(array $state, ?string $coalesce = null): void
    {
        $history = $this->history();
        $continuing = $coalesce && $history['last'] === $coalesce && now()->timestamp - $history['at'] < 10;

        if (! $continuing) {
            $history['undo'] = array_slice([...$history['undo'], $state], -self::UNDO_STEPS);
        }
        $history['redo'] = [];
        $history['last'] = $coalesce;
        $history['at'] = now()->timestamp;

        Cache::put($this->historyKey(), $history, now()->addDay());
    }

    private function stepHistory(string $from, string $to): void
    {
        $history = $this->history();
        if (empty($history[$from])) {
            return;
        }

        $history[$to][] = $this->site;
        $this->site = array_pop($history[$from]);
        $history['last'] = null;
        Cache::put($this->historyKey(), $history, now()->addDay());

        if (! collect($this->site['sections'])->contains('id', $this->editing)) {
            $this->editing = null;
        }
        $this->saveDraft(remember: false);
    }

    private function history(): array
    {
        return Cache::get($this->historyKey()) ?? ['undo' => [], 'redo' => [], 'last' => null, 'at' => 0];
    }

    private function historyKey(): string
    {
        return 'site-builder-history:'.$this->shop->id.':'.auth()->id();
    }

    private function insert(array $section, int $at): void
    {
        array_splice($this->site['sections'], $at, 0, [$section]);
    }

    /** Below the section being edited; announcements at the very top; otherwise above the location / closing banner. */
    private function positionFor(string $type): int
    {
        if ($type === 'announcement') {
            return 0;
        }

        if ($this->editing && ($i = collect($this->site['sections'])->search(fn ($s) => $s['id'] === $this->editing)) !== false) {
            return $i + 1;
        }

        $at = collect($this->site['sections'])->search(fn ($s) => in_array($s['type'], ['visit', 'cta']));

        return $at === false ? count($this->site['sections']) : $at;
    }

    private function hasRoom(): bool
    {
        if (count($this->site['sections']) >= ShopSite::MAX_SECTIONS) {
            Flux::toast(variant: 'warning', text: 'That\'s the most sections a page can have.');

            return false;
        }

        return true;
    }

    private function photoMessages(string $field): array
    {
        return [
            "$field.image" => 'Photos must be images (JPG, PNG, GIF or WebP).',
            "$field.max" => 'Each photo must be 10 MB or smaller.',
        ];
    }

    private function indexOf(?string $id): int
    {
        $index = collect($this->site['sections'])->search(fn ($s) => $s['id'] === $id);
        abort_if($index === false, 404);

        return $index;
    }

    /** What the section picker's sketches are drawn with: the shop's own look, name, photos, services and team. */
    public function pickerPreview(): array
    {
        $shop = $this->shop;
        $draft = ShopSite::fromArray($this->site, $shop);
        $sections = collect($this->site['sections']);
        $hours = $shop->openingHours()->get()->groupBy('day_of_week');

        return [
            'css' => $draft->cssVariables(),
            'fonts' => $draft->fontUrls(),
            'name' => $shop->name,
            'logo' => $shop->logoUrl(),
            'eyebrow' => $shop->typeName('Barbershop').($shop->city ? ' · '.$shop->city : ''),
            'tagline' => $shop->tagline ?: 'Book your next appointment online in seconds.',
            'about' => $shop->description ?: 'Tell clients who you are: how you started, what you\'re known for, and what to expect when they walk through the door. A friendly few lines go a long way.',
            'photo' => ShopSite::imageUrl($sections->firstWhere('type', 'hero')['settings']['image'] ?? null) ?? $shop->coverUrl(),
            'photos' => collect($sections->firstWhere('type', 'gallery')['settings']['images'] ?? [])
                ->map(fn ($img) => ShopSite::imageUrl($img['path'] ?? null))->filter()->take(8)->values()->all(),
            'services' => $shop->services()->active()->take(3)->get()
                ->map(fn ($s) => [$s->name, $s->formattedPrice(), $s->duration_minutes])
                ->concat([['Haircut', '£20', 30], ['Skin fade', '£25', 45], ['Beard trim', '£12', 15]])->unique(0)->take(3)->values()->all(),   // topped up with examples
            'team' => $shop->staff()->bookable()->take(4)->get()->map(fn ($m) => [$m->name, $m->avatarUrl(), $m->initials()])->all(),
            'address' => $shop->fullAddress() ?: '12 Main Street, Your Town',
            'phone' => $shop->phone,
            'hours' => collect(\App\Models\WorkingHour::DAYS)->take(3)->map(fn ($day, $dow) => [substr($day, 0, 3),
                $hours->has($dow) ? $hours[$dow]->map(fn ($h) => substr($h->starts_at, 0, 5).'–'.substr($h->ends_at, 0, 5))->implode(', ') : ($hours->isEmpty() ? '9:00–18:00' : 'Closed')])->values()->all(),
            'policy' => $draft->policyLines(),
        ];
    }

    public function with(): array
    {
        $previewUrl = $this->shop->previewUrl();
        $parts = parse_url($previewUrl);

        return [
            'draft' => ShopSite::fromArray($this->site, $this->shop),
            'previewUrl' => $previewUrl,
            'previewOrigin' => $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''),
            'serviceChoices' => $this->shop->services()->active()->bookableAlone()->orderBy('name')->get(['id', 'name', 'price']),
        ];
    }
}; ?>

<div class="-m-6 lg:-m-8">
    {{-- Top bar --}}
    <div class="sticky top-0 z-20 flex flex-wrap items-center gap-2 border-b border-zinc-200 bg-white px-6 py-3 dark:border-zinc-700 dark:bg-zinc-800">
        <div class="mr-auto">
            <flux:heading size="lg">Website</flux:heading>
            <flux:text class="text-xs">
                @if (! $this->shop->is_published)
                    <span class="text-amber-600 dark:text-amber-400">Not live yet</span>, only you and your team can see your site.
                @elseif ($this->hasChanges)
                    <span class="text-green-600 dark:text-green-400">Live</span> · <span class="text-amber-600 dark:text-amber-400">unpublished changes</span>, visitors still see the last published version.
                @else
                    <span class="text-green-600 dark:text-green-400">Live</span> · everything is published.
                @endif
                @if ($this->shop->is_published)
                    <button type="button" wire:click="togglePublished" wire:confirm="Hide your website from the public? You and your team can still see it, and clients can't book online until it's live again." class="ml-1 underline hover:text-zinc-800 dark:hover:text-zinc-200">Hide site</button>
                @endif
            </flux:text>
        </div>
        <div class="flex items-center">
            <flux:button size="sm" variant="ghost" icon="arrow-uturn-left" wire:click="undo" :disabled="! $this->canUndo" aria-label="Undo" title="Undo" />
            <flux:button size="sm" variant="ghost" icon="arrow-uturn-right" wire:click="redo" :disabled="! $this->canRedo" aria-label="Redo" title="Redo" />
        </div>
        <button type="button" wire:click="designForMe" wire:loading.attr="disabled" wire:target="designForMe"
            title="A whole new design for your type of business. Your photos and words are kept, and you can undo it."
            class="group inline-flex h-8 items-center gap-1.5 rounded-lg bg-linear-to-r from-violet-600 via-fuchsia-500 to-pink-500 px-3 text-sm font-medium text-white shadow-sm shadow-fuchsia-500/30 transition hover:brightness-110 disabled:opacity-80">
            <flux:icon.sparkles variant="micro" class="transition group-hover:rotate-12" wire:loading.class="animate-spin" wire:target="designForMe" />
            <span wire:loading.remove wire:target="designForMe">Design it for me</span>
            <span wire:loading wire:target="designForMe">Designing…</span>
        </button>
        <flux:button size="sm" variant="ghost" icon="clock" wire:click="$set('showHistory', true)">History</flux:button>
        @if ($this->shop->is_published)
            <flux:button size="sm" variant="ghost" icon="arrow-top-right-on-square" :href="$this->shop->bookingUrl()" target="_blank">View live site</flux:button>
        @else
            {{-- Hidden sites open for the team only, showing the last published version. --}}
            <flux:button size="sm" variant="ghost" icon="eye" :href="$this->shop->bookingUrl()" target="_blank"
                title="Only you and your team can see it until you make it live">View site (not live yet)</flux:button>
        @endif
        @if ($this->hasChanges)
            <flux:button size="sm" variant="ghost" wire:click="discard" wire:confirm="Throw away your unpublished changes?">Discard</flux:button>
        @endif
        <flux:button size="sm" variant="primary" wire:click="publish" :disabled="! $this->hasChanges">Publish</flux:button>
    </div>

    @unless ($this->shop->is_published)
        <flux:callout icon="eye-slash" class="m-6 mb-0" variant="warning">
            <flux:callout.text>Your website is hidden from the public, and clients can't book online yet. When you're happy with it, make it live.</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" variant="primary" icon="rocket-launch" wire:click="togglePublished">Make it live</flux:button>
            </x-slot>
        </flux:callout>
    @endunless

    <div class="grid gap-6 p-6 xl:grid-cols-[420px_1fr]">
        {{-- Editor --}}
        <div class="min-w-0 space-y-4">
            <div class="grid grid-cols-3 gap-1 rounded-lg bg-zinc-100 p-1 dark:bg-zinc-900" role="tablist">
                @foreach (['sections' => ['Sections', 'bars-3'], 'style' => ['Style', 'paint-brush'], 'sharing' => ['Sharing', 'globe-alt']] as $key => [$label, $icon])
                    <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                        @class([
                            'flex items-center justify-center gap-2 rounded-md px-3 py-1.5 text-sm font-medium transition',
                            'bg-white shadow-xs dark:bg-zinc-700' => $tab === $key,
                            'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' => $tab !== $key,
                        ])>
                        <flux:icon :name="$icon" class="size-4" /> {{ $label }}
                    </button>
                @endforeach
            </div>

            @if ($tab === 'sections')
                <flux:text class="text-sm">Drag to reorder, or click a section here or in the preview to edit it.</flux:text>

                {{-- Sections only move by their own grip, so the gallery's photo list inside an open section can be dragged too. --}}
                <div wire:sort="reorder" wire:sort:config="{ handle: '[data-section-handle]' }" class="space-y-2">
                    @foreach ($site['sections'] as $i => $section)
                        @php($type = ShopSite::SECTIONS[$section['type']])
                        <div wire:sort:item="{{ $section['id'] }}" wire:key="section-{{ $section['id'] }}"
                            x-data="{ opening: false }"
                            x-on:site-opening.window="opening = $event.detail.id === '{{ $section['id'] }}'"
                            x-on:site-editing.window="opening = false"
                            @class([
                                'rounded-lg border bg-white dark:bg-zinc-900',
                                'border-violet-500 ring-1 ring-violet-500' => $editing === $section['id'],
                                'border-zinc-200 dark:border-zinc-700' => $editing !== $section['id'],
                            ])>
                            <div class="flex items-center gap-1 p-2">
                                <button type="button" wire:sort:handle data-section-handle class="cursor-grab rounded p-1 text-zinc-400 hover:text-zinc-700 active:cursor-grabbing dark:hover:text-zinc-200" aria-label="Drag to reorder">
                                    <flux:icon.bars-3 class="size-4" />
                                </button>
                                <button type="button" wire:click="edit('{{ $section['id'] }}')" x-on:click="opening = true" @class(['flex min-w-0 flex-1 items-center gap-2 text-left', 'opacity-50' => ! $section['enabled']])
                                    aria-expanded="{{ $editing === $section['id'] ? 'true' : 'false' }}">
                                    <flux:icon :name="$type['icon']" class="size-4 shrink-0 text-zinc-500" x-show="! opening" />
                                    <flux:icon.loading class="size-4 shrink-0 text-violet-600 dark:text-violet-400" x-show="opening" x-cloak />
                                    <span class="truncate text-sm font-medium">
                                        {{ $type['label'] }}
                                        @if ($type['multiple'] && $section['settings']['heading'])
                                            <span class="font-normal text-zinc-500">· {{ $section['settings']['heading'] }}</span>
                                        @endif
                                    </span>
                                    @if ($section['type'] === 'announcement' && $draft->announcementExpired($section))
                                        <flux:badge size="sm">Ended</flux:badge>
                                    @elseif (! $draft->hasContent($section) && $section['enabled'])
                                        <flux:badge size="sm" color="amber">Empty</flux:badge>
                                    @endif
                                </button>
                                <div class="flex shrink-0 items-center">
                                    <flux:button size="xs" variant="ghost" icon="chevron-up" wire:click="move('{{ $section['id'] }}', -1)" :disabled="$i === 0" aria-label="Move {{ $type['label'] }} up" />
                                    <flux:button size="xs" variant="ghost" icon="chevron-down" wire:click="move('{{ $section['id'] }}', 1)" :disabled="$loop->last" aria-label="Move {{ $type['label'] }} down" />
                                    @unless ($type['required'])
                                        <flux:button size="xs" variant="ghost" :icon="$section['enabled'] ? 'eye' : 'eye-slash'" wire:click="toggle('{{ $section['id'] }}')" :aria-label="$section['enabled'] ? 'Hide '.$type['label'] : 'Show '.$type['label']" />
                                    @endunless
                                </div>
                            </div>

                            @if ($editing === $section['id'])
                                @php($base = "site.sections.$i")
                                {{-- Below xl the list sits far from the preview, so the settings slide up as a sheet instead. --}}
                                <div class="fixed inset-0 z-40 bg-black/40 xl:hidden" wire:click="open(null)" aria-hidden="true"></div>
                                <div data-section-sheet role="dialog" aria-label="Edit {{ $type['label'] }}"
                                    class="fixed inset-x-0 bottom-0 z-50 max-h-[75vh] overflow-y-auto overscroll-contain rounded-t-2xl bg-white shadow-2xl dark:bg-zinc-900 xl:static xl:z-auto xl:max-h-none xl:overflow-visible xl:rounded-none xl:bg-transparent xl:shadow-none dark:xl:bg-transparent">
                                <div class="sticky top-0 z-10 flex items-center gap-2 border-b border-zinc-200 bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900 xl:hidden">
                                    <flux:icon :name="$type['icon']" class="size-4 text-zinc-500" />
                                    <flux:heading class="flex-1">{{ $type['label'] }}</flux:heading>
                                    <flux:button size="sm" variant="primary" wire:click="open(null)">Done</flux:button>
                                </div>
                                <div class="space-y-4 border-zinc-200 p-4 dark:border-zinc-700 xl:border-t">
                                    <flux:text class="text-sm">{{ $type['description'] }}</flux:text>

                                    @foreach ($type['fields'] as $key => $field)
                                        @php($model = "$base.settings.$key")
                                        @php($value = $section['settings'][$key])
                                        @php($placeholder = $field['placeholder'] ?? $field['default'] ?? null)
                                        @if ($section['type'] === 'hero' && $key === 'heading') @php($placeholder = $this->shop->name) @endif
                                        @if ($section['type'] === 'hero' && $key === 'subheading' && $this->shop->tagline) @php($placeholder = $this->shop->tagline) @endif
                                        @continue($key === 'image_alt' && ! $section['settings']['image'])
                                        @continue(isset($field['layouts']) && ! in_array($section['settings']['layout'] ?? null, $field['layouts'], true))

                                        @switch($field['type'])
                                            @case('text')
                                                <flux:input wire:model.live.debounce.600ms="{{ $model }}" :label="$field['label']" :placeholder="$placeholder" maxlength="{{ $field['max'] }}" :description="$field['description'] ?? null" />
                                                @break

                                            @case('textarea')
                                                <flux:textarea wire:model.live.debounce.600ms="{{ $model }}" :label="$field['label']" :placeholder="$placeholder" rows="5" maxlength="{{ $field['max'] }}" />
                                                @break

                                            @case('select')
                                                <flux:select wire:model.live="{{ $model }}" :label="$field['label']">
                                                    @foreach ($field['options'] as $optionValue => $label)
                                                        <flux:select.option :value="$optionValue">{{ $label }}</flux:select.option>
                                                    @endforeach
                                                </flux:select>
                                                @break

                                            @case('toggle')
                                                <flux:switch wire:model.live="{{ $model }}" :label="$field['label']" :description="$field['description'] ?? null" />
                                                @break

                                            @case('date')
                                                <div class="flex items-end gap-2">
                                                    <flux:input type="date" wire:model.live="{{ $model }}" :label="$field['label']" class="flex-1" />
                                                    @if ($value)
                                                        <flux:button variant="ghost" wire:click="$set('{{ $model }}', '')">Clear</flux:button>
                                                    @endif
                                                </div>
                                                <flux:description class="-mt-2">{{ $field['description'] }}</flux:description>
                                                @break

                                            @case('video')
                                                <flux:input wire:model.live.debounce.600ms="{{ $model }}" :label="$field['label']" :placeholder="$placeholder" />
                                                @if ($value && ! ShopSite::videoEmbedUrl($value))
                                                    <flux:text class="-mt-2 text-sm text-amber-600 dark:text-amber-400">{{ ShopSite::reelEmbed($value) ? 'For Instagram or TikTok, add a Reels section instead: this one plays YouTube and Vimeo.' : "That doesn't look like a YouTube or Vimeo link. Copy it from the Share button under the video." }}</flux:text>
                                                @else
                                                    <flux:description class="-mt-2">Paste a YouTube or Vimeo link.</flux:description>
                                                @endif
                                                @break

                                            @case('reels')
                                                <div class="space-y-2">
                                                    @include('partials.site-builder.instagram-picker', ['items' => (array) $value])
                                                    <flux:label>{{ $field['label'] }}</flux:label>
                                                    @foreach ((array) $value as $r => $reelItem)
                                                        @php($reelUrl = $reelItem['url'] ?? '')
                                                        @php($reel = ShopSite::reelEmbed($reelUrl))
                                                        @php($coverUrl = ShopSite::imageUrl($reelItem['cover'] ?? null))
                                                        <div wire:key="reel-{{ $section['id'] }}-{{ $r }}" class="rounded-lg border border-zinc-200 p-2 dark:border-zinc-700">
                                                            @php($ownMedia = ($reelItem['media'] ?? null) ? ($this->instagramMedia[$reelItem['media']] ?? null) : null)
                                                            <div class="flex items-center gap-2">
                                                                @if ($reelItem['media'] ?? null)
                                                                    {{-- Chosen from the connected Instagram. --}}
                                                                    @if ($ownMedia['poster'] ?? null)
                                                                        <img src="{{ $ownMedia['poster'] }}" alt="" class="h-12 w-8 shrink-0 rounded object-cover" />
                                                                    @endif
                                                                    <div class="min-w-0 flex-1 text-sm">
                                                                        <div class="truncate font-medium text-zinc-800 dark:text-white">{{ ($ownMedia['caption'] ?? '') ?: 'Instagram reel' }}</div>
                                                                        <div class="text-xs text-zinc-500">{{ $ownMedia ? 'From your Instagram · plays in your own player' : 'Plays as an Instagram embed until Instagram is connected again' }}</div>
                                                                    </div>
                                                                @else
                                                                    <flux:input wire:model.live.debounce.600ms="{{ $model }}.{{ $r }}.url" placeholder="https://www.instagram.com/reel/…" class="flex-1" aria-label="Reel link {{ $r + 1 }}" />
                                                                @endif
                                                                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeItem('{{ $section['id'] }}', '{{ $key }}', {{ $r }})" aria-label="Remove this reel" />
                                                            </div>
                                                            @if ($reelItem['media'] ?? null)
                                                            @elseif ($reel)
                                                                <div class="mt-1 flex items-center gap-1.5 text-xs text-zinc-500">
                                                                    <flux:icon.check-circle variant="micro" class="text-emerald-600" />
                                                                    {{ $reel['platform'] === 'tiktok' ? 'TikTok video' : 'Instagram reel' }}
                                                                </div>
                                                            @elseif (filled($reelUrl))
                                                                <div class="mt-1 text-xs text-amber-700 dark:text-amber-400">
                                                                    @if (Str::contains($reelUrl, ['vm.tiktok', 'tiktok.com/t/']))
                                                                        TikTok's short links don't say which video it is. Open the link in your browser and copy the full address instead.
                                                                    @else
                                                                        Not an Instagram or TikTok video link.
                                                                    @endif
                                                                </div>
                                                            @endif
                                                            {{-- Cover photo shown on the play button until the reel is played. --}}
                                                            <div class="mt-2 flex items-center gap-2">
                                                                @if ($coverUrl)
                                                                    <img src="{{ $coverUrl }}" alt="" class="h-12 w-8 shrink-0 rounded object-cover" />
                                                                @endif
                                                                <label class="cursor-pointer text-xs font-medium text-zinc-600 hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-white">
                                                                    <span wire:loading.remove wire:target="reelUploads.{{ $r }}">{{ $coverUrl ? 'Change cover photo' : '+ Cover photo' }}</span>
                                                                    <span wire:loading wire:target="reelUploads.{{ $r }}">Uploading…</span>
                                                                    <input type="file" accept="image/*" class="sr-only" wire:model="reelUploads.{{ $r }}" />
                                                                </label>
                                                                @if ($coverUrl)
                                                                    <button type="button" wire:click="removeReelCover('{{ $section['id'] }}', {{ $r }})" class="text-xs text-zinc-500 hover:text-red-600">Remove</button>
                                                                @endif
                                                            </div>
                                                            <flux:error name="reelUploads.{{ $r }}" />
                                                        </div>
                                                    @endforeach
                                                    @if (count((array) $value) < $field['max'])
                                                        <flux:button size="sm" icon="plus" wire:click="addItem('{{ $section['id'] }}', '{{ $key }}')">Add a reel</flux:button>
                                                    @endif
                                                    <flux:description>Paste an Instagram or TikTok link (Share → Copy link), up to {{ $field['max'] }}. The account must be public. A cover photo, such as a still from the video, shows until it's played.</flux:description>
                                                </div>
                                                @break

                                            @case('image')
                                                <div class="space-y-2">
                                                    <flux:label>{{ $field['label'] }}</flux:label>
                                                    @if ($url = ShopSite::imageUrl($value))
                                                        {{-- Tap the important part of the photo so cropping never cuts it off. --}}
                                                        @php($focusModel = "$base.settings.focus")
                                                        @php([$fx, $fy] = explode(',', $section['settings']['focus'] ?? '50,50'))
                                                        <div class="relative" x-data>
                                                            <img src="{{ $url }}" alt="" class="w-full cursor-crosshair rounded-lg"
                                                                x-on:click="const r = $event.target.getBoundingClientRect();
                                                                    $wire.set(@js($focusModel), Math.round(($event.clientX - r.left) / r.width * 100) + ',' + Math.round(($event.clientY - r.top) / r.height * 100))" />
                                                            <span class="pointer-events-none absolute size-6 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-violet-600/70 shadow ring-2 ring-violet-600"
                                                                style="left: {{ (int) $fx }}%; top: {{ (int) $fy }}%"></span>
                                                            <flux:button size="xs" icon="x-mark" class="absolute right-2 top-2" wire:click="removeHeroImage('{{ $section['id'] }}')" aria-label="Remove photo" />
                                                        </div>
                                                        <flux:description>Tap the most important part (a face, your sign) and it stays in view however the photo is cropped.</flux:description>
                                                    @endif
                                                    <flux:input type="file" wire:model="heroUpload" accept="image/*" />
                                                    <div wire:loading wire:target="heroUpload" class="text-sm text-zinc-500">Uploading and optimising…</div>
                                                    <flux:error name="heroUpload" />
                                                    <flux:description>Up to 10 MB. We shrink it so your site stays fast. Not used by the "Centred text" style.</flux:description>
                                                </div>
                                                @break

                                            @case('focus')
                                                @break

                                            @case('pin')
                                                @if ($section['settings']['map'])
                                                {{-- Leaflet draws the map; it's left alone by Livewire and told about changes with "site-pin". --}}
                                                <div class="space-y-2">
                                                    <flux:label>{{ $field['label'] }}</flux:label>
                                                    <div wire:ignore
                                                        x-data="{
                                                            picker: null,
                                                            async init() {
                                                                this.picker = await window.siteMap(this.$refs.map, {
                                                                    pin: {{ json_encode(ShopSite::pin($section)) }},
                                                                    picker: true,
                                                                    onPick: (pin) => $wire.setPin('{{ $section['id'] }}', pin),
                                                                });
                                                            },
                                                        }"
                                                        x-on:site-pin.window="$event.detail.id === '{{ $section['id'] }}' && picker?.setPin($event.detail.pin)">
                                                        <div x-ref="map" class="relative z-0 h-64 overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700"></div>
                                                    </div>
                                                    <flux:error name="{{ $model }}" />
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <flux:button size="sm" icon="map-pin" wire:click="findPin('{{ $section['id'] }}')" wire:target="findPin" wire:loading.attr="disabled">Put it on my address</flux:button>
                                                        @if ($value)
                                                            <flux:button size="sm" variant="ghost" wire:click="setPin('{{ $section['id'] }}', '')">Remove pin</flux:button>
                                                        @endif
                                                    </div>
                                                    @if ($value)
                                                        <flux:description>Drag the pin, or tap the map, to put it right on your door.</flux:description>
                                                    @else
                                                        <flux:text class="text-sm text-amber-600 dark:text-amber-400">Tap the map where your shop is. The map shows on your site once there's a pin.</flux:text>
                                                    @endif
                                                </div>
                                                @endif
                                                @break

                                            @case('gallery')
                                                <div class="space-y-2">
                                                    <flux:label>{{ $field['label'] }} ({{ count($value) }}/{{ $field['max'] }})</flux:label>
                                                    @if ($value)
                                                        <div wire:sort="sortPhotos" class="space-y-2">
                                                            @foreach ($value as $n => $img)
                                                                <div wire:sort:item="{{ $n }}" wire:key="img-{{ $section['id'] }}-{{ $n }}-{{ md5($img['path']) }}" class="flex items-center gap-2 rounded-md border border-zinc-200 p-1.5 dark:border-zinc-700">
                                                                    <button type="button" wire:sort:handle class="cursor-grab p-1 text-zinc-400 active:cursor-grabbing" aria-label="Drag to reorder">
                                                                        <flux:icon.bars-2 class="size-4" />
                                                                    </button>
                                                                    <img src="{{ ShopSite::imageUrl($img['path']) }}" alt="" class="size-12 shrink-0 rounded object-cover" />
                                                                    <flux:input size="sm" wire:model.live.debounce.600ms="{{ $model }}.{{ $n }}.caption" placeholder="Caption (optional)" maxlength="120" class="flex-1" />
                                                                    <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="removeGalleryImage('{{ $section['id'] }}', {{ $n }})" aria-label="Remove photo" />
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                    @if (count($value) < $field['max'])
                                                        <flux:input type="file" wire:model="galleryUploads" accept="image/*" multiple />
                                                        <div wire:loading wire:target="galleryUploads" class="text-sm text-zinc-500">Uploading and optimising…</div>
                                                    @endif
                                                    <flux:error name="galleryUploads.*" />
                                                    <flux:description>Add several at once, up to 10 MB each. Drag to change the order. Captions help Google and people using screen readers.</flux:description>
                                                </div>
                                                @break

                                            @case('reviews')
                                                <div class="space-y-3">
                                                    <flux:label>{{ $field['label'] }}</flux:label>
                                                    @foreach ($value as $n => $review)
                                                        <div class="space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" wire:key="review-{{ $section['id'] }}-{{ $n }}">
                                                            <flux:textarea wire:model.live.debounce.600ms="{{ $model }}.{{ $n }}.quote" placeholder="What they said" rows="2" maxlength="400" />
                                                            <div class="flex gap-1">
                                                                <flux:input wire:model.live.debounce.600ms="{{ $model }}.{{ $n }}.name" placeholder="Their name" maxlength="60" class="flex-1" />
                                                                @include('partials.site-builder.item-buttons', ['id' => $section['id'], 'field' => $key, 'n' => $n, 'count' => count($value), 'what' => 'review'])
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                    @if (count($value) < $field['max'])
                                                        <flux:button size="sm" icon="plus" wire:click="addItem('{{ $section['id'] }}', '{{ $key }}')">Add a review</flux:button>
                                                    @endif
                                                    <flux:description>Only use real reviews from your clients.</flux:description>
                                                </div>
                                                @break

                                            @case('faq')
                                                <div class="space-y-3">
                                                    <flux:label>{{ $field['label'] }}</flux:label>
                                                    @foreach ($value as $n => $item)
                                                        <div class="space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" wire:key="faq-{{ $section['id'] }}-{{ $n }}">
                                                            <div class="flex gap-1">
                                                                <flux:input wire:model.live.debounce.600ms="{{ $model }}.{{ $n }}.question" placeholder="e.g. Is there parking nearby?" maxlength="160" class="flex-1" />
                                                                @include('partials.site-builder.item-buttons', ['id' => $section['id'], 'field' => $key, 'n' => $n, 'count' => count($value), 'what' => 'question'])
                                                            </div>
                                                            <flux:textarea wire:model.live.debounce.600ms="{{ $model }}.{{ $n }}.answer" placeholder="The answer" rows="2" maxlength="1000" />
                                                        </div>
                                                    @endforeach
                                                    @if (count($value) < $field['max'])
                                                        <flux:button size="sm" icon="plus" wire:click="addItem('{{ $section['id'] }}', '{{ $key }}')">Add a question</flux:button>
                                                    @endif
                                                </div>
                                                @break

                                            @case('offers')
                                                <div class="space-y-3">
                                                    <flux:label>{{ $field['label'] }}</flux:label>
                                                    @php($chosen = collect($value)->pluck('service')->all())
                                                    @foreach ($value as $n => $item)
                                                        @php($service = $serviceChoices->firstWhere('id', $item['service']))
                                                        {{-- Keyed by position too: the label box is bound to items.N, so after a move it must be redrawn, not reused. --}}
                                                        <div class="flex items-center gap-1 rounded-lg border border-zinc-200 p-2 dark:border-zinc-700" wire:key="offer-{{ $section['id'] }}-{{ $n }}-{{ $item['service'] }}">
                                                            <div class="min-w-0 flex-1">
                                                                <div @class(['truncate text-sm font-medium', 'text-zinc-400 line-through' => ! $service])>{{ $service?->name ?? 'Unavailable service' }}</div>
                                                                <flux:input size="sm" wire:model.live.debounce.600ms="{{ $model }}.{{ $n }}.badge" placeholder="Label, e.g. New or Offer (optional)" maxlength="24" class="mt-1" />
                                                            </div>
                                                            @include('partials.site-builder.item-buttons', ['id' => $section['id'], 'field' => $key, 'n' => $n, 'count' => count($value), 'what' => 'service'])
                                                        </div>
                                                    @endforeach
                                                    @if (count($value) < $field['max'] && ($left = $serviceChoices->whereNotIn('id', $chosen))->isNotEmpty())
                                                        <flux:select x-data x-on:change="$wire.addOffer('{{ $section['id'] }}', $event.target.value); $event.target.value = ''" placeholder="Add a service…">
                                                            @foreach ($left as $choice)
                                                                <flux:select.option :value="$choice->id">{{ $choice->name }} · {{ $this->shop->formatMoney($choice->price) }}</flux:select.option>
                                                            @endforeach
                                                        </flux:select>
                                                    @endif
                                                    <flux:description>Names, prices and times come from <flux:link :href="route('dashboard.services')" wire:navigate>Services</flux:link>, so they're always up to date.</flux:description>
                                                </div>
                                                @break

                                            @case('pairs')
                                                <div class="space-y-3">
                                                    <flux:label>{{ $field['label'] }}</flux:label>
                                                    @foreach ($value as $n => $pair)
                                                        <div class="space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" wire:key="pair-{{ $section['id'] }}-{{ $n }}">
                                                            <div class="grid grid-cols-2 gap-2">
                                                                @foreach (['before' => 'Before', 'after' => 'After'] as $side => $sideLabel)
                                                                    <div class="space-y-1">
                                                                        <div class="text-xs font-medium text-zinc-500">{{ $sideLabel }}</div>
                                                                        @if ($pair[$side])
                                                                            <div class="relative">
                                                                                <img src="{{ ShopSite::imageUrl($pair[$side]) }}" alt="" class="aspect-[4/5] w-full rounded-md object-cover" />
                                                                                <flux:button size="xs" icon="x-mark" class="absolute right-1 top-1" wire:click="removePairImage('{{ $section['id'] }}', {{ $n }}, '{{ $side }}')" aria-label="Remove {{ strtolower($sideLabel) }} photo" />
                                                                            </div>
                                                                        @else
                                                                            <label class="flex aspect-[4/5] cursor-pointer flex-col items-center justify-center gap-1 rounded-md border-2 border-dashed border-zinc-300 text-xs text-zinc-500 hover:border-zinc-400 dark:border-zinc-600">
                                                                                <flux:icon.photo class="size-5" /> Add photo
                                                                                <input type="file" accept="image/*" class="sr-only" wire:model="pairUploads.{{ $n }}.{{ $side }}" />
                                                                            </label>
                                                                            <div wire:loading wire:target="pairUploads.{{ $n }}.{{ $side }}" class="text-xs text-zinc-500">Uploading…</div>
                                                                        @endif
                                                                        <flux:error name="pairUploads.{{ $n }}.{{ $side }}" />
                                                                    </div>
                                                                @endforeach
                                                            </div>
                                                            <div class="flex gap-1">
                                                                <flux:input size="sm" wire:model.live.debounce.600ms="{{ $model }}.{{ $n }}.caption" placeholder="Caption (optional)" maxlength="120" class="flex-1" />
                                                                @include('partials.site-builder.item-buttons', ['id' => $section['id'], 'field' => $key, 'n' => $n, 'count' => count($value), 'what' => 'transformation'])
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                    @if (count($value) < $field['max'])
                                                        <flux:button size="sm" icon="plus" wire:click="addItem('{{ $section['id'] }}', '{{ $key }}')">Add a transformation</flux:button>
                                                    @endif
                                                    <flux:description>Use photos taken from the same angle. Visitors slide between them.</flux:description>
                                                </div>
                                                @break

                                            @case('url')
                                                <div>
                                                    <flux:input type="url" wire:model.live.debounce.600ms="{{ $model }}" :label="$field['label']" :placeholder="$placeholder" maxlength="255" :description="$field['description'] ?? null" />
                                                    @if (filled($value) && ! ShopSite::webLink($value))
                                                        <flux:text class="mt-1 text-xs text-amber-600 dark:text-amber-400">That doesn't look like a web address yet, so it won't be shown.</flux:text>
                                                    @endif
                                                </div>
                                                @break

                                            @case('service')
                                                <flux:select wire:model.live="{{ $model }}" :label="$field['label']" :description="$field['description'] ?? null">
                                                    <flux:select.option value="">Your most popular service{{ ($auto = $draft->freeTimesService(['settings' => ['service' => null]] + $section)) ? ' ('.$auto->name.')' : '' }}</flux:select.option>
                                                    @foreach ($this->shop->services()->active()->bookableAlone()->orderBy('sort_order')->orderBy('name')->get() as $option)
                                                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                                                    @endforeach
                                                </flux:select>
                                                @break

                                            @case('phone')
                                                <div>
                                                    <flux:input type="tel" wire:model.live.debounce.600ms="{{ $model }}" :label="$field['label']" :placeholder="$this->shop->phone ?: '07700 900123'" maxlength="24" :description="$field['description'] ?? null" />
                                                    @if (filled($value) && ! ShopSite::whatsappLink($value, $this->shop->country ?: 'GB'))
                                                        <flux:text class="mt-1 text-xs text-amber-600 dark:text-amber-400">Add the country code, like +44 7700 900123, so WhatsApp can find it.</flux:text>
                                                    @endif
                                                </div>
                                                @break

                                            @case('jobs')
                                                <div class="space-y-3">
                                                    <flux:label>{{ $field['label'] }}</flux:label>
                                                    @foreach ($value as $n => $item)
                                                        <div class="space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" wire:key="job-{{ $section['id'] }}-{{ $n }}">
                                                            <div class="flex gap-1">
                                                                <flux:input wire:model.live.debounce.600ms="{{ $model }}.{{ $n }}.title" placeholder="e.g. Experienced barber" maxlength="80" class="flex-1" aria-label="Role" />
                                                                @include('partials.site-builder.item-buttons', ['id' => $section['id'], 'field' => $key, 'n' => $n, 'count' => count($value), 'what' => 'role'])
                                                            </div>
                                                            <flux:input wire:model.live.debounce.600ms="{{ $model }}.{{ $n }}.kind" placeholder="e.g. Full-time, Part-time, Chair to rent" maxlength="40" aria-label="Type of role" />
                                                            <flux:textarea wire:model.live.debounce.600ms="{{ $model }}.{{ $n }}.details" placeholder="What the role involves, the pay or rent, and who you're looking for" rows="3" maxlength="600" aria-label="Details" />
                                                        </div>
                                                    @endforeach
                                                    @if (count($value) < $field['max'])
                                                        <flux:button size="sm" icon="plus" wire:click="addItem('{{ $section['id'] }}', '{{ $key }}')">Add a role</flux:button>
                                                    @endif
                                                </div>
                                                @break

                                            @case('stats')
                                                <div class="space-y-3">
                                                    <flux:label>{{ $field['label'] }}</flux:label>
                                                    @foreach ($value as $n => $item)
                                                        <div class="flex min-w-0 items-start gap-1" wire:key="stat-{{ $section['id'] }}-{{ $n }}">
                                                            {{-- Sized wrappers: a class on flux:input lands on the input, not on what the row lays out. --}}
                                                            <div class="w-20 shrink-0">
                                                                <flux:input wire:model.live.debounce.600ms="{{ $model }}.{{ $n }}.value" placeholder="10+" maxlength="12" aria-label="Figure" />
                                                            </div>
                                                            <div class="min-w-0 flex-1">
                                                                <flux:input wire:model.live.debounce.600ms="{{ $model }}.{{ $n }}.label" placeholder="e.g. Years in business" maxlength="40" aria-label="What it means" />
                                                            </div>
                                                            @include('partials.site-builder.item-buttons', ['id' => $section['id'], 'field' => $key, 'n' => $n, 'count' => count($value), 'what' => 'figure'])
                                                        </div>
                                                    @endforeach
                                                    @if (count($value) < $field['max'])
                                                        <flux:button size="sm" icon="plus" wire:click="addItem('{{ $section['id'] }}', '{{ $key }}')">Add a figure</flux:button>
                                                    @endif
                                                    <flux:description>Short and true: "2,000+" and "Happy clients", "15" and "Years cutting hair".</flux:description>
                                                </div>
                                                @break

                                            @case('awards')
                                                <div class="space-y-3">
                                                    <flux:label>{{ $field['label'] }}</flux:label>
                                                    @foreach ($value as $n => $item)
                                                        <div class="flex gap-1" wire:key="award-{{ $section['id'] }}-{{ $n }}">
                                                            <flux:input wire:model.live.debounce.600ms="{{ $model }}.{{ $n }}.text" placeholder="e.g. Hair Awards finalist 2025" maxlength="80" class="flex-1" />
                                                            @include('partials.site-builder.item-buttons', ['id' => $section['id'], 'field' => $key, 'n' => $n, 'count' => count($value), 'what' => 'award'])
                                                        </div>
                                                    @endforeach
                                                    @if (count($value) < $field['max'])
                                                        <flux:button size="sm" icon="plus" wire:click="addItem('{{ $section['id'] }}', '{{ $key }}')">Add an award or qualification</flux:button>
                                                    @endif
                                                </div>
                                                @break
                                        @endswitch
                                    @endforeach

                                    @if ($section['type'] === 'team')
                                        <flux:text class="text-sm">Photos, job titles and bios come from <flux:link :href="route('dashboard.staff')" wire:navigate>Team</flux:link>.</flux:text>
                                    @elseif ($section['type'] === 'enquiry')
                                        @php($enquiryTo = $this->shop->email ?: $this->shop->owner?->email)
                                        <flux:text class="text-sm">
                                            @if ($enquiryTo)
                                                Enquiries are emailed to {{ $enquiryTo }} and show under your bell. Reply to the email to answer them. Change the address in <flux:link :href="route('dashboard.settings')" wire:navigate>Settings</flux:link>.
                                            @else
                                                Add an email address in <flux:link :href="route('dashboard.settings')" wire:navigate>Settings</flux:link> so enquiries have somewhere to go. Until then this section is hidden.
                                            @endif
                                        </flux:text>
                                    @elseif ($section['type'] === 'freetimes')
                                        <flux:text class="text-sm">
                                            Times come from your opening hours, team and bookings, and update by themselves.
                                            @unless ($draft->hasContent($section))
                                                Hidden while there's nothing free in the next two weeks.
                                            @endunless
                                        </flux:text>
                                    @elseif ($section['type'] === 'instagram')
                                        @if ($this->instagram)
                                            <flux:text class="text-sm">
                                                Showing the latest posts from <strong>{{ '@'.$this->instagram->username }}</strong>. New posts appear within the hour.
                                                @unless ($draft->hasContent($section))
                                                    Instagram isn't sending any posts right now, so this section is hidden.
                                                @endunless
                                            </flux:text>
                                        @elseif (\App\Services\Instagram::availableTo($this->shop))
                                            <flux:text class="text-sm">Connect your Instagram (a Business or Creator account) and your latest posts appear here by themselves.</flux:text>
                                            <flux:button size="sm" variant="primary" :href="route('dashboard.instagram.connect')">Connect Instagram</flux:button>
                                        @else
                                            <flux:text class="text-sm">Connecting Instagram isn't open to every shop yet, so this section stays hidden for now. Until then, a Reels section can show posts you paste in.</flux:text>
                                        @endif
                                    @elseif ($section['type'] === 'brands')
                                        <flux:text class="text-sm">Logos with see-through or white backgrounds look best. Put each brand's name in its caption.</flux:text>
                                    @elseif ($section['type'] === 'contact')
                                        <flux:text class="text-sm">
                                            Instagram, Facebook and your phone number come from <flux:link :href="route('dashboard.settings')" wire:navigate>Settings</flux:link>.
                                            @unless ($draft->hasContent($section))
                                                Add at least one way to reach you for this section to show.
                                            @endunless
                                        </flux:text>
                                    @elseif ($section['type'] === 'waitlist')
                                        <flux:text class="text-sm">
                                            @if ($this->shop->waitlist_enabled)
                                                When a booking is cancelled, everyone waiting for that day is emailed. If the day they pick has free times, they're sent to book instead.
                                            @else
                                                Waitlists are switched off, so this section is hidden. Turn them on in <flux:link :href="route('dashboard.settings')" wire:navigate>Settings</flux:link>.
                                            @endif
                                        </flux:text>
                                    @elseif ($section['type'] === 'jobs')
                                        @php($jobsTo = $this->shop->email ?: $this->shop->owner?->email)
                                        <flux:text class="text-sm">
                                            @if ($jobsTo) Applications are emailed to {{ $jobsTo }}. @endif
                                            @unless ($draft->hasContent($section))
                                                Add a role for this section to show.
                                            @endunless
                                        </flux:text>
                                    @elseif ($section['type'] === 'vouchers')
                                        <flux:text class="text-sm">
                                            @if (\App\Services\GiftVouchers::sellsOnline($this->shop))
                                                You sell vouchers on your website, so the amounts and the buy button come from <flux:link :href="route('dashboard.vouchers')" wire:navigate>Gift vouchers</flux:link>, and the amounts and link here aren't used.
                                            @elseif (\App\Services\GiftVouchers::enabled())
                                                Not selling vouchers online yet: {{ lcfirst(\App\Services\GiftVouchers::whyNotSelling($this->shop)) }} See <flux:link :href="route('dashboard.vouchers')" wire:navigate>Gift vouchers</flux:link>.
                                                Until then, amounts typed here show as gift cards, with your own link or a "call us" line.
                                            @else
                                                Amounts show in your currency, as little gift cards in your button colour.
                                            @endif
                                        </flux:text>
                                    @elseif ($section['type'] === 'memberships')
                                        <flux:text class="text-sm">
                                            Plans, prices and the join button come from <flux:link :href="route('dashboard.services', ['tab' => 'memberships'])" wire:navigate>Services → Memberships</flux:link>.
                                            @unless ($this->shop->sellsMemberships())
                                                Hidden until you have one on sale and Stripe is connected.
                                            @endunless
                                        </flux:text>
                                    @elseif ($section['type'] === 'products')
                                        <flux:text class="text-sm">
                                            Products and prices come from <flux:link :href="route('dashboard.services', ['tab' => 'products'])" wire:navigate>Services → Products</flux:link>.
                                            @unless ($this->shop->products()->where('is_active', true)->exists())
                                                Hidden until you add one.
                                            @endunless
                                        </flux:text>
                                    @elseif ($section['type'] === 'news' && ! config('booking.news_enabled'))
                                        <flux:text class="text-sm">News is switched off for now, so this section isn't shown on your website. You can remove it.</flux:text>
                                    @elseif ($section['type'] === 'news')
                                        <flux:text class="text-sm">
                                            Shows your three newest posts. Write them in <flux:link :href="route('dashboard.posts')" wire:navigate>News</flux:link>.
                                            @unless ($this->shop->posts()->published()->exists())
                                                Hidden until you publish one.
                                            @endunless
                                        </flux:text>
                                    @elseif ($section['type'] === 'packages')
                                        <flux:text class="text-sm">
                                            Packages and prices come from <flux:link :href="route('dashboard.services', ['tab' => 'packages'])" wire:navigate>Services → Packages</flux:link>, with what clients save worked out for you.
                                            @unless ($this->shop->packages()->where('is_active', true)->exists())
                                                Hidden until you have one on sale.
                                            @endunless
                                        </flux:text>
                                    @elseif ($section['type'] === 'visit')
                                        <flux:text class="text-sm">Address and contact details come from <flux:link :href="route('dashboard.settings')" wire:navigate>Settings</flux:link>, opening times from <flux:link :href="route('dashboard.hours')" wire:navigate>Opening hours</flux:link>.</flux:text>
                                    @elseif ($section['type'] === 'services')
                                        <flux:text class="text-sm">Your services and prices come from <flux:link :href="route('dashboard.services')" wire:navigate>Services</flux:link>. This section is where clients book, so it can't be hidden.</flux:text>
                                    @elseif ($section['type'] === 'policy')
                                        <div class="rounded-lg bg-zinc-50 p-3 text-sm dark:bg-zinc-800">
                                            <div class="mb-2 font-medium">Visitors will see:</div>
                                            <ul class="list-disc space-y-1 pl-5 text-zinc-600 dark:text-zinc-300">
                                                @foreach ($draft->policyLines() as $line)
                                                    <li>{{ $line }}</li>
                                                @endforeach
                                            </ul>
                                            <div class="mt-2 text-zinc-500">Written from your deposit and cancellation rules in <flux:link :href="route('dashboard.settings')" wire:navigate>Settings</flux:link>.</div>
                                        </div>
                                    @endif

                                    {{-- Options every section shares --}}
                                    @if ($type['backgrounds'])
                                        <flux:radio.group wire:model.live="{{ $base }}.options.background" label="Background" variant="segmented" size="sm">
                                            @foreach (['auto', ...$type['backgrounds']] as $bg)
                                                <flux:radio :value="$bg" :label="$bg === 'auto' ? 'Default' : ShopSite::BACKGROUNDS[$bg]" />
                                            @endforeach
                                        </flux:radio.group>
                                    @endif

                                    @unless (in_array($section['type'], ['hero', 'announcement', 'cta'], true))
                                        @php($inMenu = ShopSite::inMenu($section))
                                        <div class="space-y-2">
                                            <flux:switch :checked="$inMenu" wire:click="setMenu('{{ $section['id'] }}', {{ $inMenu ? 'false' : 'true' }})" label="Show in the header menu" />
                                            @if ($inMenu)
                                                <flux:input size="sm" wire:model.live.debounce.600ms="{{ $base }}.options.menu_label" :placeholder="ShopSite::menuLabel(['options' => ['menu_label' => ''] + $section['options']] + $section)" maxlength="24" label="Menu name" />
                                            @endif
                                        </div>
                                    @endunless

                                    <div class="flex flex-wrap justify-end gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                                        @if ($type['multiple'])
                                            <flux:button size="sm" variant="ghost" icon="document-duplicate" wire:click="duplicate('{{ $section['id'] }}')">Duplicate</flux:button>
                                        @endif
                                        @unless ($type['required'])
                                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="remove('{{ $section['id'] }}')" wire:confirm="Remove this section? You can undo it.">Remove section</flux:button>
                                        @endunless
                                    </div>
                                </div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                <flux:button icon="plus" class="w-full" x-on:click="$wire.set('showAdd', true)">Add a section</flux:button>

            @elseif ($tab === 'style')
                <div class="rounded-xl p-4 bg-zinc-100 dark:bg-white/5 space-y-3">
                    <flux:heading size="lg">Template</flux:heading>
                    <flux:text class="text-sm">Changes fonts, colours and layout. Your sections and text stay as they are, and so does your brand colour if you've picked your own.</flux:text>
                    <div class="grid grid-cols-2 gap-3">
                        @foreach (ShopSite::TEMPLATES as $key => $template)
                            @php($p = $template['palette'])
                            <button type="button" wire:click="useTemplate('{{ $key }}')" wire:key="tpl-{{ $key }}"
                                @class([
                                    'overflow-hidden rounded-lg border-2 text-left transition',
                                    'border-zinc-900 dark:border-white' => $site['template'] === $key,
                                    'border-transparent ring-1 ring-zinc-200 hover:ring-zinc-400 dark:ring-zinc-700' => $site['template'] !== $key,
                                ])>
                                {{-- Miniature of the template --}}
                                <div class="p-3" style="background: {{ $p['bg'] }}; color: {{ $p['text'] }}">
                                    <div class="text-lg font-bold leading-tight" style="font-family: '{{ $template['fonts']['heading'] }}', serif; text-transform: {{ $template['heading_transform'] }}">Aa</div>
                                    <div class="mt-2 h-1.5 w-3/4 rounded-full" style="background: {{ $p['muted'] }}; opacity: .5"></div>
                                    <div class="mt-1 h-1.5 w-1/2 rounded-full" style="background: {{ $p['muted'] }}; opacity: .5"></div>
                                    <div class="mt-3 h-4 w-14" style="background: {{ ShopSite::brandForTemplate($site['brand_color'], $site['template'], $key) }}; border-radius: {{ $template['radius'] }}"></div>
                                </div>
                                <div class="border-t border-zinc-200 bg-white p-2 dark:border-zinc-700 dark:bg-zinc-900">
                                    <div class="text-sm font-medium">{{ $template['label'] }}</div>
                                    <div class="text-xs text-zinc-500">{{ $template['description'] }}</div>
                                </div>
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="rounded-xl p-4 border border-zinc-200 dark:border-zinc-700 space-y-2">
                    <flux:heading size="lg">Brand colour</flux:heading>
                    <div class="flex items-center gap-3">
                        <input type="color" wire:model.live.debounce.300ms="site.brand_color" class="h-10 w-14 cursor-pointer rounded-md border border-zinc-200 bg-white p-1 dark:border-zinc-700" />
                        <span class="font-mono text-sm text-zinc-500">{{ $site['brand_color'] }}</span>
                    </div>
                    <flux:text class="text-sm">Used for highlights, and for buttons unless you pick button colours below. Text on it switches between black and white automatically so it's always readable.</flux:text>
                    @if ($draft->accentColor() !== $site['brand_color'])
                        <flux:text class="text-sm text-amber-600 dark:text-amber-400">This colour is too close to the {{ ShopSite::TEMPLATES[$site['template']]['label'] }} template's background, so buttons use the text colour instead.</flux:text>
                    @endif
                </div>

                <div class="rounded-xl p-4 bg-zinc-100 dark:bg-white/5 space-y-3">
                    <flux:heading size="lg">Header</flux:heading>
                    @if ($this->shop->logoUrl())
                        <flux:radio.group wire:model.live="site.header.logo_size" label="Logo size" variant="segmented" size="sm">
                            @foreach (ShopSite::LOGO_SIZES as $sizeKey => [$sizeLabel])
                                <flux:radio :value="$sizeKey" :label="$sizeLabel" />
                            @endforeach
                        </flux:radio.group>
                        <flux:text class="text-sm">Small shows your logo as a square badge. Bigger sizes show the whole logo, so a wide one stays wide.</flux:text>
                        <flux:switch wire:model.live="site.header.show_name" label="Show your business name next to the logo" />
                        @unless ($site['header']['show_name'])
                            <flux:text class="text-sm">Turn this off if your logo already includes your name.</flux:text>
                        @endunless
                    @else
                        <flux:text class="text-sm">Add a logo in <flux:link :href="route('dashboard.settings')" wire:navigate>Settings</flux:link> to show it in your header, at the size you like, with or without your business name.</flux:text>
                    @endif
                    <flux:switch wire:model.live="site.header.book_button" label='Show the "Book now" button' description="Stays at the top of the page as clients scroll. Turn it off if your page already makes booking easy to find." />
                </div>

                <div class="rounded-xl p-4 border border-zinc-200 dark:border-zinc-700 space-y-3">
                    <flux:heading size="lg">Fonts</flux:heading>
                    @foreach (['heading' => 'Headings', 'body' => 'Body text'] as $role => $roleLabel)
                        <flux:select wire:model.live="site.fonts.{{ $role }}" :label="$roleLabel">
                            <flux:select.option value="">Template's font ({{ ShopSite::TEMPLATES[$site['template']]['fonts'][$role] }})</flux:select.option>
                            @foreach (collect(ShopSite::FONTS)->groupBy(fn ($f) => $f[2], preserveKeys: true) as $kind => $fonts)
                                @foreach ($fonts as $fontKey => [$fontName])
                                    <flux:select.option :value="$fontKey">{{ $fontName }} · {{ $kind }}</flux:select.option>
                                @endforeach
                            @endforeach
                        </flux:select>
                    @endforeach
                    <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                        @foreach ($draft->fontUrls() as $fontUrl)
                            <link href="{{ $fontUrl }}" rel="stylesheet" />
                        @endforeach
                        <div class="text-2xl font-bold" style="font-family: '{{ $draft->fontName('heading') }}'; text-transform: {{ $draft->templateConfig()['heading_transform'] }}">{{ $this->shop->name }}</div>
                        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300" style="font-family: '{{ $draft->fontName('body') }}'">Pick a service, choose your time and you're in the chair.</p>
                    </div>
                </div>

                <div class="rounded-xl p-4 bg-zinc-100 dark:bg-white/5 space-y-3">
                    <flux:heading size="lg">Font colours</flux:heading>
                    @php($siteBg = $draft->templateConfig()['palette']['bg'])
                    @foreach (['heading' => ['Headings', $draft->headingColor()], 'text' => ['Body text', $draft->textColor()]] as $colorRole => [$colorLabel, $colorNow])
                        <div class="flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-sm font-medium text-zinc-800 dark:text-white">{{ $colorLabel }}</div>
                                <div class="text-xs text-zinc-500">{{ $site['colors'][$colorRole] ?? null ? strtoupper($colorNow) : "Template's colour" }}</div>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                @if ($site['colors'][$colorRole] ?? null)
                                    <flux:button size="xs" variant="ghost" wire:click="$set('site.colors.{{ $colorRole }}', null)">Reset</flux:button>
                                @endif
                                <input type="color" value="{{ $colorNow }}" wire:key="font-colour-{{ $colorRole }}-{{ $colorNow }}" aria-label="{{ $colorLabel }} colour"
                                    x-on:input.debounce.300ms="$wire.set('site.colors.{{ $colorRole }}', $event.target.value)"
                                    class="h-10 w-14 cursor-pointer rounded-md border border-zinc-200 bg-white p-1 dark:border-zinc-700" />
                            </div>
                        </div>
                        @if (\App\Support\Color::contrast($colorNow, $siteBg) < ($colorRole === 'text' ? 4.5 : 3))
                            <flux:callout variant="warning" icon="exclamation-triangle" class="!py-2">
                                <flux:callout.text>This {{ strtolower($colorLabel) }} colour is hard to read on the {{ ShopSite::TEMPLATES[$site['template']]['label'] }} template's background.</flux:callout.text>
                            </flux:callout>
                        @endif
                    @endforeach
                    <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" style="background: {{ $siteBg }}">
                        <div class="text-xl font-bold" style="color: {{ $draft->headingColor() }}; font-family: '{{ $draft->fontName('heading') }}'; text-transform: {{ $draft->templateConfig()['heading_transform'] }}">Our services</div>
                        <p class="mt-1 text-sm" style="color: {{ $draft->textColor() }}; font-family: '{{ $draft->fontName('body') }}'">Pick a service, choose your time and you're in the chair.</p>
                    </div>
                    <flux:text class="text-sm">Photo banners and brand-coloured strips keep their own text colours so they stay readable.</flux:text>
                </div>

                <div class="rounded-xl p-4 border border-zinc-200 dark:border-zinc-700 space-y-3">
                    <flux:heading size="lg">Button colours</flux:heading>
                    @foreach (['button' => ['Button', $draft->buttonColor(), 'Brand colour'], 'button_text' => ['Button text', $draft->buttonTextColor(), 'Automatic']] as $colorRole => [$colorLabel, $colorNow, $colorDefault])
                        <div class="flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-sm font-medium text-zinc-800 dark:text-white">{{ $colorLabel }}</div>
                                <div class="text-xs text-zinc-500">{{ $site['colors'][$colorRole] ?? null ? strtoupper($colorNow) : $colorDefault }}</div>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                @if ($site['colors'][$colorRole] ?? null)
                                    <flux:button size="xs" variant="ghost" wire:click="$set('site.colors.{{ $colorRole }}', null)">Reset</flux:button>
                                @endif
                                <input type="color" value="{{ $colorNow }}" wire:key="button-colour-{{ $colorRole }}-{{ $colorNow }}" aria-label="{{ $colorLabel }} colour"
                                    x-on:input.debounce.300ms="$wire.set('site.colors.{{ $colorRole }}', $event.target.value)"
                                    class="h-10 w-14 cursor-pointer rounded-md border border-zinc-200 bg-white p-1 dark:border-zinc-700" />
                            </div>
                        </div>
                    @endforeach
                    @if (\App\Support\Color::contrast($draft->buttonTextColor(), $draft->buttonColor()) < 4.5)
                        <flux:callout variant="warning" icon="exclamation-triangle" class="!py-2">
                            <flux:callout.text>The button text is hard to read on the button colour.</flux:callout.text>
                        </flux:callout>
                    @endif
                    <div class="flex items-center gap-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" style="background: {{ $siteBg }}">
                        <span class="px-4 py-2 text-sm font-semibold" style="background: {{ $draft->buttonColor() }}; color: {{ $draft->buttonTextColor() }}; border-radius: {{ $draft->templateConfig()['radius'] }}; font-family: '{{ $draft->fontName('body') }}'">Book now</span>
                        <span class="text-sm" style="color: {{ $draft->textColor() }}">How your buttons look</span>
                    </div>
                </div>

                <div class="rounded-xl p-4 bg-zinc-100 dark:bg-white/5 space-y-2">
                    <flux:heading size="lg">Start over</flux:heading>
                    <flux:text class="text-sm">Replace your sections with the {{ ShopSite::TEMPLATES[$site['template']]['label'] }} template's starting layout. Text, photos and reviews you've added are removed, but you can undo it.</flux:text>
                    <flux:button size="sm" wire:click="resetToTemplate" wire:confirm="Replace all your sections with the template's starting layout? You can undo this.">Reset sections</flux:button>
                </div>

            @else
                {{-- Search & sharing --}}
                @php($host = parse_url($this->shop->bookingUrl(), PHP_URL_HOST))
                <form wire:submit="saveWebsite" class="rounded-xl p-4 bg-zinc-100 dark:bg-white/5 space-y-4">
                    <div>
                        <flux:heading size="lg">Tagline &amp; social links</flux:heading>
                        <flux:text class="text-sm">Shown on your site and when your link is shared.</flux:text>
                    </div>
                    <flux:input wire:model="tagline" label="Tagline" placeholder="e.g. Classic cuts and hot towel shaves since 2015" description="One line shown under your name at the top of your site." />
                    <flux:input wire:model="instagram_url" label="Instagram" placeholder="https://instagram.com/yourshop" />
                    <flux:input wire:model="facebook_url" label="Facebook" placeholder="https://facebook.com/yourshop" />
                    <flux:input wire:model="tiktok_url" label="TikTok" placeholder="https://tiktok.com/@yourshop" />
                    <div class="flex justify-end">
                        <flux:button type="submit" size="sm" variant="primary">Save</flux:button>
                    </div>
                </form>

                @if (\App\Services\CustomDomains::enabled())
                    <livewire:dashboard.custom-domain />
                @endif

                <div class="rounded-xl p-4 bg-zinc-100 dark:bg-white/5 space-y-3">
                    <div>
                        <flux:heading size="lg">Get booked from Google</flux:heading>
                        <flux:text class="text-sm">Add a "Book online" button to your listing on Google Search and Maps. It's free and takes two minutes.</flux:text>
                    </div>
                    <x-google-booking-guide :shop="$this->shop" />
                </div>
                <div class="rounded-xl p-4 bg-zinc-100 dark:bg-white/5 space-y-3">
                    <div>
                        <flux:heading size="lg">Tracked links</flux:heading>
                        <flux:text class="text-sm">Use these in your bio and posts, and Insights shows how many visitors each one brings. Instagram and TikTok don't say where visitors came from otherwise.</flux:text>
                    </div>
                    @foreach (['instagram' => 'Instagram', 'tiktok' => 'TikTok', 'facebook' => 'Facebook', 'whatsapp' => 'WhatsApp', 'qr' => 'QR code or flyer'] as $ref => $label)
                        @php($link = $this->shop->bookingUrl(['ref' => $ref]))
                        <div class="flex items-center gap-2 rounded-lg border border-zinc-200 p-2 pl-3 dark:border-zinc-700" wire:key="ref-{{ $ref }}">
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-medium">{{ $label }}</div>
                                <div class="truncate text-xs text-zinc-500">{{ $link }}</div>
                            </div>
                            <x-copy-button size="sm" icon="link" :text="$link" />
                        </div>
                    @endforeach
                </div>

                <div class="rounded-xl p-4 border border-zinc-200 dark:border-zinc-700 space-y-4">
                    <div>
                        <flux:heading size="lg">Google</flux:heading>
                        <flux:text class="text-sm">How your site appears in search results. Leave blank to use your business name and tagline.</flux:text>
                    </div>
                    <flux:input wire:model.live.debounce.600ms="site.seo.title" label="Page title" :placeholder="$this->shop->name.' – '.($this->shop->tagline ?: 'Book online')"
                        maxlength="{{ ShopSite::SEO_TITLE_MAX }}" :description="mb_strlen($site['seo']['title']).'/'.ShopSite::SEO_TITLE_MAX.' · Include your town, e.g. Hair salon in Cookstown'" />
                    <flux:textarea wire:model.live.debounce.600ms="site.seo.description" label="Description" rows="3" :placeholder="$draft->pageDescription()"
                        maxlength="{{ ShopSite::SEO_DESCRIPTION_MAX }}" :description="mb_strlen($site['seo']['description']).'/'.ShopSite::SEO_DESCRIPTION_MAX" />

                    <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" aria-label="Search result preview">
                        <div class="text-xs text-zinc-500">{{ $host }}</div>
                        <div class="mt-0.5 truncate text-lg text-[#1a0dab] dark:text-[#8ab4f8]">{{ $draft->pageTitle() }}</div>
                        <div class="mt-0.5 line-clamp-2 text-sm text-zinc-600 dark:text-zinc-300">{{ $draft->pageDescription() }}</div>
                    </div>
                </div>

                <div class="rounded-xl p-4 bg-zinc-100 dark:bg-white/5 space-y-4">
                    <div>
                        <flux:heading size="lg">Link previews</flux:heading>
                        <flux:text class="text-sm">The card people see when your link is shared on WhatsApp, Instagram, Facebook or in a text.</flux:text>
                    </div>

                    <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700" aria-label="Link preview">
                        @if ($share = $draft->shareImageUrl())
                            <img src="{{ $share }}" alt="" class="aspect-[1.91/1] w-full object-cover" />
                        @else
                            <div class="flex aspect-[1.91/1] items-center justify-center bg-zinc-100 text-sm text-zinc-400 dark:bg-zinc-800">No picture</div>
                        @endif
                        <div class="bg-zinc-50 p-3 dark:bg-zinc-800">
                            <div class="text-xs uppercase text-zinc-500">{{ $host }}</div>
                            <div class="truncate font-semibold">{{ $draft->pageTitle() }}</div>
                            <div class="line-clamp-1 text-sm text-zinc-500">{{ $draft->pageDescription() }}</div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <flux:label>Share picture</flux:label>
                        @if ($site['seo']['image'])
                            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeShareImage">Use the header photo instead</flux:button>
                        @endif
                        <flux:input type="file" wire:model="shareUpload" accept="image/*" />
                        <div wire:loading wire:target="shareUpload" class="text-sm text-zinc-500">Uploading…</div>
                        <flux:error name="shareUpload" />
                        <flux:description>Landscape works best. Without one, your header photo (or logo) is used.</flux:description>
                    </div>
                </div>

                <div class="rounded-xl p-4 border border-zinc-200 dark:border-zinc-700 space-y-3">
                    <div>
                        <flux:heading size="lg">Browser icon</flux:heading>
                        <flux:text class="text-sm">The little picture in the browser tab, and on a phone's home screen if someone saves your site.</flux:text>
                    </div>

                    @php($favicon = $draft->faviconUrl())
                    <div class="flex items-center gap-4">
                        {{-- How it looks in a tab --}}
                        <div class="flex w-56 items-center gap-2 rounded-t-lg border border-b-0 border-zinc-200 bg-zinc-50 px-3 py-2 dark:border-zinc-700 dark:bg-zinc-800" aria-hidden="true">
                            @if ($favicon)
                                <img src="{{ $favicon }}" alt="" class="size-4 rounded-sm object-cover" />
                            @else
                                <span class="size-4 rounded-sm bg-zinc-300 dark:bg-zinc-600"></span>
                            @endif
                            <span class="truncate text-xs">{{ $draft->pageTitle() }}</span>
                        </div>
                        @if ($favicon)
                            <img src="{{ $favicon }}" alt="Your icon" class="size-12 rounded-xl border border-zinc-200 object-cover dark:border-zinc-700" />
                        @endif
                    </div>

                    <div class="space-y-2">
                        @if ($site['seo']['favicon'] ?? null)
                            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeFavicon">{{ $this->shop->logoUrl() ? 'Use my logo instead' : 'Remove' }}</flux:button>
                        @endif
                        <flux:input type="file" wire:model="faviconUpload" accept="image/png,image/jpeg,image/webp,image/gif,image/x-icon,.ico" />
                        <div wire:loading wire:target="faviconUpload" class="text-sm text-zinc-500">Uploading…</div>
                        <flux:error name="faviconUpload" />
                        <flux:description>A square picture works best, at least 180 × 180 pixels. We trim it to a square. Without one, your logo is used.</flux:description>
                    </div>
                </div>

                <div class="rounded-xl p-4 bg-zinc-100 dark:bg-white/5 flex items-center gap-3">
                    @if ($this->shop->logoUrl())
                        <img src="{{ $this->shop->logoUrl() }}" alt="" class="size-8 rounded object-cover" />
                    @endif
                    <flux:text class="text-sm">Your logo is used as the browser tab icon and home-screen icon. Change it in <flux:link :href="route('dashboard.settings')" wire:navigate>Settings</flux:link>.</flux:text>
                </div>
            @endif

            {{-- Help, under every tab. --}}
            <div class="flex items-start gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/50">
                <flux:icon.lifebuoy class="mt-0.5 size-5 shrink-0 text-violet-600 dark:text-violet-400" />
                <div class="min-w-0">
                    <div class="text-sm font-medium text-zinc-800 dark:text-white">Need a hand with your website?</div>
                    <flux:text class="mt-0.5 text-sm">
                        Stuck on something, or want us to help you set it up? <flux:link :href="route('dashboard.support')" wire:navigate>Contact us</flux:link>
                        and we'll get back to you, usually within a working day.
                    </flux:text>
                </div>
            </div>
        </div>

        {{-- Live preview of the draft. It's on the shop's own subdomain, so it talks to the builder with postMessage (see shop-site/preview-bridge). --}}
        <div wire:ignore
            x-data="{
                device: 'desktop',
                // The page is drawn at the device's real width and shrunk to fit the pane, so Desktop
                // shows the desktop layout even in a narrow pane or on a phone.
                stage: { width: 0, height: 0 },
                get frame() {
                    const real = this.device === 'mobile' ? 390 : Math.max(1280, this.stage.width);
                    const scale = this.stage.width ? Math.min(1, this.stage.width / real) : 1;
                    return { real, scale, left: Math.max(0, (this.stage.width - real * scale) / 2) };
                },
                get frameStyle() {
                    const { real, scale, left } = this.frame;
                    return `width: ${real}px; height: ${this.stage.height / scale}px; left: ${left}px; transform: scale(${scale});`;
                },
                base: @js($previewUrl),
                origin: @js($previewOrigin),
                src: @js($previewUrl),
                y: 0,
                editing: @js($editing),
                timer: null,
                init() {
                    new ResizeObserver(([entry]) => this.stage = { width: entry.contentRect.width, height: entry.contentRect.height }).observe(this.$refs.stage);
                    window.addEventListener('message', (event) => {
                        if (event.origin !== this.origin || event.data?.source !== 'bookifyd-preview') return;
                        if (event.data.type === 'scroll') this.y = event.data.y;
                        if (event.data.type === 'edit') {
                            window.dispatchEvent(new CustomEvent('site-opening', { detail: { id: event.data.id } }));
                            $wire.open(event.data.id);
                        }
                        if (event.data.type === 'ready') this.post({ type: 'highlight', id: this.editing, scroll: false });
                    });
                },
                post(message) {
                    this.$refs.frame.contentWindow?.postMessage({ source: 'bookifyd-builder', ...message }, this.origin);
                },
                saved(mode) {
                    if (mode === 'soft') return this.post({ type: 'refresh' });
                    clearTimeout(this.timer);
                    this.timer = setTimeout(() => {
                        const url = new URL(this.base);
                        url.searchParams.set('t', Date.now());
                        if (this.y) url.searchParams.set('y', this.y);
                        this.src = url.toString();
                    }, 300);
                },
            }"
            x-on:site-draft-saved.window="saved($event.detail.mode)"
            x-on:site-editing.window="editing = $event.detail.id; post({ type: 'highlight', id: editing, scroll: true })"
            class="xl:sticky xl:top-20 xl:self-start">
            <div class="mb-2 flex items-center justify-between">
                <flux:text class="text-sm">Preview of your unpublished changes. Click a section to edit it.</flux:text>
                <div class="flex items-center gap-1">
                    <span class="mr-1 text-xs text-zinc-500 tabular-nums" x-show="frame.scale < 1" x-text="Math.round(frame.scale * 100) + '%'" x-cloak></span>
                    <flux:button size="xs" icon="computer-desktop" x-on:click="device = 'desktop'" x-bind:class="device === 'desktop' && 'bg-zinc-100 dark:bg-zinc-700'" variant="ghost" aria-label="Desktop preview" />
                    <flux:button size="xs" icon="device-phone-mobile" x-on:click="device = 'mobile'" x-bind:class="device === 'mobile' && 'bg-zinc-100 dark:bg-zinc-700'" variant="ghost" aria-label="Mobile preview" />
                </div>
            </div>
            <div x-ref="stage" class="relative h-[calc(100vh-11rem)] min-h-[480px] overflow-hidden rounded-xl border border-zinc-200 bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900">
                <iframe x-ref="frame" x-bind:src="src" title="Website preview" class="absolute top-0 origin-top-left bg-white"
                    x-bind:style="frameStyle" style="width: 100%; height: 100%"></iframe>
            </div>
        </div>
    </div>

    {{-- Published versions --}}
    {{-- The section picker: a little sketch of each section, so owners can see what they're adding. --}}
    <flux:modal wire:model.self="showAdd" class="w-full max-w-4xl">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">Add a section</flux:heading>
                @if ($editing && ($current = collect($site['sections'] ?? [])->firstWhere('id', $editing)))
                    <flux:text class="text-sm">It goes below {{ ShopSite::SECTIONS[$current['type']]['label'] }}. You can move it afterwards.</flux:text>
                @else
                    <flux:text class="text-sm">You can move it and change everything in it afterwards.</flux:text>
                @endif
            </div>

            @if ($showAdd)
                @php($mini = $this->pickerPreview())
                @foreach ($mini['fonts'] as $fontUrl)
                    <link href="{{ $fontUrl }}" rel="stylesheet" />
                @endforeach
                <div class="grid max-h-[65vh] gap-3 overflow-y-auto p-0.5 sm:grid-cols-2 lg:grid-cols-3">
                    @php($hero = collect($site['sections'])->firstWhere('type', 'hero'))
                    @php($heroNow = $hero ? (($hero['settings']['layout'] ?? 'banner') === 'banner' && ($hero['settings']['align'] ?? 'left') === 'center' ? 'banner-center' : ($hero['settings']['layout'] ?? 'banner')) : null)
                    @php($picks = collect(ShopSite::SECTIONS)->reject(fn ($t, $k) => $t['required'] || ($k === 'news' && ! config('booking.news_enabled')))->flatMap(fn ($t, $k) => $k === 'hero'
                        ? collect(ShopSite::HERO_STYLES)->mapWithKeys(fn ($s, $style) => ["hero:$style" => [$k, $style, ['label' => $s[0], 'description' => $s[1]] + $t]])
                        : [$k => [$k, null, $t]]))
                    @foreach ($picks as $pick => [$key, $style, $type])
                        @php($exists = ! $type['multiple'] && collect($site['sections'])->contains('type', $key))
                        @php($current = $style && $style === $heroNow)
                        <button type="button" wire:click="add('{{ $key }}'{!! $style ? ", '$style'" : '' !!})" wire:key="pick-{{ $pick }}"
                            class="group flex flex-col overflow-hidden rounded-xl border border-zinc-200 text-left transition hover:border-violet-500 hover:shadow-sm focus-visible:outline-2 focus-visible:outline-violet-500 dark:border-zinc-700">
                            <div class="relative aspect-[16/9] w-full overflow-hidden bg-zinc-50 dark:bg-zinc-800" aria-hidden="true">
                                @include('partials.site-builder.section-preview', ['key' => $key, 'style' => $style, 'mini' => $mini])
                                @if ($exists && (! $style || $current))
                                    <span class="absolute bottom-2 right-2 z-10 rounded-full bg-white px-2 py-0.5 text-[10px] font-medium text-zinc-600 shadow-sm dark:bg-zinc-900 dark:text-zinc-300">{{ $style ? 'Your current header' : 'On your site' }}</span>
                                @endif
                            </div>
                            <div class="flex flex-1 gap-2 border-t border-zinc-200 p-3 dark:border-zinc-700">
                                <flux:icon :icon="$type['icon']" variant="mini" class="mt-0.5 shrink-0 text-zinc-400 group-hover:text-violet-500" />
                                <div>
                                    <div class="text-sm font-medium">{{ $type['label'] }}</div>
                                    <div class="text-xs text-zinc-500">{{ $style ? ($current ? 'Opens your header banner.' : ($exists ? 'Switches your header banner to this look. Your photo and text stay.' : $type['description'])) : ($exists ? 'Already on your site: opens it.' : $type['description']) }}</div>
                                </div>
                            </div>
                        </button>
                    @endforeach
                </div>
            @else
                {{-- The modal opens straight away; the previews follow from the server. --}}
                <div class="flex h-64 flex-col items-center justify-center gap-2 text-zinc-500">
                    <flux:icon.loading class="size-6" />
                    <flux:text class="text-sm">Loading previews…</flux:text>
                </div>
            @endif
        </div>
    </flux:modal>

    <flux:modal wire:model.self="showHistory" class="w-full max-w-lg">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">Published versions</flux:heading>
                <flux:text class="text-sm">Every time you publish, that version is kept (the last {{ SiteVersion::KEEP }}). Restoring one puts it in the editor; it goes live when you publish.</flux:text>
            </div>
            @if ($showHistory)
                @forelse ($this->versions as $version)
                    <div class="flex items-center gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" wire:key="version-{{ $version->id }}">
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-medium">
                                {{ $version->created_at->setTimezone($this->shop->timezone)->format('j M Y, H:i') }}
                                @if ($loop->first) <flux:badge size="sm" color="green" class="ml-1">Live</flux:badge> @endif
                            </div>
                            <div class="text-xs text-zinc-500">
                                {{ $version->user?->name ? 'Published by '.$version->user->name : 'Before version history began' }}
                                · {{ ShopSite::TEMPLATES[$version->site['template'] ?? 'modern']['label'] ?? 'Modern' }} template
                                · {{ count($version->site['sections'] ?? []) }} sections
                            </div>
                        </div>
                        <flux:button size="sm" wire:click="restoreVersion({{ $version->id }})" wire:confirm="Put this version in the editor? Your current unpublished changes are replaced (you can undo).">Restore</flux:button>
                    </div>
                @empty
                    <flux:text class="text-sm">Nothing yet. Versions appear here once you publish.</flux:text>
                @endforelse
            @endif
        </div>
    </flux:modal>
</div>
