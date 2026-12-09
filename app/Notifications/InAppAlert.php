<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * A line in the dashboard's notifications (the bell): no email, since the
 * email for the same thing is sent separately. Every in-app notification
 * stores the same shape: shop_id, title, body, url, icon.
 */
class InAppAlert extends Notification
{
    public function __construct(
        public ?int $shopId,
        public string $title,
        public ?string $body = null,
        public ?string $url = null,
        public string $icon = 'bell',
        public array $extra = [],   // e.g. ticket_id, to find it again
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return $this->extra + [
            'shop_id' => $this->shopId,
            'title' => mb_substr($this->title, 0, 200),
            'body' => $this->body ? mb_substr($this->body, 0, 300) : null,
            'url' => $this->url,
            'icon' => $this->icon,
        ];
    }
}
