<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable // implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'email_opt_out_at' => 'datetime',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->map(fn (string $name) => Str::of($name)->substr(0, 1))
            ->implode('');
    }

    /** Owner admins can do everything; support admins can look, help and log in as users, but not change prices, settings or money. */
    public function isAdminOwner(): bool
    {
        return $this->is_admin && $this->admin_role !== 'support';
    }

    public function adminRoleLabel(): ?string
    {
        return $this->is_admin ? ($this->admin_role === 'support' ? 'Support admin' : 'Owner admin') : null;
    }

    public function ownedShops(): HasMany
    {
        return $this->hasMany(Shop::class, 'owner_id');
    }

    public function staffMemberships(): HasMany
    {
        return $this->hasMany(Staff::class);
    }

    public function customerProfiles(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /** Shops this user owns or works at. */
    public function accessibleShops(): Builder
    {
        return Shop::query()
            ->where(fn (Builder $q) => $q
                ->where('owner_id', $this->id)
                ->orWhereIn('id', Staff::where('user_id', $this->id)->where('is_active', true)->select('shop_id')))
            ->orderBy('name');
    }

    public function canAccessShop(Shop $shop): bool
    {
        return $this->is_admin
            || $shop->owner_id === $this->id
            || Staff::where('shop_id', $shop->id)->where('user_id', $this->id)->where('is_active', true)->exists();
    }

    /** Owners and managers can change shop settings, services, staff and hours. */
    public function canManageShop(Shop $shop): bool
    {
        return $this->is_admin
            || $shop->owner_id === $this->id
            || Staff::where('shop_id', $shop->id)->where('user_id', $this->id)->where('is_active', true)->where('role', 'manager')->exists();
    }

    /** All bookings made by this user across every shop. */
    public function bookings(): Builder
    {
        return Booking::query()->whereIn('customer_id', $this->customerProfiles()->select('id'));
    }
}
