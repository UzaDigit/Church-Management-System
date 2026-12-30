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

    /** Its name in lists and notices: "Q4 2026", "H1 2026", "12/2026", or the days of a week. */
    public function getLabelAttribute(): string { return self::named($this->type, $this->year, $this->number); }

    public static function named(string $type, int $year, int $number): string
    {
        return match ($type) {
            'week' => implode(' - ', array_map(fn ($d) => $d->format('d/m/Y'), app(\App\Services\FinancialStatement::class)->period('week', $year, $number))),
            'month' => sprintf('%02d/%d', $number, $year), 'quarter' => "Q$number $year", 'half' => "H$number $year", default => (string) $year,
        };
    }

    public function signatures() { return $this->hasMany(ReportSignature::class)->orderBy('place'); }

    /** Completed, and everyone who must sign has signed. Only then may it be shared. */
    public function isSigned(): bool { return $this->completed_on && $this->signatures()->exists() && ! $this->signatures()->whereNull('signed_at')->exists(); }
}
