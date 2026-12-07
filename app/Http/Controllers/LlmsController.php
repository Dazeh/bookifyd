<?php

namespace App\Http\Controllers;

use App\Models\BusinessType;
use App\Models\Service;
use App\Models\Shop;
use App\Models\WorkingHour;
use App\Services\BillingService;
use App\Support\MainSite;
use App\Support\Money;
use App\Support\StructuredData;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * llms.txt (llmstxt.org): a plain summary for AI assistants, so they can answer
 * "where can I book a skin fade in Newry?" from facts rather than guesses.
 * One for the platform, and one on each shop's own site.
 */
class LlmsController extends Controller
{
    public function platform(BillingService $billing): Response
    {
        $text = Cache::remember('llms.platform', now()->addHour(), function () use ($billing) {
            $app = config('app.name');
            $prices = rescue(fn () => $billing->prices(), report: false);
            $included = config('billing.included_barbers');
            $trial = config('billing.trial_days');

            $lines = [
                "# $app",
                '',
                "> $app is an online booking platform for barbers, hair and nail salons, beauty studios, personal trainers and other local businesses. ".StructuredData::platformDescription(),
                '',
                '## For clients',
                '',
                '- Search by business name, town, postcode or service, and book an appointment online at any hour.',
                '- Booking is free. Some businesses take a card deposit, which comes off the price of the appointment.',
                '- Clients get a confirmation email and a reminder, and can change or cancel from the link in it.',
                '',
                '## For businesses',
                '',
                '- Their own booking website'.(config('booking.shop_domain') ? ' at name.'.config('booking.shop_domain') : '').', with a choice of designs.',
                '- Online booking 24/7, a diary for the whole team, staff rotas and client records.',
                '- Card deposits through Stripe, paid straight to the business, to stop no-shows.',
                '- Automatic confirmations and reminders, verified reviews, rebooking reminders and a waitlist.',
                '- Calendar sync, insights, and an app for their phone.',
                '- Pricing: '.($prices
                    ? 'one plan, '.Money::format($prices['base'], $prices['currency']).' a month including '.$included.' '.Str::plural('team member', $included)
                        .', plus '.Money::format($prices['extra'], $prices['currency']).' a month for each extra team member. No booking fees.'.($trial ? " $trial-day free trial." : '')
                    : 'free while the platform is getting started.'),
                '',
                '## Pages',
                '',
                '- ['.$app.']('.MainSite::url().'): home page, how it works and pricing',
                '- [Explore]('.MainSite::route('explore').'): find and book local businesses',
                ...collect(BusinessType::plurals())->map(fn ($plural, $key) => "- [$plural](".MainSite::route('explore', ['type' => $key]).')')->values()->all(),
                '- [List your business]('.MainSite::route('register', ['type' => 'business']).')',
                '- [Contact]('.MainSite::route('contact').')',
                '- [Privacy policy]('.MainSite::route('privacy').') and [terms]('.MainSite::route('terms').')',
                '',
                '## Businesses you can book',
                '',
            ];

            Shop::published()->orderBy('name')->limit(1000)->get()->each(function (Shop $shop) use (&$lines) {
                $where = $shop->city ? ' in '.$shop->city : '';
                $about = $shop->tagline ? ': '.$shop->tagline : '';
                $llms = config('booking.shop_domain') ? ' ([details]('.rtrim($shop->bookingUrl(), '/').'/llms.txt))' : '';
                $lines[] = '- ['.$shop->name.']('.$shop->bookingUrl().'), '.Str::lower($shop->typeName()).$where.$about.$llms;
            });

            return implode("\n", $lines)."\n";
        });

        return $this->text($text);
    }

    /** On a shop's own site: what it is, where, when it's open, and what it costs. */
    public function shop(Shop $shop): Response
    {
        abort_unless(Shop::published()->whereKey($shop->id)->exists(), 404);

        $site = $shop->site();
        $rating = $shop->rating();
        $lines = [
            '# '.$shop->name,
            '',
            '> '.Str::squish($site->pageDescription()),
            '',
        ];

        if ($shop->description && $shop->description !== $site->pageDescription()) {
            $lines[] = trim($shop->description);
            $lines[] = '';
        }

        $lines[] = '- Type of business: '.$shop->typeName();
        if ($shop->fullAddress()) {
            $lines[] = '- Address: '.$shop->fullAddress();
        }
        if ($shop->phone) {
            $lines[] = '- Phone: '.$shop->phone;
        }
        if ($rating['count']) {
            $lines[] = '- Rating: '.$rating['average'].' out of 5 from '.$rating['count'].' '.Str::plural('review', $rating['count']);
        }
        $lines[] = '- Book online: '.$shop->bookingUrl();

        $hours = $shop->openingHours->groupBy('day_of_week');
        if ($hours->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '## Opening hours';
            $lines[] = '';
            foreach (WorkingHour::DAYS as $dow => $day) {
                $lines[] = "- $day: ".($hours->has($dow)
                    ? $hours[$dow]->map(fn ($h) => substr($h->starts_at, 0, 5).'–'.substr($h->ends_at, 0, 5))->implode(', ')
                    : 'closed');
            }
        }

        $services = $shop->services()->active()->bookableAlone()->get();
        if ($services->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '## Services';
            $lines[] = '';
            foreach ($services as $service) {
                /** @var Service $service */
                $lines[] = '- ['.$service->name.']('.$shop->serviceUrl($service).'): '.$service->formattedPrice().', '.$service->formattedDuration()
                    .($service->description ? '. '.Str::squish($service->description) : '');
            }
        }

        if ($socials = $shop->socialLinks()) {
            $lines[] = '';
            $lines[] = '## Elsewhere';
            $lines[] = '';
            foreach ($socials as $label => $url) {
                $lines[] = "- [$label]($url)";
            }
        }

        $lines[] = '';
        $lines[] = 'Bookings are taken through '.config('app.name').' ('.MainSite::url().').';

        return $this->text(implode("\n", $lines)."\n");
    }

    private function text(string $text): Response
    {
        return response($text, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
