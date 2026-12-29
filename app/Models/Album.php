<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Pictures of one event. Draft: those who prepare it. Members: active members. Public: everyone, on the website. */
class Album extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['told_at' => 'datetime', 'cover_id' => 'integer']; }

    public function photos() { return $this->hasMany(AlbumPhoto::class)->orderBy('id'); }

    public function activity() { return $this->belongsTo(Activity::class); }

    /** An album without pictures is only for those who prepare it. */
    public function scopeSeenBy(Builder $query, ?User $user): void
    {
        if ($user?->isActive() && $user->may('gallery')) {
            return;
        }
        $query->where(fn ($q) => $q->where(fn ($q) => $q->whereIn('shown_to', $user?->isActive() ? ['public', 'members'] : ['public'])->whereHas('photos'))
            ->when($user?->isActive() && $user->may('activities'), fn ($q) => $q->orWhere(fn ($q) => $q->where('shown_to', '!=', 'public')
                ->when(! $user->managesActivitiesOf(null), fn ($q) => $q->where('department_id', $user->department_id ?? 0)))));
    }

    /** What is already on the website is changed only by those who may put it there. */
    public function managedBy(?User $user): bool
    {
        return $user !== null && $user->isActive() && ($user->may('gallery') || ($this->shown_to !== 'public' && $user->managesActivitiesOf($this->department_id)));
    }

    public function cover(): ?AlbumPhoto { return $this->photos->firstWhere('id', $this->cover_id) ?? $this->photos->first(); }
}
