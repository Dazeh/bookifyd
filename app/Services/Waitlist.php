<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Service;
use App\Models\Shop;
use App\Models\Staff;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Notifications\WaitlistSlotOpened;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

/**
 * Waitlists for fully booked days. A client joins for a day (and a service, and maybe a
 * particular person); when a booking that day is cancelled or moved and a time now fits
 * them, they're emailed a link straight to that day. First to book gets it.
 */
class Waitlist
{
    public function __construct(private AvailabilityService $availability) {}

    public function join(Shop $shop, Service $service, ?Staff $staff, string $date, string $name, string $email, ?string $phone, ?User $user = null): WaitlistEntry
    {
        abort_unless($service->shop_id === $shop->id && (! $staff || $staff->shop_id === $shop->id), 404);

        return WaitlistEntry::updateOrCreate(
            ['shop_id' => $shop->id, 'service_id' => $service->id, 'date' => $date, 'email' => strtolower(trim($email))],
            ['staff_id' => $staff?->id, 'name' => $name, 'phone' => $phone ?: null, 'user_id' => $user?->id, 'notified_at' => null],
        );
    }

    /** A booking on this local date was cancelled or moved away: tell anyone waiting who now fits. */
    public function slotFreed(Shop $shop, CarbonImmutable $localStart): int
    {
        if (! $shop->waitlist_enabled || ! $shop->isLive()) {
            return 0;
        }

        $date = $localStart->setTimezone($shop->timezone)->format('Y-m-d');
        if ($date < CarbonImmutable::now($shop->timezone)->format('Y-m-d')) {
            return 0;
        }

        $entries = WaitlistEntry::with('service', 'staff')
            ->where('shop_id', $shop->id)
            ->whereDate('date', $date)
            ->whereNull('notified_at')
            ->orderBy('id')
            ->get();

        $told = 0;
        foreach ($entries as $entry) {
            if (! $entry->service?->is_active) {
                continue;
            }

            $free = $this->availability->slots($shop, $entry->service, $date, $entry->staff?->isBookableNow() ? $entry->staff : null);
            if ($free === []) {
                continue;
            }

            $entry->update(['notified_at' => now()]);
            Notification::route('mail', $entry->email)->notify(new WaitlistSlotOpened($entry, array_keys($free)));
            $told++;
        }

        return $told;
    }

    /** Days that have gone: their waitlists can go too. */
    public static function prune(): int
    {
        return WaitlistEntry::whereDate('date', '<', now()->subDay()->format('Y-m-d'))->delete();
    }
}
