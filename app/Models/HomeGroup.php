<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** People who meet: every week in one home, or, where they live far apart, on the days and in the places they agree on. */
class HomeGroup extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['conversation_id'];

    protected function casts(): array { return ['is_open' => 'boolean', 'weekday' => 'integer']; }

    public function leader() { return $this->belongsTo(User::class, 'leader_id'); }

    public function assistant() { return $this->belongsTo(User::class, 'assistant_id'); }

    public function people() { return $this->belongsToMany(User::class)->withTimestamps(); }

    public function meetings() { return $this->hasMany(HomeGroupMeeting::class)->orderByDesc('met_on'); }

    public function plans() { return $this->hasMany(HomeGroupPlan::class)->orderBy('meets_on')->orderBy('start_time'); }

    public function conversation() { return $this->belongsTo(Conversation::class); }

    /** @return array<int, int> its people and those who lead it */
    public function everyone(): array { return $this->people()->pluck('users.id')->merge([$this->leader_id, $this->assistant_id])->filter()->unique()->values()->all(); }

    public function ledBy(User $user): bool { return $user->isActive() && in_array($user->id, [$this->leader_id, $this->assistant_id], true); }

    /** The last day the group should have met: before today, and not before it was made. Without a fixed day, the last meeting that was confirmed. */
    public function lastDay(): ?string
    {
        if ($this->weekday === null) {
            return $this->plans()->whereNotNull('chosen_at')->where('meets_on', '<', now()->toDateString())->max('meets_on');
        }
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
