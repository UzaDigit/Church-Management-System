<?php

namespace App\Models;

use App\Documents\CertificatePdf;
use Illuminate\Database\Eloquent\Model;

class Certificate extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['design' => 'journey'];

    protected function casts(): array { return ['emailed_at' => 'datetime', 'whatsapp_at' => 'datetime', 'revoked_at' => 'datetime']; }

    public function user() { return $this->belongsTo(User::class); }

    public function studyClass() { return $this->belongsTo(StudyClass::class); }

    public function scopeValid($query) { return $query->whereNull('revoked_at'); }

    public function link(): string { return url("/cheti/{$this->token}"); }

    public function fileName(): string { return 'KDTC-cheti-'.str_replace('/', '-', $this->number).'.pdf'; }

    /** The class it was earned in: [Swahili, English as printed]. */
    public function courses(): array { return $this->design === 'journey' ? ['Safari ya Kugundua Kusudi', 'The Journey to Discover Purpose: From Eden to Eternity'] : [(string) $this->course, (string) $this->course_en]; }

    /** What a screen needs to show it (CertificateCard.vue). */
    public function present(): array
    {
        [$sw, $en] = $this->courses();

        return $this->only(['id', 'number', 'name', 'awarded_on', 'design']) + ['link' => $this->link(), 'course_sw' => $sw, 'course_en' => $en, 'look' => CertificatePdf::look($this)];
    }
}
