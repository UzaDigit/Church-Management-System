<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Budget extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'year' => 'integer'];
    }

    public function department() { return $this->belongsTo(Department::class); }
}
