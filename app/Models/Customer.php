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
            'blocked_at' => 'datetime',
            'always_deposit' => 'boolean',
            'birthday' => 'date',
            'photos' => 'array',
            'gap_offer_sent_at' => 'datetime',
        ];
    }

    /** The shop's photos of a client (their cuts, colours, nails): private, in the same place as booking photos. */
    public const MAX_PHOTOS = 12;

    protected static function booted(): void
    {
        static::deleting(fn (Customer $customer) => \Illuminate\Support\Facades\Storage::disk(\App\Support\BookingPhotos::DISK)
            ->delete(collect($customer->photos ?? [])->pluck('path')->filter()->all()));
    }

    public function photoUrl(int $index): string
    {
        return route('dashboard.customer-photo', [$this, $index]);
    }

    /** Validation rules for one photo added by the team. */
    public static function photoRules(): array
    {
        return ['image', 'mimes:jpg,jpeg,png,webp,gif,heic,heif', 'max:10240'];
    }

    /**
     * Add photos to the client's record, newest first, up to MAX_PHOTOS in all.
     *
     * @param  iterable<\Illuminate\Http\UploadedFile>  $files
     * @return int how many were added
     */
    public function addPhotos(iterable $files, ?string $note = null): int
    {
        $photos = $this->photos ?? [];
        $added = 0;

        foreach ($files as $file) {
            if (count($photos) >= self::MAX_PHOTOS) {
                break;
            }
            $path = \App\Support\ImageUpload::store($file, \App\Support\BookingPhotos::folder($this->shop_id).'/clients', 1600, \App\Support\BookingPhotos::DISK);
            array_unshift($photos, ['path' => $path, 'note' => filled($note) ? trim($note) : null, 'at' => now()->toDateString()]);
            $added++;
        }

        $this->update(['photos' => array_values($photos)]);

        return $added;
    }

    public function removePhoto(int $index): void
    {
        $photos = $this->photos ?? [];
        if ($path = $photos[$index]['path'] ?? null) {
            \Illuminate\Support\Facades\Storage::disk(\App\Support\BookingPhotos::DISK)->delete($path);
        }
        unset($photos[$index]);
        $this->update(['photos' => array_values($photos)]);
    }

    /** Add a dated line to the client's notes ("12 Dec, Jo: #2 on the sides"), keeping what's there. */
    public function appendNote(string $text, ?string $by = null): void
    {
        $line = now($this->shop->timezone)->format('j M Y').($by ? ', '.$by : '').': '.trim($text);
        // Notes hold up to 2,000 characters (as on the client's page): the oldest lines give way.
        $this->update(['notes' => mb_substr(ltrim(trim((string) $this->notes)."\n".$line), -2000)]);
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    public function favouriteStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'favourite_staff_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class)->latest('id');
    }

    /** Their membership that's paid up, if any. */
    public function activeMembership(): ?Membership
    {
        return $this->memberships()->where('status', Membership::ACTIVE)->where('current_period_end', '>', now())->first();
    }

    public function packages(): HasMany
    {
        return $this->hasMany(CustomerPackage::class)->latest('id');
    }

    /** A package with sessions left for this service, oldest (soonest to run out) first. */
    public function packageFor(Service $service): ?CustomerPackage
    {
        return $this->packages()->getQuery()->reorder()->oldest('id')
            ->where('service_id', $service->id)
            ->whereColumn('used', '<', 'sessions')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();
    }

    /** "14 March": no year, since it's often not known. */
    public function birthdayLabel(): ?string
    {
        return $this->birthday?->format('j F');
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
