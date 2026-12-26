<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Testimony extends Model
{
    // Controllers only pass validated or fixed values.
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['public_consent' => 'boolean', 'on_public_page' => 'boolean'];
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
}
