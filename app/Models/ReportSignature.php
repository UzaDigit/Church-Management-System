<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportSignature extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['signed_at' => 'datetime', 'asked_at' => 'datetime']; }

    public function user() { return $this->belongsTo(User::class); }

    public function report() { return $this->belongsTo(PeriodReport::class, 'period_report_id'); }
}
