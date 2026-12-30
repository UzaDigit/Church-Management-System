<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Money KDTC must pay back (owe), or that others must pay KDTC (due). */
class Debt extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['amount' => 'integer']; }

    public function payments() { return $this->hasMany(DebtPayment::class)->orderBy('paid_on')->orderBy('id'); }

    public function account() { return $this->belongsTo(Account::class); }

    public function left(): int { return $this->amount - (int) $this->payments()->sum('amount'); }
}
