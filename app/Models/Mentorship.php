<?php

namespace App\Models;

use App\Support\Operating;
use Illuminate\Database\Eloquent\Model;

/** One person (the mentor) walks with another (the disciple). Without a mentor, the disciple has asked for one. */
class Mentorship extends Model
{
    /** Why it ended. [English, Swahili] */
    public const ENDS = ['grown' => ['Has grown and can disciple others', 'Amekomaa, anaweza kulea wengine'], 'changed' => ['Given to another mentor', 'Amepewa mlezi mwingine'], 'moved' => ['Moved or left', 'Amehama au ameondoka'], 'stopped' => ['Stopped', 'Wamesitisha']];

    public const WAYS = ['person', 'phone', 'online'];

    protected $guarded = ['id'];

    public function mentor() { return $this->belongsTo(User::class, 'mentor_id'); }

    public function disciple() { return $this->belongsTo(User::class, 'disciple_id'); }

    public function meetings() { return $this->hasMany(MentorMeeting::class)->orderByDesc('met_on')->orderByDesc('id'); }

    public function scopeRunning($query) { return $query->whereNull('ended_on')->whereNotNull('mentor_id'); }

    public function scopeWaiting($query) { return $query->whereNull('ended_on')->whereNull('mentor_id'); }

    /** No meeting for longer than KDTC allows. */
    public function isQuiet(?string $last): bool { return $this->mentor_id && ($last ?? $this->started_on) < now()->subDays((int) Operating::get('mentor_quiet'))->toDateString(); }
}
