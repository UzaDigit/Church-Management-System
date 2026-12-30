<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Leader;
use App\Models\Leadership;
use App\Models\Notice;
use App\Models\PaperSignature;
use App\Models\User;
use App\Support\Choices;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Leadership categories, their permissions, and who holds them. Administrators only (see routes/web.php). */
class LeadershipController extends Controller
{
    public function index()
    {
        $holders = User::where('role', '!=', 'member')->whereNotIn('status', ['pending', 'declined'])->orderBy('name')->get();
        $teams = Leader::whereNotNull('user_id')->pluck('team', 'user_id');

        return [
            'groups' => config('permissions.groups'), 'admin_only' => config('permissions.admin_only'),
            'offices' => ChoiceController::list('offices'),
            'categories' => Leadership::list()->map(fn (Leadership $l) => $l->only(['id', 'key', 'name_sw', 'name_en', 'permissions'])
                + ['people' => $holders->filter(fn ($u) => $u->leadership()?->id === $l->id)->map(fn ($u) => $u->only(['id', 'name', 'department_id', 'position', 'status', 'office_key']) + ['team' => $teams[$u->id] ?? 'management'])->values()])->values(),
        ];
    }

    public function save(Request $request, ?Leadership $leadership = null)
    {
        abort_if($leadership?->key === 'admin', 403);
        $data = $request->validate(['name_sw' => 'required|string|max:80', 'name_en' => 'nullable|string|max:80', 'permissions' => 'present|array', 'permissions.*' => ['string', 'distinct', Rule::in(Leadership::keys())]]);
        $data['name_en'] = $data['name_en'] ?? $data['name_sw'];
        $data['permissions'] = array_values(array_intersect(Leadership::keys(), $data['permissions']));
        $leadership?->exists ? $leadership->update($data) : Leadership::create($data);
        AuditEntry::record('Set permissions of', $data['name_sw']);
        Notice::send(User::office(null), 'Permissions were changed: '.$data['name_en'], 'Ruhusa zimebadilishwa: '.$data['name_sw'], 'leadership', 'leadership');

        return $this->done(__('Saved'));
    }

    /** Any category, also Administrator, may be called what KDTC calls it. The key and the permissions stay. */
    public function rename(Request $request, Leadership $leadership)
    {
        $data = $request->validate(['name_sw' => 'required|string|max:80', 'name_en' => 'nullable|string|max:80']);
        $data = ['name_sw' => trim($data['name_sw']), 'name_en' => trim($data['name_en'] ?? '') ?: trim($data['name_sw'])];
        foreach ($data as $field => $name) {
            if (Leadership::list()->contains(fn ($l) => $l->id !== $leadership->id && mb_strtolower($l->$field) === mb_strtolower($name))) {
                $this->refuse($field, __('This name is already in the list.'));
            }
        }
        $before = $leadership->name_sw;
        $leadership->update($data);
        AuditEntry::record('Renamed a leadership category', $before.' → '.$data['name_sw']);

        return $this->done(__('Saved'));
    }

    public function destroy(Leadership $leadership)
    {
        abort_if($leadership->key !== null, 403);
        abort_if(User::where('leadership_id', $leadership->id)->exists(), 409, __('Someone still holds this position. Give them another one first.'));
        AuditEntry::record('Removed leadership category', $leadership->name_sw);
        $leadership->delete();

        return $this->done(__('Removed'));
    }

    /** The person, and the other administrators, when the position is new. */
    public static function tell(User $member, ?Leadership $new, ?int $before): void
    {
        if ($before === $new?->id) {
            return;
        }
        if ($new) {
            Leader::of($member, $new);
            Notice::send($member->id, 'You have been appointed: '.$new->name_en.'. Fill in your public profile.', 'Umeteuliwa kuwa: '.$new->name_sw.'. Jaza wasifu wako wa umma.', 'profile', 'leadership');
        }
        Notice::send(array_diff(User::office(null), [$member->id]), $member->name.($new ? ' was appointed: '.$new->name_en : ' is no longer a leader'), $member->name.($new ? ' ameteuliwa kuwa: '.$new->name_sw : ' si kiongozi tena'), 'leadership', 'leadership');
    }

    /** The title at KDTC. It gives no rights. */
    public function office(Request $request, User $member)
    {
        $office = $request->validate(['office_key' => ['nullable', Rule::in(Choices::open('offices', $member->office_key))]])['office_key'] ?? null;
        abort_if(in_array($member->status, ['pending', 'declined'], true), 409, __('Approve this member first.'));
        $first = ! $member->office_key;
        $member->update(['office_key' => $office]);
        [$sw, $en] = $office ? $member->title() : [null, null];
        // Signatures given before there was a title carried the role in the system instead; they get the title now.
        if ($first && $office && ($role = $member->leadership())) {
            PaperSignature::where('user_id', $member->id)->where('title_en', $role->name_en)->update(['title_sw' => $sw, 'title_en' => $en]);
        }
        AuditEntry::record('Set the title of a leader', $member->name.': '.($sw ?? '-'));

        return $this->done(__('Saved'));
    }

    /** Gives a member a leadership position, changes it, or takes it away (leadership_id empty). */
    public function appoint(Request $request, User $member)
    {
        $data = $request->validate(['leadership_id' => 'nullable|exists:leaderships,id', 'department_id' => 'nullable|exists:departments,id', 'position' => 'required|in:member,assistant,leader', 'team' => ['nullable', Rule::in(Leader::TEAMS)]]);
        abort_if(in_array($member->status, ['pending', 'declined'], true), 409, __('Approve this member first.'));
        $new = isset($data['leadership_id']) ? Leadership::find($data['leadership_id']) : null;
        if ($member->is($request->user()) && $new?->key !== 'admin') {
            $this->refuse('leadership_id', __('You cannot remove your own administrator access.'));
        }
        $before = $member->leadership()?->id;
        $member->placeIn($new)->fill(collect($data)->only(['department_id', 'position'])->all())->save();
        if ($before !== $new?->id) {
            AuditEntry::record($new ? 'Appointed' : 'Ended leadership of', $member->name.($new ? ': '.$new->name_sw : ''));
            self::tell($member, $new, $before);
        }
        if ($new && isset($data['team'])) {
            Leader::of($member)->update(['team' => $data['team']]);
        }

        return $this->done(__('Saved'));
    }
}
