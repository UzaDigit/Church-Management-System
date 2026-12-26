<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'must_change_password' => 'boolean', 'weeks_completed' => 'integer'];
    }

    public function department() { return $this->belongsTo(Department::class); }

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
        return $this->isAdmin() || ($this->isActive() && $this->department?->kind === 'prayer' && in_array($this->position, ['leader', 'assistant'], true));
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

    public function mayApprove(Expense $expense): bool
    {
        if ($expense->status !== 'requested' || $expense->user_id === $this->id) {
            return false;
        }

        // An administrator approves. An administrator's own request is approved by the treasurer.
        return $this->isAdmin() || ($this->isActive() && $this->role === 'treasurer' && $expense->user?->role === 'admin');
    }
}
