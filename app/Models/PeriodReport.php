<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PeriodReport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['texts' => 'array', 'figures' => 'array'];
    }

    public function signatures() { return $this->hasMany(ReportSignature::class)->orderBy('place'); }

    /** Completed, and everyone who must sign has signed. Only then may it be shared. */
    public function isSigned(): bool { return $this->completed_on && $this->signatures()->exists() && ! $this->signatures()->whereNull('signed_at')->exists(); }
}
