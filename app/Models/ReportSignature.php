<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportSignature extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['signed_at' => 'datetime', 'asked_at' => 'datetime']; }

    /** "Approved by (Executive Director)". Someone who signs as something else already has it in the role. @return array{role_sw: string, role_en: string} */
    public function roles(): array
    {
        $plain = in_array($this->role_en, ['Prepared by', 'Approved by', 'Checked by'], true);

        return ['role_sw' => $this->role_sw.($plain && $this->title_sw ? " ({$this->title_sw})" : ''), 'role_en' => $this->role_en.($plain && $this->title_en ? " ({$this->title_en})" : '')];
    }

    public function user() { return $this->belongsTo(User::class); }

    public function report() { return $this->belongsTo(PeriodReport::class, 'period_report_id'); }
}
