<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CallingAssessment extends Model
{
    protected $guarded = ['id'];

    /** Single answers are never sent out, not even to administrators. */
    protected $hidden = ['raw_answers'];

    protected function casts(): array
    {
        return ['raw_answers' => 'array', 'category_scores' => 'array', 'heart_tags' => 'array', 'ability_tags' => 'array', 'experience_tags' => 'array', 'completed_at' => 'datetime', 'is_open' => 'boolean'];
    }

    public function user() { return $this->belongsTo(User::class); }
}
