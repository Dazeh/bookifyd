<?php

namespace App\Notifications;

use App\Models\GiftVoucher;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A gift voucher, once paid for: to the person it's for (when the buyer gave their email), and to the
 * buyer as their receipt (with the voucher too, so they can print it or pass it on).
 */
class GiftVoucherIssued extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;

    public function __construct(public GiftVoucher $voucher, public bool $forBuyer) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $voucher = $this->voucher->loadMissing('shop');
        $shop = $voucher->shop;
        $amount = $shop->formatMoney($voucher->amount);
        $expires = $voucher->expires_at->timezone($shop->timezone)->format('j F Y');
        $toSomeoneElse = $this->forBuyer && $voucher->recipient_email;

        $mail = (new MailMessage)->replyTo($shop->email ?: $shop->owner?->email ?: config('mail.from.address'), $shop->name);

        if ($this->forBuyer) {
            $mail->subject("Your {$amount} gift voucher for {$shop->name}")
                ->greeting('Thanks for your order, '.\Illuminate\Support\Str::before($voucher->buyer_name, ' ').'!')
                ->line($toSomeoneElse
                    ? "We've emailed the {$amount} voucher to {$voucher->recipient_name} ({$voucher->recipient_email}). Here it is for your records."
                    : "Here's your {$amount} gift voucher for {$shop->name}. Print it or forward this email to whoever it's for.");
        } else {
            $mail->subject("{$voucher->buyer_name} sent you a {$amount} gift voucher for {$shop->name}")
                ->greeting('A gift for you'.($voucher->recipient_name ? ', '.\Illuminate\Support\Str::before($voucher->recipient_name, ' ') : '').'!')
                ->line("{$voucher->buyer_name} has bought you a {$amount} gift voucher for {$shop->name}.");
        }

        if ($voucher->message) {
            $mail->line('“'.$voucher->message.'”');
        }

        return $mail
            ->line("**Voucher code: {$voucher->displayCode()}**")
            ->line("Value: {$amount} · Valid until {$expires}")
            ->line("Use it when you book online at {$shop->name} (type the code before you confirm), or show it in the shop.")
            ->action('See or print the voucher', $voucher->url())
            ->line('[Book an appointment]('.$shop->bookingUrl().')');
    }
}
