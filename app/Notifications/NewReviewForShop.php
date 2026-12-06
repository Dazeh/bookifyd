<?php

namespace App\Notifications;

use App\Models\Review;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewReviewForShop extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;

    public function __construct(public Review $review) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $review = $this->review->loadMissing('staff');
        $stars = str_repeat('★', $review->rating).str_repeat('☆', 5 - $review->rating);

        $mail = (new MailMessage)
            ->subject("New {$review->rating}-star review from {$review->reviewer_name}")
            ->greeting($stars)
            ->line("{$review->reviewer_name} reviewed their visit".($review->staff ? " with {$review->staff->name}" : '').'.');

        if ($review->comment) {
            $mail->line('“'.$review->comment.'”');
        }

        return $mail->action('Read and reply', \App\Support\MainSite::route('dashboard.reviews'));
    }
}
