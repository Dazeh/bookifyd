<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;

class Customer extends Model
{
    use HasFactory, Notifiable;

    protected $guarded = ['id', 'shop_id'];

    protected function casts(): array
    {
        return [
            'marketing_opt_in' => 'boolean',
            'emails_opt_out_at' => 'datetime',
        ];
    }

    /** Appointments they didn't turn up for, at this shop. */
    public function noShowCount(): int
    {
        return $this->bookings()->where('status', \App\Enums\BookingStatus::NoShow)->count();
    }

    /** Whether the shop may send them follow-ups (review requests, "time to book again"). */
    public function wantsFollowUps(): bool
    {
        return filled($this->email) && $this->emails_opt_out_at === null && ! $this->isDemo();
    }

    /** A made-up client from App\Services\DemoData. */
    public function isDemo(): bool
    {
        return \App\Services\DemoData::isDemoEmail($this->email);
    }

    /** Emails go to their address, except demo clients, who get nothing. */
    public function routeNotificationForMail(): ?string
    {
        return $this->isDemo() ? null : $this->email;
    }

    /** The signed link in follow-up emails that stops them. */
    public function unsubscribeUrl(): string
    {
        return \Illuminate\Support\Facades\URL::signedRoute('client.unsubscribe', $this);
    }

    /** First name, for "Hi Pat". */
    public function firstName(): string
    {
        return strtok(trim($this->name), ' ') ?: $this->name;
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
