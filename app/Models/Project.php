<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    public const NATURES = ['operations', 'building', 'event', 'training', 'outreach', 'welfare', 'other'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['budget' => 'integer', 'is_open' => 'boolean'];
    }

    public function fund() { return $this->belongsTo(Fund::class); }

    public function expenses() { return $this->hasMany(Expense::class); }
}
