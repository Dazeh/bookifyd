<?php

namespace App\Notifications;

use App\Models\Staff;
use App\Notifications\Concerns\DescribesBooking;
use App\Notifications\Concerns\SentInBackground;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/** "Your day: 6 bookings, first at 9:00." For a team member, from App\Console\Commands\SendDailySchedules. */
class DailySchedule extends Notification implements ShouldQueueAfterCommit
{
    use SentInBackground;

    /** @param  Collection<int, \App\Models\Booking>  $bookings */
    public function __construct(public Staff $staff, public Collection $bookings) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $shop = $this->staff->shop;
        $first = $this->bookings->first()->localStart();
        $count = $this->bookings->count();

        $rows = [];
        foreach ($this->bookings as $booking) {
            $answers = collect($booking->answers ?? [])->map(fn ($a) => ($a['question'] ?? '').' '.($a['answer'] ?? ''))->implode("\n");
            $rows[$booking->localStart()->format('H:i')] = $booking->customer->name.' · '.$booking->serviceSummary()
                .($booking->customer_notes ? "\n“".$booking->customer_notes.'”' : '')
                .($answers ? "\n".$answers : '');
        }

        return (new MailMessage)
            ->subject("Your day at {$shop->name}: {$count} ".str($count === 1 ? 'booking' : 'bookings').', first at '.$first->format('H:i'))
            ->greeting('Morning '.strtok($this->staff->name, ' ').',')
            ->line("Here's who's booked in with you today.")
            ->line(DescribesBooking::detailsTable($rows))
            ->action('Open your calendar', route('dashboard.calendar'))
            ->line('You can turn this email off on your profile in the team settings.');
    }
}
