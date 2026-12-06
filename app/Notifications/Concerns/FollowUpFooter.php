<?php

namespace App\Notifications\Concerns;

use App\Models\Customer;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

/** Follow-up emails to a shop's clients (reviews, "time to book again") carry a one-click way to stop them. */
trait FollowUpFooter
{
    protected function withUnsubscribe(MailMessage $mail, Customer $customer): MailMessage
    {
        $url = $customer->unsubscribeUrl();
        $shop = e($customer->shop->name);

        return $mail
            ->line(new HtmlString('<p class="sub" style="font-size: 12px; color: #71717a;">You get this because you\'ve booked with '.$shop.'. <a href="'.e($url).'">Stop these emails</a>. Booking confirmations and reminders still come.</p>'))
            ->withSymfonyMessage(function ($message) use ($url) {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<$url>");
            });
    }
}
