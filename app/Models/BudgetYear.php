<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The main budget of KDTC for one year. Without a total of its own, it is the sum of what the departments are given. */
class BudgetYear extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['year' => 'integer', 'total' => 'integer', 'approved_at' => 'datetime']; }

    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
}
