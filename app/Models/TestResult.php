<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How one student did in the test of a class: the best, the last, and the last one question by question. */
class TestResult extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['result' => 'array', 'sheet' => 'array', 'first_result' => 'array', 'first_at' => 'datetime', 'first' => 'integer', 'passed_at' => 'datetime', 'best' => 'integer', 'last' => 'integer', 'tries' => 'integer']; }

    public function user() { return $this->belongsTo(User::class); }
}
