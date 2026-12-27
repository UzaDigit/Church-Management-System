<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Someone shown on the public page: the founder as "Our leader" (is_head), the others as "Our leadership" or "Our management" (team). It gives no rights in the system; those are under Leadership and permissions.
 * An appointed leader has a row by itself and fills it in on their profile page; the administrator may also add people without an account.
 */
class Leader extends Model
{
    public const TEAMS = ['leadership', 'management'];

    protected $guarded = [];

    protected $attributes = ['team' => 'management'];

    protected $hidden = ['photo', 'created_at', 'updated_at'];

    protected function casts(): array { return ['shown' => 'boolean', 'agreed' => 'boolean', 'is_head' => 'boolean', 'photo_version' => 'integer', 'place' => 'integer']; }

    public function user() { return $this->belongsTo(User::class); }

    /** Agreed by the person, not hidden by the administrator, and still a leader if they have an account. */
    public function scopePublic($query)
    {
        return $query->where('shown', true)->where('agreed', true)->where(fn ($q) => $q->whereNull('user_id')->orWhereHas('user', fn ($q) => $q->where('status', 'active')->where('role', '!=', 'member')));
    }

    /** The row of an appointed leader, made when it is not there. The role follows the appointment. */
    public static function of(User $user, ?Leadership $title = null): self
    {
        $row = static::firstOrNew(['user_id' => $user->id]);
        $now = $title ?? $user->leadership();
        if (! $row->exists || $title) {
            $row->fill(['role_sw' => $now?->name_sw ?? 'Kiongozi', 'role_en' => $now?->name_en ?? 'Leader']);
        }
        if (! $row->exists) {
            $row->fill(['name' => mb_substr($user->name, 0, 120), 'agreed' => false, 'shown' => true, 'place' => static::max('place') + 1]);
        }
        $row->save();

        return $row;
    }

    public function card(): array { return $this->only(['id', 'name', 'role_sw', 'role_en', 'bio_sw', 'bio_en', 'is_head', 'team']) + ['photo' => $this->photo_version ? "/photos/leaders/{$this->id}?v={$this->photo_version}" : null]; }

    /** Everything except the photo itself, which has its own address. */
    public static function listed(bool $all = false)
    {
        $rows = ($all ? static::query() : static::public())->with('user:id,role,status')->orderByDesc('is_head')->orderBy('team')->orderBy('place')->orderBy('id')->get(['id', 'is_head', 'team', 'user_id', 'name', 'role_sw', 'role_en', 'bio_sw', 'bio_en', 'photo_version', 'place', 'shown', 'agreed']);

        return $rows->map(fn (Leader $l) => $l->card() + ($all ? ['shown' => $l->shown, 'agreed' => $l->agreed, 'account' => $l->user_id !== null, 'ended' => $l->user && ($l->user->role === 'member' || $l->user->status !== 'active')] : []))->toBase();
    }
}
