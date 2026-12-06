<?php

namespace App\Notifications;

use App\Models\ShopReport;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells platform admins someone reported a business. */
class ShopReported extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;

    public function __construct(public ShopReport $report) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Report: {$this->report->shop->name}")
            ->greeting('A business was reported')
            ->line("Someone reported **{$this->report->shop->name}**: {$this->report->reasonLabel()}.")
            ->action('Review the report', route('admin.review', ['tab' => 'reports']));
    }
}
