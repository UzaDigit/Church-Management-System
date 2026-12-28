<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\FollowUp;
use App\Models\Notice;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;

/** The short journey of salvation (resources/js/safari.js). Only a question a member chooses to send comes here; the rest stays on the phone. */
class SafariController extends Controller
{
    /** Only what an administrator changed; the original words are in the app itself. */
    public function words()
    {
        $own = Setting::read('safari');

        return ['texts' => (object) ($own['texts'] ?? []), 'questions' => $own['questions'] ?? null];
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'texts' => 'present|array|max:100', 'texts.*' => 'array|size:2', 'texts.*.*' => 'required|string|max:1500',
            'questions' => 'nullable|array|max:40', 'questions.*.q' => 'required|array|size:2', 'questions.*.q.*' => 'required|string|max:200', 'questions.*.a' => 'required|array|size:2', 'questions.*.a.*' => 'required|string|max:1500',
            'questions.*.words' => 'present|array|max:40', 'questions.*.words.*' => 'string|max:60',
        ], ['required' => __('Write it in both languages.')]);
        abort_if(collect($data['texts'])->keys()->contains(fn ($k) => ! preg_match('/^(open\.[a-z_]{1,12}|meaning|thanks|stop[1-4]\.[a-z]{1,8}\d?)$/', (string) $k)), 422);
        Setting::updateOrCreate(['key' => 'safari'], ['value' => ['texts' => $data['texts'], 'questions' => $data['questions'] ?? null]]);
        AuditEntry::record('Changed the words of the short journey');

        return ['message' => __('Saved')];
    }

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
