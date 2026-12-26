<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Centre extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_open' => 'boolean'];
    }

    public function users() { return $this->hasMany(User::class); }
}
