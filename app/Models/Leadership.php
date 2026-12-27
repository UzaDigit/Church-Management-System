<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** A leadership category and what it may do. */
class Leadership extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['permissions' => 'array']; }

    protected static function booted(): void
    {
        static::saved(fn () => app()->forgetInstance('leaderships'));
        static::deleted(fn () => app()->forgetInstance('leaderships'));
    }

    /** All categories, read once for each request. */
    public static function list(): Collection
    {
        if (! app()->bound('leaderships')) {
            app()->instance('leaderships', static::orderBy('id')->get());
        }

        return app('leaderships');
    }

    /** @return array<int, string> with what each permission brings along */
    public function allows(): array
    {
        $own = $this->permissions ?? [];

        return array_values(array_unique([...$own, ...collect($own)->flatMap(fn ($p) => config("permissions.implies.$p", []))->all()]));
    }

    /** @return array<int, string> */
    public static function keys(): array
    {
        return collect(config('permissions.groups'))->flatMap(fn ($g) => array_keys($g['items']))->all();
    }
}
