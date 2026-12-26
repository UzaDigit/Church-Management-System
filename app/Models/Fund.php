<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Fund extends Model
{
    // Controllers only pass validated or fixed values.
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['goal' => 'integer', 'is_campaign' => 'boolean', 'is_open' => 'boolean'];
    }

    public function contributions() { return $this->hasMany(Contribution::class); }

    public function expenses() { return $this->hasMany(Expense::class); }

    public function balance(): int
    {
        return (int) $this->contributions()->where('status', 'confirmed')->sum('amount')
            - (int) $this->expenses()->where('status', 'paid')->sum('amount');
    }
}
