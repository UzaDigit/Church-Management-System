<?php

namespace App\Http\Controllers;

use App\Models\FollowUp;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Http\Request;

/** The short journey of salvation (resources/js/safari.js). Only a question a member chooses to send comes here; the rest stays on the phone. */
class SafariController extends Controller
{
    public function question(Request $request)
    {
        $data = $request->validate(['question' => 'required|string|min:3|max:500', 'stop' => 'nullable|integer|between:1,4']);
        $user = $request->user();
        $text = 'Safari Fupi: '.$data['question'];
        $open = FollowUp::where('user_id', $user->id)->where('reason', 'salvation')->whereNull('done_on')->latest('id')->first();
        if ($open) {
            $open->update(['note' => mb_substr(trim($open->note."\n".$text), -1000)]);
        } else {
            FollowUp::create(['user_id' => $user->id, 'reason' => 'salvation', 'note' => $text, 'created_by' => $user->id]);
        }
        // The question itself is only on the page of member care, not in the notice or its email.
        $team = User::active()->with('department')->get()->filter(fn (User $u) => $u->managesCare() || $u->id === $open?->assigned_to)->pluck('id');
        Notice::send($team, "{$user->name} has a question about salvation. Open it to read.", "{$user->name} ana swali kuhusu wokovu. Fungua kulisoma.", 'care', 'salvation');

        return $this->done();
    }
}
