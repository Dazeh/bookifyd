<?php

namespace Tests\Feature;

use App\Models\Review;
use App\Services\DemoData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\Concerns\CreatesShop;
use Tests\TestCase;

/** Businesses picking which reviews their website shows. */
class FeaturedReviewsTest extends TestCase
{
    use CreatesShop, RefreshDatabase;

    public function test_picked_reviews_replace_the_latest_on_the_website(): void
    {
        $this->createShop();
        app(DemoData::class)->fill($this->shop);
        $withComments = Review::whereNotNull('comment')->orderBy('created_at')->get();
        $this->assertGreaterThan(8, $withComments->count());

        // Nothing picked: the latest show.
        $latest = $withComments->sortByDesc('created_at')->take(6)->pluck('id')->sort()->values()->all();
        $this->assertSame($latest, $this->shop->site()->verifiedReviews()->pluck('id')->sort()->values()->all());

        // Pick the two oldest: only they show, in the order picked.
        [$first, $second] = [$withComments[0], $withComments[1]];
        $this->actingAs($this->owner);
        $page = Volt::test('dashboard.reviews')->call('toggleFeatured', $second->id);
        $this->travel(1)->minutes();
        $page->call('toggleFeatured', $first->id)->assertSee('Featured');
        $this->assertSame([$second->id, $first->id], $this->shop->fresh()->site()->verifiedReviews()->pluck('id')->all());

        // Hiding one stops featuring it; un-picking them all goes back to the latest.
        $page->call('toggleHidden', $second->id);
        $this->assertNull($second->fresh()->featured_at);
        $page->call('toggleFeatured', $first->id);
        $this->assertSame(0, Review::whereNotNull('featured_at')->count());
    }

    public function test_up_to_six_with_comments_can_be_picked(): void
    {
        $this->createShop();
        app(DemoData::class)->fill($this->shop);
        $this->actingAs($this->owner);
        $page = Volt::test('dashboard.reviews');

        foreach (Review::whereNotNull('comment')->take(Review::MAX_FEATURED + 1)->get() as $review) {
            $page->call('toggleFeatured', $review->id);
        }
        $this->assertSame(Review::MAX_FEATURED, Review::whereNotNull('featured_at')->count());

        if ($silent = Review::whereNull('comment')->first()) {
            Review::whereNotNull('featured_at')->update(['featured_at' => null]);
            $page->call('toggleFeatured', $silent->id);
            $this->assertNull($silent->fresh()->featured_at);
        }
    }
}
