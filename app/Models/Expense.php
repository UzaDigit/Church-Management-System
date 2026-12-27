<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    // Controllers only pass validated or fixed values.
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    public function user() { return $this->belongsTo(User::class); }

    public function project() { return $this->belongsTo(Project::class); }

    public function account() { return $this->belongsTo(Account::class); }

    public function fund() { return $this->belongsTo(Fund::class); }

    public function department() { return $this->belongsTo(Department::class); }
}
