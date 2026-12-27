<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A church that asks to become a KDTC centre. Approving it creates the centre. */
class PartnerApplication extends Model
{
    public const EQUIPMENT = ['projector', 'sound', 'internet', 'power', 'chairs'];

    protected $guarded = ['id'];

    protected function casts(): array { return ['equipment' => 'array', 'decided_at' => 'datetime']; }

    public function decider() { return $this->belongsTo(User::class, 'decided_by'); }
}
