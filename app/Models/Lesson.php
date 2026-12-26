<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lesson extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['week' => 'integer'];
    }

    public function scopeInOrder($query) { return $query->orderBy('week'); }
}
