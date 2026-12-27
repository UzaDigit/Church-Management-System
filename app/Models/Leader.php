<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Someone shown under "Our leaders" on the public page. It gives no rights in the system; those are under Leaders and permissions. */
class Leader extends Model
{
    protected $guarded = [];

    protected $hidden = ['photo', 'created_at', 'updated_at'];

    protected function casts(): array { return ['shown' => 'boolean', 'photo_version' => 'integer', 'place' => 'integer']; }

    /** Everything except the photo itself, which has its own address. */
    public static function listed(bool $all = false)
    {
        return static::when(! $all, fn ($q) => $q->where('shown', true))->orderBy('place')->orderBy('id')
            ->get(['id', 'name', 'role_sw', 'role_en', 'bio_sw', 'bio_en', 'photo_version', 'place', 'shown'])
            ->map(fn (Leader $l) => $l->only(['id', 'name', 'role_sw', 'role_en', 'bio_sw', 'bio_en', 'shown']) + ['photo' => $l->photo_version ? "/photos/leaders/{$l->id}?v={$l->photo_version}" : null]);
    }
}
