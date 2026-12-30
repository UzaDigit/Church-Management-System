<?php

namespace App\Models;

use App\Services\Accounts;
use Illuminate\Database\Eloquent\Model;

/** A bank account, a mobile money number or the cash box of KDTC. */
class Account extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['opening_balance' => 'integer', 'for_giving' => 'boolean', 'is_open' => 'boolean']; }

    public function scopeOpen($query) { return $query->where('is_open', true); }

    public function balance(): int { return app(Accounts::class)->balances()[$this->id] ?? 0; }

    public function used(): bool
    {
        return Contribution::where('account_id', $this->id)->exists() || Expense::where('account_id', $this->id)->exists() || AccountMove::where('from_id', $this->id)->orWhere('to_id', $this->id)->exists() || Debt::where('account_id', $this->id)->exists() || DebtPayment::where('account_id', $this->id)->exists();
    }
}
