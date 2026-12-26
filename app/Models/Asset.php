<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Asset extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'value' => 'integer'];
    }

    public function department() { return $this->belongsTo(Department::class); }
}
