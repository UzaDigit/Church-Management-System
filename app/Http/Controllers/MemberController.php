<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\AuditEntry;
use App\Models\Leadership;
use App\Models\MemberDetail;
use App\Models\Notice;
use App\Models\StudyClass;
use App\Models\User;
use App\Services\Records;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Administrators, and categories allowed to manage ordinary members. Only an administrator gives a leadership position. */
class MemberController extends Controller
{
    private const RULES = [
        'department_id' => 'nullable|exists:departments,id', 'position' => 'required|in:member,assistant,leader',
        'centre_id' => 'nullable|exists:centres,id', 'email' => 'nullable|email|max:190',
        'role' => 'nullable|in:member,leader,treasurer,admin', 'leadership_id' => 'nullable|exists:leaderships,id', 'weeks_completed' => 'required|integer|min:0|max:10',
    ];

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'phone' => 'required|string|max:30', 'region' => 'nullable|string|max:60', 'church' => 'nullable|string|max:190'] + self::RULES);
        $data['phone'] = AuthController::uniquePhone($data['phone']);
        $temporary = self::temporaryPassword();
        $category = $this->category($request, $data, null);
        $user = User::make(collect($data)->except(['role', 'leadership_id'])->all() + ['password' => $temporary, 'must_change_password' => true, 'status' => 'active', 'joined_on' => now()->toDateString()]);
        $user->placeIn($category)->save();
        $user->setWeeks((int) $data['weeks_completed']);
        AuditEntry::record('Added member', $user->name);

        return $this->done(__('Member added'), ['temporary_password' => $temporary]);
    }

    public function update(Request $request, User $member)
    {
        abort_unless($request->user()->managesAccountOf($member), 403);
        $data = $request->validate(self::RULES);   // the status has its own door, with a reason
        $category = $this->category($request, $data, $member);
        if ($request->user()->isAdmin() && $member->is($request->user()) && $category?->key !== 'admin') {
            $this->refuse('role', __('You cannot remove your own administrator access.'));
        }
        abort_if(in_array($member->status, ['pending', 'declined'], true), 409, __('Approve this member first.'));

        $weeks = (int) $data['weeks_completed'];
        $before = $member->leadership()?->id;
        unset($data['weeks_completed'], $data['role'], $data['leadership_id']);
        $member->placeIn($category)->fill($data);
        $member->setWeeks($weeks);
        LeadershipController::tell($member, $category, $before);
        AuditEntry::record('Updated member', $member->name);

        return $this->done(__('Saved'));
    }

    /** Suspended for a time, deactivated because they left, or active again. */
    public function status(Request $request, User $member, Records $records)
    {
        abort_unless($request->user()->managesAccountOf($member), 403);
        $data = $request->validate(['status' => 'required|in:active,suspended,inactive', 'reason' => 'nullable|required_unless:status,active|string|max:300'], ['reason.required_unless' => __('Write the reason.')]);
        abort_if(in_array($member->status, ['pending', 'declined'], true), 409, __('Approve this member first.'));
        abort_if($member->status === $data['status'], 409, __('Already handled.'));
        $on = $data['status'] === 'active';
        $on || $records->guardUser($member);
        $reason = $on ? null : $data['reason'];
        $member->forceFill(['status' => $data['status'], 'status_reason' => $reason, 'status_on' => now()->toDateString()])->save();
        AuditEntry::record(['active' => 'Activated member', 'suspended' => 'Suspended member', 'inactive' => 'Deactivated member'][$data['status']], $member->name, $reason ? ['reason' => $reason] : null);
        if ($on) {
            Notice::send($member->id, 'Your account is active again. Welcome back.', 'Akaunti yako imewashwa tena. Karibu tena.', 'home', 'member_approved');
        } else {
            AuthController::endSessions($member);
        }

        return $this->done($on ? __('It works again') : ($data['status'] === 'inactive' ? __('Deactivated') : __('Suspended')));
    }

    /** To the bin of "All records", for thirty days. Administrators only. */
    public function destroy(Request $request, User $member, Records $records)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $reason = $request->validate(['reason' => 'required|string|max:300'], ['reason.required' => __('Write the reason.')])['reason'];
        AuthController::endSessions($member);
        $records->delete('users', $member, $reason);

        return $this->done(__('Deleted. You can put it back from the bin within 30 days.'));
    }

    /** Everyone's answers, for the details, the filters and the figures on the members page. */
    public function details()
    {
        return ['details' => (object) MemberDetail::get()->mapWithKeys(fn (MemberDetail $d) => [$d->user_id => $d->present()])->all()];
    }

    /** For a member who told them in person or on paper. */
    public function saveDetails(Request $request, User $member)
    {
        abort_unless($request->user()->managesAccountOf($member), 403);
        $data = $request->validate(['region' => 'nullable|string|max:60', 'district' => 'nullable|string|max:120', 'ward' => 'nullable|string|max:120', 'street' => 'nullable|string|max:120'] + MemberDetail::rules(false));
        MemberDetail::keep($member->id, $data);
        if (filled($data['region'] ?? null)) {
            $member->update(['region' => $data['region']]);
        }
        AuditEntry::record('Updated member', $member->name);

        return $this->done(__('Saved'));
    }

    public function approve(User $member)
    {
        abort_unless(in_array($member->status, ['pending', 'declined'], true), 409, __('Already handled.'));
        $member->update(['status' => 'active', 'declined_reason' => null, 'joined_on' => now()->toDateString()]);
        AuditEntry::record('Approved member', $member->name);
        Notice::send($member->id, 'Welcome to KDTC. Your membership is active.', 'Karibu KDTC. Uanachama wako umeidhinishwa.', 'home', 'member_approved');

        // The class they asked for on the public page.
        $class = $member->wants_class_id ? StudyClass::where('is_open', true)->where('enrolling', true)->find($member->wants_class_id) : null;
        if ($class) {
            $class->students()->syncWithoutDetaching([$member->id]);
            Notice::send($member->id, 'You joined the class: '.$class->english(), 'Umeongezwa kwenye darasa: '.$class->name, 'classes', 'class_joined');
        } elseif ($member->wants_class_id) {
            Notice::send($member->id, 'The class you asked for is no longer taking students. See the other classes.', 'Darasa uliloomba halipokei wanafunzi tena. Angalia madarasa mengine.', 'classes', 'class_joined');
        }
        // The programme they signed up for there. A weekly session that has passed gives its next day.
        $event = $member->wants_activity_id ? Activity::find($member->wants_activity_id) : null;
        if ($event?->weekly_session_id && $event->starts_on < now()->toDateString()) {
            $event = Activity::where('weekly_session_id', $event->weekly_session_id)->where('cancelled', false)->where('starts_on', '>=', now()->toDateString())->orderBy('starts_on')->first();
        }
        if ($event && Activity::upcoming()->whereKey($event->id)->exists()) {
            $event->people()->syncWithoutDetaching([$member->id => ['going' => true]]);
            Notice::send($member->id, 'You are signed up for: '.$event->title_en, 'Umesajiliwa kwenye: '.$event->title_sw, 'activities', 'class_joined');
        }
        $member->update(['wants_class_id' => null, 'wants_activity_id' => null]);

        return $this->done(__(':name is now a member', ['name' => $member->name]));
    }

    /** The person sees the reason when they open the app, and may ask again. "All records" deletes them for good. */
    public function decline(Request $request, User $member)
    {
        $why = $request->validate(['reason' => 'required|string|max:300'])['reason'];
        abort_unless($member->status === 'pending', 409, __('Already handled.'));
        $member->update(['status' => 'declined', 'declined_reason' => $why]);
        AuditEntry::record('Declined membership', $member->name);
        Notice::send($member->id, "Your request to join KDTC was not accepted: $why", "Ombi lako la kujiunga na KDTC halikukubaliwa: $why", 'home', 'member_approved');

        return $this->done(__('Declined'));
    }

    public function resetPassword(Request $request, User $member)
    {
        abort_unless($request->user()->managesAccountOf($member), 403);
        abort_if($member->is($request->user()), 409, __('Change your own password in My profile.'));
        $temporary = self::temporaryPassword();
        $member->update(['password' => $temporary, 'must_change_password' => true]);
        AuthController::endSessions($member);
        AuditEntry::record('Reset password for', $member->name);
        Notice::send($member->id, 'Your password was reset by an administrator, who will give you a temporary one.', 'Msimamizi amebadili nenosiri lako, atakupa la muda.', 'profile', 'password');

        return $this->done('', ['temporary_password' => $temporary]);
    }

    /** The category asked for. Someone who is not an administrator cannot change it. */
    private function category(Request $request, array $data, ?User $member): ?Leadership
    {
        if (! $request->user()->isAdmin()) {
            return $member?->leadership();
        }
        if ($request->has('leadership_id')) {
            return Leadership::list()->firstWhere('id', (int) $data['leadership_id']);
        }

        return isset($data['role']) ? Leadership::list()->firstWhere('key', $data['role']) : $member?->leadership();
    }

    private static function temporaryPassword(): string
    {
        return Str::upper(Str::random(4)).'-'.random_int(1000, 9999).'-'.Str::upper(Str::random(4));
    }
}
