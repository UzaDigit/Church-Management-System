<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A member allowed to read one KDTC report, with the parts chosen for them. */
class ReportShare extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['parts' => 'array', 'opened_at' => 'datetime', 'emailed_at' => 'datetime', 'whatsapp_at' => 'datetime']; }

    public function user() { return $this->belongsTo(User::class); }

    public function report() { return $this->belongsTo(PeriodReport::class, 'period_report_id'); }
}
