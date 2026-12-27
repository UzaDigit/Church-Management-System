<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Certificate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['emailed_at' => 'datetime', 'whatsapp_at' => 'datetime', 'revoked_at' => 'datetime']; }

    public function user() { return $this->belongsTo(User::class); }

    public function scopeValid($query) { return $query->whereNull('revoked_at'); }

    public function link(): string { return url("/cheti/{$this->token}"); }

    public function fileName(): string { return 'KDTC-cheti-'.str_replace('/', '-', $this->number).'.pdf'; }

    public function present(): array { return $this->only(['id', 'number', 'name', 'awarded_on']) + ['link' => $this->link()]; }
}
