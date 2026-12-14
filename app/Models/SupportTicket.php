<?php

namespace App\Models;

use App\Notifications\InAppAlert;
use App\Notifications\TicketReceived;
use App\Notifications\TicketReplied;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Notification;

/** A business asking us for help. Status says whose turn it is. */
class SupportTicket extends Model
{
    protected $guarded = ['id'];

    public const CATEGORIES = [
        'question' => 'A question',
        'problem' => 'Something isn\'t working',
        'billing' => 'Billing or my plan',
        'idea' => 'An idea or request',
    ];

    public const STATUSES = [
        'open' => 'Waiting for us',
        'answered' => 'Answered',
        'closed' => 'Closed',
    ];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class)->orderBy('id');
    }

    /** Open a ticket for a shop, and let us know. */
    public static function open(User $user, ?Shop $shop, string $subject, string $category, string $body): self
    {
        $ticket = static::create([
            'shop_id' => $shop?->id,
            'user_id' => $user->id,
            'subject' => $subject,
            'category' => array_key_exists($category, self::CATEGORIES) ? $category : 'question',
            'status' => 'open',
        ]);
        $ticket->addMessage($user, $body, fromAdmin: false);

        return $ticket;
    }

    /** We start the conversation with a shop: it goes to the owner, and it's their turn. */
    public static function startWithShop(User $admin, Shop $shop, string $subject, string $body): self
    {
        $ticket = static::create([
            'shop_id' => $shop->id,
            'user_id' => $shop->owner_id,
            'subject' => $subject,
            'category' => 'question',
            'status' => 'answered',
        ]);
        $ticket->addMessage($admin, $body, fromAdmin: true);

        return $ticket;
    }

    /**
     * Add to the conversation. Our replies go to whoever opened it (the bell, and email unless they're online);
     * theirs go to the support inbox.
     */
    public function addMessage(User $author, string $body, bool $fromAdmin): SupportTicketMessage
    {
        $message = $this->messages()->create(['user_id' => $author->id, 'from_admin' => $fromAdmin, 'body' => $body]);
        $this->update(['status' => $fromAdmin ? 'answered' : 'open', 'last_message_at' => now()]);

        if ($fromAdmin && $this->user) {
            // The bell straight away (not waiting on the email queue), then the email.
            $this->user->notifyNow(new InAppAlert(
                $this->shop_id,
                'We replied to "'.\Illuminate\Support\Str::limit($this->subject, 80).'"',
                \Illuminate\Support\Str::limit($body, 160),
                route('dashboard.support.show', $this),
                'lifebuoy',
                ['ticket_id' => $this->id],
            ));
            // While they have the app open the popup and the bell are enough: no email per chat message.
            if (! $this->user->isOnline()) {
                $this->user->notify(new TicketReplied($this, $message));
            }
        } else {
            self::tellSupport(new TicketReceived($this, $message));
        }

        return $message;
    }

    public function label(): string
    {
        return 'Ticket #'.$this->id;
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'open' => 'amber',
            'answered' => 'green',
            default => 'zinc',
        };
    }

    /** The support inbox (admin → Settings); without one, the platform admins. */
    private static function tellSupport($notification): void
    {
        if ($inbox = config('platform.support_email')) {
            Notification::route('mail', $inbox)->notify($notification);
        } elseif (($admins = User::where('is_admin', true)->get())->isNotEmpty()) {
            Notification::send($admins, $notification);
        }
    }
}
