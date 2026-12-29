<?php

namespace App\Models;

use App\Support\Choices;
use Illuminate\Database\Eloquent\Model;

/** Who serves at an event, and in what. */
class Duty extends Model
{
    protected $guarded = ['id'];

    public function activity() { return $this->belongsTo(Activity::class); }

    public function user() { return $this->belongsTo(User::class); }

    /** "Preaching, Sunday discipleship, 03/01/2027 16:30": [English, Swahili]. */
    public function words(): array
    {
        $a = $this->activity;
        $day = date('d/m/Y', strtotime($a->starts_on)).($a->start_time ? ' '.substr($a->start_time, 0, 5) : '');

        return [Choices::word('duties', $this->role, 'en').', '.($a->title_en ?: $a->title_sw).", $day", Choices::word('duties', $this->role, 'sw').", {$a->title_sw}, $day"];
    }
}
