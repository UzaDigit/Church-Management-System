<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lesson extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['week' => 'integer', 'own_topic' => 'boolean'];
    }

    /** Weeks whose usual topic KDTC changed. Asked for once in a request. @return array<int, int> */
    public static function renamed(): array
    {
        app()->bound('renamed-lessons') || app()->instance('renamed-lessons', static::where('own_topic', true)->pluck('week')->all());

        return app('renamed-lessons');
    }

    protected static function booted(): void { static::saved(fn () => app()->forgetInstance('renamed-lessons')); }

    public function scopeInOrder($query) { return $query->orderBy('week'); }
}
