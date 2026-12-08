<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Review;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Download my data" (settings → Profile): a copy of the personal information {app} holds about
 * the person logged in, as JSON, for their right of access under UK GDPR.
 *
 * What a business keeps about its clients (its own notes, for example) is that business's record;
 * requests for it go to the business, as the privacy policy says.
 */
class DataExportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $date = fn ($value) => $value?->toIso8601String();

        $profiles = $user->customerProfiles()->with('shop:id,name')->get();
        $bookings = Booking::whereIn('customer_id', $profiles->pluck('id'))
            ->with(['shop:id,name,currency', 'service:id,name', 'staff:id,name'])->orderBy('starts_at')->get();
        $reviews = Review::whereIn('customer_id', $profiles->pluck('id'))->with('shop:id,name')->get();

        $data = [
            'exported_at' => now()->toIso8601String(),
            'from' => config('app.name').' ('.\App\Support\MainSite::url().')',
            'account' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'created_at' => $date($user->created_at),
                'email_verified_at' => $date($user->email_verified_at),
                'marketing_emails' => $user->email_opt_out_at ? 'off since '.$date($user->email_opt_out_at) : 'on',
                'two_factor_login' => $user->hasTwoFactor(),
                'admin' => (bool) $user->is_admin,
            ],
            'as_a_client' => $profiles->map(fn (Customer $c) => [
                'business' => $c->shop?->name,
                'name' => $c->name,
                'email' => $c->email,
                'phone' => $c->phone,
                'emails_from_business' => $c->emails_opt_out_at ? 'off' : 'on',
                'first_booked_at' => $date($c->created_at),
            ])->values(),
            'bookings' => $bookings->map(fn (Booking $b) => [
                'business' => $b->shop?->name,
                'service' => $b->service?->name,
                'with' => $b->staff?->name,
                'starts_at' => $date($b->starts_at),
                'ends_at' => $date($b->ends_at),
                'status' => $b->status instanceof \BackedEnum ? $b->status->value : $b->status,
                'price' => $b->price !== null ? $b->shop?->formatMoney($b->price) : null,
                'deposit' => $b->deposit_amount ? $b->shop?->formatMoney($b->deposit_amount) : null,
                'notes_you_added' => $b->customer_notes,
                'photos_you_added' => count($b->photos ?? []),
                'reference' => $b->reference,
                'booked_at' => $date($b->created_at),
            ])->values(),
            'reviews' => $reviews->map(fn (Review $r) => [
                'business' => $r->shop?->name,
                'rating' => $r->rating,
                'comment' => $r->comment,
                'reply_from_business' => $r->reply,
                'written_at' => $date($r->created_at),
            ])->values(),
            'businesses_you_own' => $user->ownedShops()->get(['name', 'slug', 'email', 'phone', 'created_at'])->map(fn ($s) => [
                'name' => $s->name, 'address' => $s->slug, 'email' => $s->email, 'phone' => $s->phone, 'created_at' => $date($s->created_at),
            ])->values(),
            'team_memberships' => $user->staffMemberships()->with('shop:id,name')->get()->map(fn ($m) => [
                'business' => $m->shop?->name, 'name' => $m->name, 'title' => $m->title,
            ])->values(),
        ];

        $name = \Illuminate\Support\Str::slug(config('app.name')).'-my-data-'.now()->format('Y-m-d').'.json';

        return response()->streamDownload(
            fn () => print(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            $name,
            ['Content-Type' => 'application/json'],
        );
    }
}
