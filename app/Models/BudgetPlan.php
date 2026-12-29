<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one department asks for in a year, item by item. What it is given is in Budget. */
class BudgetPlan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['year' => 'integer', 'amount' => 'integer', 'lines' => 'array']; }

    public function department() { return $this->belongsTo(Department::class); }

    public function writer() { return $this->belongsTo(User::class, 'written_by'); }
}
