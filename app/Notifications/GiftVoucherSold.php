<?php

namespace App\Notifications;

use App\Models\GiftVoucher;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the shop: someone bought a gift voucher on its website. */
class GiftVoucherSold extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;

    public function __construct(public GiftVoucher $voucher) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $voucher = $this->voucher->loadMissing('shop');
        $amount = $voucher->shop->formatMoney($voucher->amount);

        return (new MailMessage)
            ->subject("Gift voucher sold: {$amount}")
            ->greeting("You've sold a {$amount} gift voucher")
            ->line("Bought by {$voucher->buyer_name} ({$voucher->buyer_email})".($voucher->recipient_name ? " for {$voucher->recipient_name}" : '').'.')
            ->line("Code: {$voucher->displayCode()}. The money is in your Stripe account, like deposits.")
            ->action('See your vouchers', \App\Support\MainSite::route('dashboard.vouchers', ['voucher' => $voucher->code]));
    }
}
