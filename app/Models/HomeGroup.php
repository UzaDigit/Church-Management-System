<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** People who meet every week in one home. */
class HomeGroup extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['is_open' => 'boolean', 'weekday' => 'integer']; }

    public function leader() { return $this->belongsTo(User::class, 'leader_id'); }

    public function assistant() { return $this->belongsTo(User::class, 'assistant_id'); }

    public function people() { return $this->belongsToMany(User::class)->withTimestamps(); }

    public function meetings() { return $this->hasMany(HomeGroupMeeting::class)->orderByDesc('met_on'); }

    public function ledBy(User $user): bool { return $user->isActive() && in_array($user->id, [$this->leader_id, $this->assistant_id], true); }

    /** The last day the group should have met: before today, and not before it was made. */
    public function lastDay(): ?string
    {
        $day = now()->subDay();
        $day = $day->subDays(($day->dayOfWeek - $this->weekday + 7) % 7)->toDateString();

        return $day >= $this->created_at->toDateString() ? $day : null;
    }

    /** Nothing was written about the last week: neither that they met nor that they did not. */
    public function isLate(): bool
    {
        $day = $this->lastDay();

        return $this->is_open && $day !== null && ! $this->meetings->contains(fn ($m) => $m->met_on >= $day);
    }
}
