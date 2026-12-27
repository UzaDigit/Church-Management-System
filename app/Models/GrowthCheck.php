<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GrowthCheck extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['answers'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'shared' => 'boolean', 'for_leaders' => 'boolean'];
    }

    public function user() { return $this->belongsTo(User::class); }

    /** Average of each area, 1 to 5. */
    public function areas(): array
    {
        $result = [];
        foreach (config('growth.areas') as $key => $area) {
            $values = array_filter(array_map(fn ($i) => $this->answers["{$key}_{$i}"] ?? null, range(1, count($area['items']))));
            $result[$key] = $values ? round(array_sum($values) / count($values), 1) : null;
        }

        return $result;
    }
}
