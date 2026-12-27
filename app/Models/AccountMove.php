<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountMove extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['amount' => 'integer', 'cancelled' => 'boolean']; }

    public function from() { return $this->belongsTo(Account::class, 'from_id'); }

    public function to() { return $this->belongsTo(Account::class, 'to_id'); }

    public function user() { return $this->belongsTo(User::class); }
}
