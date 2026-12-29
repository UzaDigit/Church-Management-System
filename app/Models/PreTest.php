<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a student knew before a class. Taken once; which answers were wrong is not told, so that the test after the class stays honest. */
class PreTest extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['sheet' => 'array', 'result' => 'array', 'taken_at' => 'datetime', 'percent' => 'integer']; }

    public function user() { return $this->belongsTo(User::class); }
}
