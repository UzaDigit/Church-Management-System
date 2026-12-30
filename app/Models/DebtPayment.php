<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DebtPayment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['amount' => 'integer']; }

    public function debt() { return $this->belongsTo(Debt::class); }

    public function account() { return $this->belongsTo(Account::class); }
}
