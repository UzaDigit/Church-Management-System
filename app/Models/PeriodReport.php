<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PeriodReport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['texts' => 'array', 'figures' => 'array'];
    }
}
