<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Testimony extends Model
{
    use Concerns\CanBeSuspended;

    // Controllers only pass validated or fixed values.
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['public_consent' => 'boolean', 'on_public_page' => 'boolean', 'show_photo' => 'boolean', 'photo_version' => 'integer'];
    }

    public function user() { return $this->belongsTo(User::class); }

    public function amens() { return $this->belongsToMany(User::class); }

    /** Name as the member asked for it; null means without a name. */
    public function shownName(): ?string
    {
        return match ($this->name_display) {
            'full' => $this->user?->name,
            'first' => $this->user?->firstName(),
            default => null,
        };
    }

    /** The member agreed, the name is shown and there is a photo. */
    public function wantsPhoto(): bool
    {
        return $this->show_photo && $this->name_display !== 'anonymous' && (bool) $this->user?->photo_version;
    }

    /** An administrator has seen exactly this photo. A new photo must be approved again. */
    public function photoApproved(): bool
    {
        return $this->wantsPhoto() && $this->photo_version === $this->user->photo_version;
    }

    public function photoUrl(): string { return "/photos/testimonies/{$this->id}?v={$this->user->photo_version}"; }
}
