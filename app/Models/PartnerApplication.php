<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A church or faith-based organisation that asks to become a KDTC centre (approving it creates the centre), or asks for a training on one topic. */
class PartnerApplication extends Model
{
    public const EQUIPMENT = ['projector', 'sound', 'internet', 'power', 'chairs'];

    /** The bodies a church or organisation may be under; the names are in resources/js/labels.js. */
    public const UMBRELLAS = ['cct', 'cpct', 'tec', 'sda', 'bakwata', 'other', 'none'];

    protected $guarded = ['id'];

    public function isTraining(): bool { return $this->purpose === 'training'; }

    protected function casts(): array { return ['equipment' => 'array', 'decided_at' => 'datetime']; }

    public function decider() { return $this->belongsTo(User::class, 'decided_by'); }
}
