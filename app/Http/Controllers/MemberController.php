<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Administrators only (see routes/web.php). */
class MemberController extends Controller
{
    private const RULES = [
        'department_id' => 'nullable|exists:departments,id', 'position' => 'required|in:member,assistant,leader',
        'role' => 'required|in:member,leader,treasurer,admin', 'weeks_completed' => 'required|integer|min:0|max:10',
    ];

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'phone' => 'required|string|max:30', 'region' => 'nullable|string|max:60', 'church' => 'nullable|string|max:190'] + self::RULES);
        $data['phone'] = AuthController::uniquePhone($data['phone']);
        $temporary = self::temporaryPassword();
        $user = User::create($data + ['password' => $temporary, 'must_change_password' => true, 'status' => 'active', 'joined_on' => now()->toDateString()]);
        AuditEntry::record('Added member', $user->name);

        return $this->done(__('Member added'), ['temporary_password' => $temporary]);
    }

    public function update(Request $request, User $member)
    {
        $data = $request->validate(self::RULES + ['status' => 'required|in:active,suspended']);
        if ($member->is($request->user()) && ($data['role'] !== 'admin' || $data['status'] !== 'active')) {
            $this->refuse('role', __('You cannot remove your own administrator access.'));
        }
        abort_if($member->status === 'pending', 409, __('Approve this member first.'));

        $member->update($data);
        if ($data['status'] === 'suspended') {
            AuthController::endSessions($member);
        }
        AuditEntry::record('Updated member', $member->name);

        return $this->done(__('Saved'));
    }

    public function approve(User $member)
    {
        abort_unless($member->status === 'pending', 409, __('Already handled.'));
        $member->update(['status' => 'active', 'joined_on' => now()->toDateString()]);
        AuditEntry::record('Approved member', $member->name);

        return $this->done(__(':name is now a member', ['name' => $member->name]));
    }

    public function decline(User $member)
    {
        abort_unless($member->status === 'pending', 409, __('Already handled.'));
        AuditEntry::record('Declined membership', $member->name);
        $member->delete();

        return $this->done(__('Request removed'));
    }

    public function resetPassword(Request $request, User $member)
    {
        abort_if($member->is($request->user()), 409, __('Change your own password in My profile.'));
        $temporary = self::temporaryPassword();
        $member->update(['password' => $temporary, 'must_change_password' => true]);
        AuthController::endSessions($member);
        AuditEntry::record('Reset password for', $member->name);

        return $this->done('', ['temporary_password' => $temporary]);
    }

    private static function temporaryPassword(): string
    {
        return Str::upper(Str::random(4)).'-'.random_int(1000, 9999).'-'.Str::upper(Str::random(4));
    }
}
