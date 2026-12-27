<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pledge extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'cancelled' => 'boolean'];
    }

    public function user() { return $this->belongsTo(User::class); }

    public function fund() { return $this->belongsTo(Fund::class); }

    /** Confirmed payments recorded against it, and confirmed contributions to the same fund since it was made which name no pledge. */
    public function paid(): int
    {
        return min($this->amount, (int) Contribution::where('user_id', $this->user_id)->where('fund_id', $this->fund_id)
            ->where('status', 'confirmed')->where(fn ($q) => $q->where('pledge_id', $this->id)->orWhere(fn ($o) => $o->whereNull('pledge_id')->where('paid_on', '>=', $this->pledged_on)))->sum('amount'));
    }

    /** Payments the treasurer has not confirmed yet. */
    public function waiting(): int
    {
        return (int) Contribution::where('pledge_id', $this->id)->where('status', 'pending')->sum('amount');
    }
}
