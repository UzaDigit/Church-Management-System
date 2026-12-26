<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Resource extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['week' => 'integer'];
    }

    public function user() { return $this->belongsTo(User::class); }
}
