<?php

namespace App\Models;

use App\Support\Operating;
use App\Services\Certificates;
use App\Services\ClassTest;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    /** Whoever is approved, or moves to another region, comes into the group of the region (App\Services\HomeGroups). */
    protected static function booted(): void
    {
        static::saved(function (User $user) {
            if ($user->wasRecentlyCreated || $user->wasChanged(['status', 'region'])) {
                DB::afterCommit(fn () => rescue(fn () => app(\App\Services\HomeGroups::class)->moved($user)));
            }
        });
    }

    protected function casts(): array
    {
        return ['password' => 'hashed', 'must_change_password' => 'boolean', 'weeks_completed' => 'integer', 'photo_version' => 'integer', 'calling_open' => 'boolean', 'wants_email' => 'boolean', 'wants_sms' => 'boolean', 'last_seen' => 'datetime', 'place_agreed_at' => 'datetime', 'chat_open' => 'boolean', 'chat_photo' => 'boolean', 'group_by_region' => 'boolean'];
    }

    public function department() { return $this->belongsTo(Department::class); }

    public function details() { return $this->hasOne(MemberDetail::class); }

    public function centre() { return $this->belongsTo(Centre::class); }

    public function contributions() { return $this->hasMany(Contribution::class); }

    /** Of the journey. Those of other classes: classCertificates. */
    public function certificate() { return $this->hasOne(Certificate::class)->where('design', 'journey')->whereNull('revoked_at'); }

    public function classCertificates() { return $this->hasMany(Certificate::class)->whereNotNull('study_class_id')->whereNull('revoked_at'); }

    public function scopeActive($query) { return $query->where('status', 'active'); }

    public function firstName(): string
    {
        return explode(' ', trim(preg_replace('/^(Eng|Dr|Rev|Mr|Mrs|Ms|Pr)\.?\s+/i', '', $this->name)))[0];
    }

    public function isActive(): bool { return $this->status === 'active'; }

    public function isAdmin(): bool { return $this->isActive() && $this->role === 'admin'; }

    /** The leadership category: KDTC's own, or the built-in one that goes with the role. Null for a member. */
    public function leadership(): ?Leadership
    {
        return $this->leadership_id ? Leadership::list()->firstWhere('id', $this->leadership_id) : Leadership::list()->firstWhere('key', $this->role);
    }

    /**
     * Who the person is at KDTC: the title the administrator wrote, else the name of their leadership category.
     * "Administrator" is only a role in this system, so $formal leaves it out: for signatures.
     *
     * @return array{0: ?string, 1: ?string} Swahili, English
     */
    public function title(bool $formal = false): array
    {
        if ($this->office_key && ($o = \App\Support\Choices::all()['offices'][$this->office_key] ?? null)) {
            return [$o['sw'], $o['en']];
        }
        $role = $formal && $this->isAdmin() ? null : $this->leadership();

        return [$role?->name_sw, $role?->name_en];
    }

    /** Sets the category and the matching role. The caller saves. */
    public function placeIn(?Leadership $category): self
    {
        $this->role = $category ? ($category->key ?? 'leader') : 'member';
        $this->leadership_id = $category && $category->key === null ? $category->id : null;

        return $this;
    }

    /** A permission from config/permissions.php. Administrators have them all. */
    public function may(string $permission): bool
    {
        return $this->isAdmin() || ($this->isActive() && in_array($permission, $this->leadership()?->allows() ?? [], true));
    }

    /** Active members whose category has the permission. Administrators are not included. */
    public static function allowed(string $permission)
    {
        [$own, $builtIn] = Leadership::list()->filter(fn ($l) => in_array($permission, $l->allows(), true))->partition(fn ($l) => $l->key === null);

        return static::active()->where('role', '!=', 'admin')->where(fn ($q) => $q->whereIn('leadership_id', $own->pluck('id'))->orWhere(fn ($q) => $q->whereNull('leadership_id')->whereIn('role', $builtIn->pluck('key'))));
    }

    /** Ids of administrators, with those whose category has the permission. */
    public static function office(?string $permission): array
    {
        return [...static::active()->where('role', 'admin')->pluck('id'), ...($permission ? static::allowed($permission)->pluck('id') : [])];
    }

    /** Whoever was given the money work does it. Until someone is, an administrator does. */
    public function handlesFinance(): bool
    {
        return $this->isAdmin() ? ! static::allowed('finance_handle')->exists() : $this->may('finance_handle');
    }

    /** Nobody confirms their own gift. If the giver is the only one who handles the money, an administrator does it. */
    public function mayConfirm(Contribution $c): bool
    {
        if ($c->user_id === $this->id) {
            return false;
        }

        return $this->handlesFinance() || ($this->isAdmin() && ! static::allowed('finance_handle')->whereKeyNot($c->user_id ?? 0)->exists());
    }

    public function seesFinance(): bool { return $this->may('finance_see'); }

    /** The accounting statements and the debts: the treasurer and administrators only, not everyone who may see the finances. */
    public function keepsBooks(): bool { return $this->isAdmin() || $this->may('finance_handle'); }

    public function approvesExpenses(): bool { return $this->may('expenses_approve'); }

    /** Works with departments, projects or money, so sees those pages. */
    public function isStaff(): bool { return $this->may('department') || $this->may('finance_see') || $this->may('expenses_approve') || $this->may('projects'); }

    public function seesReport(): bool { return $this->may('finance_see') || $this->may('report'); }

    /** Someone who manages members may not touch a leader's account; otherwise they could take over an administrator's. */
    public function managesAccountOf(User $member): bool { return $this->isAdmin() || ($this->may('members') && $member->role === 'member'); }

    public function seesTeamPrayers(): bool
    {
        return $this->may('prayer') || $this->guides('prayer');
    }

    /** Leader or assistant of the department of this kind. */
    public function guides(string $kind): bool
    {
        return $this->isActive() && $this->department?->kind === $kind && in_array($this->position, ['leader', 'assistant'], true);
    }

    /** Everything about a class is set by administrators. Whoever teaches it only sees it: ClassWeek::taughtBy. */
    public function managesClasses(): bool { return $this->isAdmin(); }

    /** The office operator, and those who manage all events. */
    public function takesAttendance(): bool { return $this->may('attendance') || $this->may('activities_all'); }

    public function managesCare(): bool { return $this->may('care') || $this->guides('welfare'); }

    public function managesGroups(): bool { return $this->may('groups'); }

    public function managesAssets(): bool { return $this->may('assets') || $this->guides('building'); }

    public function managesLibrary(): bool { return $this->may('library'); }

    /** Calling results of everyone, or of their own department. */
    public function seesGiftings(): bool { return $this->may('giftings_all') || ($this->may('giftings') && $this->department_id !== null); }

    /**
     * Sets how many of the ten classes were taken, and remembers the day of graduation. Seven are enough (config/operating.php),
     * but someone in a class still under way graduates when its last week opens, unless all ten are done before. The test must be passed too;
     * only someone who was never in a class here, whose weeks an administrator entered from the paper records, has no test to take.
     */
    public function setWeeks(int $weeks): void
    {
        $this->weeks_completed = $weeks;
        // A graduate stays one, also when more weeks are needed later; only a correction to fewer weeks takes it away.
        $enough = $weeks >= Operating::get('graduate_weeks') || ($this->completed_on !== null && $weeks >= (int) $this->getOriginal('weeks_completed'));
        $ready = $weeks >= StudyClass::WEEKS || ($enough && ! StudyClass::underWay()->whereHas('students', fn ($q) => $q->whereKey($this->id))->exists());
        $tested = $this->completed_on !== null || ClassTest::passed($this) || ! StudyClass::where('kind', 'journey')->whereHas('students', fn ($q) => $q->whereKey($this->id))->exists();
        $this->completed_on = $enough ? ($this->completed_on ?? ($ready && $tested ? now()->toDateString() : null)) : null;
        $this->save();
        app(Certificates::class)->sync($this);
    }

    /** Every activity, or their own department's. Whoever leads the programmes department manages them all. */
    public function managesActivitiesOf(?int $departmentId): bool
    {
        return $this->may('activities_all') || ($this->may('activities') && $this->department_id
            && ($this->department?->kind === 'programmes' || $this->department_id === $departmentId));
    }

    public function actsForDepartment(?int $departmentId): bool
    {
        return $this->isAdmin() || ($this->isStaff() && $departmentId && $this->department_id === $departmentId);
    }

    /**
     * An administrator, or a category allowed to, approves. Nobody approves their own request, with one exception: an administrator
     * while nobody else can do it, for example while one person runs the system. The action is then recorded as such.
     * Whoever handles the money may approve an administrator's request, so that it never waits for the person who asked.
     */
    public function mayApprove(Expense $expense): bool
    {
        if ($expense->status !== 'requested') {
            return false;
        }
        if ($expense->user_id === $this->id) {
            return $this->isAdmin() && ! static::otherApprovers($this->id)->exists();
        }

        return $this->approvesExpenses() || ($this->may('finance_handle') && $expense->user?->role === 'admin');
    }

    /** Who else can approve an administrator's own request. */
    public static function otherApprovers(?int $exceptId)
    {
        return static::active()->whereKeyNot($exceptId ?? 0)->where(fn ($q) => $q->where('role', 'admin')->orWhereIn('id', static::allowed('finance_handle')->select('id'))->orWhereIn('id', static::allowed('expenses_approve')->select('id')));
    }

    /** Who can approve a department's request. */
    public static function approvers()
    {
        return static::active()->where(fn ($q) => $q->where('role', 'admin')->orWhereIn('id', static::allowed('expenses_approve')->select('id')));
    }
}
