<?php

namespace App\Notifications\Concerns;

use App\Models\Booking;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

trait DescribesBooking
{
    /** The booking's details as a card in the email. $before adds rows at the top (e.g. the client, for the shop). */
    protected function bookingLines(MailMessage $mail, Booking $booking, array $before = []): MailMessage
    {
        $booking->loadMissing('shop', 'service', 'extras', 'staff');
        $shop = $booking->shop;

        $rows = array_filter($before, fn ($value) => filled($value)) + [
            'Booking' => $booking->serviceSummary(),
            'With' => $booking->staff->name,
            'When' => $booking->localStart()->format('l j F Y').' at '.$booking->localStart()->format('H:i'),
            'Where' => $shop->name.($shop->fullAddress() ? "\n".$shop->fullAddress() : ''),
            'Reference' => $booking->reference,
        ];

        if ($booking->voucher_amount > 0) {
            $rows['Gift voucher'] = '−'.$shop->formatMoney($booking->voucher_amount);
        }
        if ($booking->package_amount > 0) {
            $rows['Package'] = '−'.$shop->formatMoney($booking->package_amount);
        }
        if ($booking->membership_amount > 0) {
            $rows['Membership'] = '−'.$shop->formatMoney($booking->membership_amount);
        }
        if ($booking->deposit_paid_at || $booking->voucher_amount > 0 || $booking->package_amount > 0 || $booking->membership_amount > 0) {
            if ($booking->deposit_paid_at) {
                $rows['Deposit paid'] = $shop->formatMoney($booking->deposit_amount);
            }
            $rows['To pay in shop'] = $shop->formatMoney($booking->balanceDue());
        } else {
            $rows['Price'] = $booking->priceIsTbc() ? $booking->formattedPrice() : $booking->service->formattedPrice();
        }

        return $mail->line(static::detailsTable($rows));
    }

    /**
     * A label / value table, styled by "details" in the mail theme. Kept on one line so the
     * email's Markdown passes it through as HTML; every value is escaped.
     */
    public static function detailsTable(array $rows): HtmlString
    {
        $html = '<table class="details" width="100%" cellpadding="0" cellspacing="0" role="presentation">';
        foreach ($rows as $label => $value) {
            $html .= '<tr><td class="details-label">'.e($label).'</td><td class="details-value">'.nl2br(e($value), false).'</td></tr>';
        }

        return new HtmlString($html.'</table>');
    }
}
