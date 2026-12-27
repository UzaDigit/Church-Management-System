<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'must_change_password' => 'boolean', 'weeks_completed' => 'integer', 'photo_version' => 'integer', 'calling_open' => 'boolean'];
    }

    public function department() { return $this->belongsTo(Department::class); }

    public function centre() { return $this->belongsTo(Centre::class); }

    public function contributions() { return $this->hasMany(Contribution::class); }

    public function scopeActive($query) { return $query->where('status', 'active'); }

    public function firstName(): string
    {
        return explode(' ', trim(preg_replace('/^(Eng|Dr|Rev|Mr|Mrs|Ms|Pr)\.?\s+/i', '', $this->name)))[0];
    }

    public function isActive(): bool { return $this->status === 'active'; }

    public function isAdmin(): bool { return $this->isActive() && $this->role === 'admin'; }

    /** The treasurer handles money. Until one is appointed, an administrator does. */
    public function handlesFinance(): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        return $this->role === 'treasurer'
            || ($this->role === 'admin' && ! static::active()->where('role', 'treasurer')->exists());
    }

    public function seesFinance(): bool { return $this->isAdmin() || ($this->isActive() && $this->role === 'treasurer'); }

    public function isStaff(): bool { return $this->isActive() && in_array($this->role, ['admin', 'treasurer', 'leader'], true); }

    public function seesTeamPrayers(): bool
    {
        return $this->isAdmin() || $this->guides('prayer');
    }

    /** Leader or assistant of the department of this kind. */
    public function guides(string $kind): bool
    {
        return $this->isActive() && $this->department?->kind === $kind && in_array($this->position, ['leader', 'assistant'], true);
    }

    public function managesClasses(): bool { return $this->isAdmin() || ($this->role === 'leader' && $this->guides('programmes')); }

    public function managesCare(): bool { return $this->isAdmin() || $this->guides('welfare'); }

    public function managesAssets(): bool { return $this->isAdmin() || $this->guides('building'); }

    public function managesLibrary(): bool { return $this->isAdmin() || ($this->isActive() && $this->role === 'leader'); }

    /** Calling results: administrators see everyone, a leader their own department. */
    public function seesGiftings(): bool { return $this->isAdmin() || ($this->isActive() && $this->role === 'leader' && $this->department_id !== null); }

    /** Sets the week count and remembers the day the ten weeks were finished. */
    public function setWeeks(int $weeks): void
    {
        $this->weeks_completed = $weeks;
        $this->completed_on = $weeks >= 10 ? ($this->completed_on ?? now()->toDateString()) : null;
        $this->save();
    }

    /** Administrators and the programmes leader manage every activity; other leaders manage their department's. */
    public function managesActivitiesOf(?int $departmentId): bool
    {
        return $this->isAdmin() || ($this->isActive() && $this->role === 'leader' && $this->department_id
            && ($this->department?->kind === 'programmes' || $this->department_id === $departmentId));
    }

    public function actsForDepartment(?int $departmentId): bool
    {
        return $this->isAdmin() || ($this->isStaff() && $departmentId && $this->department_id === $departmentId);
    }

    /**
     * An administrator approves. An administrator's own request goes to another administrator or the treasurer.
     * Only when nobody else can do it, for example while one person runs the system, may they approve their own,
     * and the action is then recorded as such.
     */
    public function mayApprove(Expense $expense): bool
    {
        if ($expense->status !== 'requested' || ! $this->seesFinance()) {
            return false;
        }
        if ($expense->user_id === $this->id) {
            return $this->isAdmin() && ! static::otherApprovers($this->id)->exists();
        }

        return $this->isAdmin() || $expense->user?->role === 'admin';
    }

    public static function otherApprovers(?int $exceptId)
    {
        return static::active()->whereIn('role', ['admin', 'treasurer'])->whereKeyNot($exceptId ?? 0);
    }
}
