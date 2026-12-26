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

    /** Confirmed contributions to the same fund since the pledge was made count towards it. */
    public function paid(): int
    {
        return min($this->amount, (int) Contribution::where('user_id', $this->user_id)->where('fund_id', $this->fund_id)
            ->where('status', 'confirmed')->where('paid_on', '>=', $this->pledged_on)->sum('amount'));
    }
}
