<?php

namespace App\Notifications\Concerns;

use App\Models\Booking;
use Illuminate\Notifications\Messages\MailMessage;

trait DescribesBooking
{
    protected function bookingLines(MailMessage $mail, Booking $booking): MailMessage
    {
        $booking->loadMissing('shop', 'service', 'extras', 'staff');
        $shop = $booking->shop;

        $mail->line('**'.$booking->serviceSummary().'** with '.$booking->staff->name)
            ->line($booking->localStart()->format('l j F Y').' at '.$booking->localStart()->format('H:i'))
            ->line($shop->name.($shop->fullAddress() ? ', '.$shop->fullAddress() : ''))
            ->line('Booking reference: '.$booking->reference);

        if ($booking->deposit_paid_at) {
            $mail->line('Deposit paid: '.$shop->formatMoney($booking->deposit_amount).' · Balance due in shop: '.$shop->formatMoney($booking->balanceDue()));
        } else {
            $mail->line('Price: '.$booking->service->formattedPrice());
        }

        return $mail;
    }
}
