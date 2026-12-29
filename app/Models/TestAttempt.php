<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One try of the test after a class. */
class TestAttempt extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array { return ['passed' => 'boolean', 'taken_at' => 'datetime', 'percent' => 'integer', 'number' => 'integer']; }
}
