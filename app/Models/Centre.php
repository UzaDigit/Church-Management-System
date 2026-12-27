<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Centre extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['logo'];

    protected function casts(): array
    {
        return ['is_open' => 'boolean', 'on_public_page' => 'boolean', 'logo_version' => 'integer'];
    }

    public function users() { return $this->hasMany(User::class); }
}
