<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Asset extends Model
{
    use Concerns\CanBeSuspended;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'value' => 'integer', 'life' => 'integer', 'expense_id' => 'integer'];
    }

    public function expense() { return $this->belongsTo(Expense::class); }

    public function department() { return $this->belongsTo(Department::class); }
}
