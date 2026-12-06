<?php

namespace App\Notifications\Messages;

use App\Models\Booking;
use App\Models\Shop;

/** A text message for SmsChannel: who it's to, what it says, and the shop it's from. */
class TextMessage
{
    public function __construct(
        public string $to,
        public string $body,
        public Shop $shop,
        public ?Booking $booking = null,
    ) {}
}
