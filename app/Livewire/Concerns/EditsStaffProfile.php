<?php

namespace App\Livewire\Concerns;

use App\Support\SocialLinks;
use Livewire\WithFileUploads;

/**
 * The profile picture and social links on the "Add team member" and team member pages.
 * Pair with the partials.staff-photo-field and partials.staff-social-fields views.
 */
trait EditsStaffProfile
{
    use WithFileUploads;

    /** A newly picked picture, not yet saved. */
    public $photo;

    public string $instagram = '';

    public string $tiktok = '';

    public string $facebook = '';

    protected function profileRules(): array
    {
        return [
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
            'instagram' => ['nullable', 'string', 'max:255', SocialLinks::rule('instagram')],
            'tiktok' => ['nullable', 'string', 'max:255', SocialLinks::rule('tiktok')],
            'facebook' => ['nullable', 'string', 'max:255', SocialLinks::rule('facebook')],
        ];
    }

    protected function profileMessages(): array
    {
        return [
            'photo.image' => 'The picture must be an image (JPG, PNG, WebP or GIF).',
            'photo.mimes' => 'The picture must be an image (JPG, PNG, WebP or GIF).',
            'photo.max' => 'The picture must be 4 MB or smaller.',
        ];
    }

    // Check the picture as soon as it's picked, so a wrong file shows an error rather than a broken preview.
    public function updatedPhoto(): void
    {
        $this->validateOnly('photo', $this->profileRules(), $this->profileMessages());
    }

    public function clearPhoto(): void
    {
        $this->photo = null;
        $this->resetErrorBag('photo');
    }

    /** Column values for the social links, as full https links (or null). */
    protected function socialColumns(): array
    {
        return [
            'instagram_url' => SocialLinks::normalise('instagram', $this->instagram) ?: null,
            'tiktok_url' => SocialLinks::normalise('tiktok', $this->tiktok) ?: null,
            'facebook_url' => SocialLinks::normalise('facebook', $this->facebook) ?: null,
        ];
    }
}
