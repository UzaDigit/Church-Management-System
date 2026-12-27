<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Leader;
use App\Models\Notice;
use App\Models\Setting;
use App\Models\User;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** "Our leader" and "Our management" on the public page. */
class LeaderController extends Controller
{
    /** The founder without a photo here is shown with the one from the About page. */
    public function index()
    {
        $founder = InfoController::founderPhoto();
        $name = Setting::read('info', config('info'))['founder']['name'];

        return ['leaders' => Leader::listed()->map(fn ($l) => $l['photo'] || $l['name'] !== $name ? $l : ['photo' => $founder] + $l)];
    }

    public function all() { return ['leaders' => Leader::listed(true)]; }

    public function store(Request $request) { return $this->write($request, new Leader(['place' => Leader::max('place') + 1, 'agreed' => true])); }

    public function update(Request $request, Leader $leader) { return $this->write($request, $leader); }

    private function write(Request $request, Leader $leader)
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'role_sw' => 'required|string|max:120', 'role_en' => 'nullable|string|max:120', 'bio_sw' => 'nullable|string|max:900', 'bio_en' => 'nullable|string|max:900', 'shown' => 'boolean', 'team' => ['sometimes', Rule::in(Leader::TEAMS)],
            'image' => 'nullable|string|max:900000', 'no_photo' => 'boolean']);
        $change = array_diff_key($data, ['image' => 1, 'no_photo' => 1]);
        $change['role_en'] = $change['role_en'] ?? $change['role_sw'];
        if ($change['shown'] ?? false) {
            $change['agreed'] = true;             // the administrator confirms that the leader said yes
        } elseif (! $leader->agreed) {
            unset($change['shown']);              // still waiting for the leader; do not hide it for later
        }
        $change = $this->picture($data) + $change;
        $leader->fill($change)->save();
        AuditEntry::record('Changed the leaders on the public page', $leader->name);

        return $this->done(__('Saved'));
    }

    /** The leader's own row, for the profile page. */
    public function mine(Request $request)
    {
        abort_if($request->user()->role === 'member', 403);
        $row = Leader::of($request->user());

        return ['leader' => $row->card() + $row->only(['shown', 'agreed'])];
    }

    /** The leader changes everything except the role, which follows the appointment. */
    public function saveMine(Request $request)
    {
        abort_if($request->user()->role === 'member', 403);
        $data = $request->validate(['name' => 'required|string|max:120', 'bio_sw' => 'nullable|string|max:900', 'bio_en' => 'nullable|string|max:900', 'agreed' => 'required|boolean', 'image' => 'nullable|string|max:900000', 'no_photo' => 'boolean']);
        $row = Leader::of($request->user());
        $row->fill($this->picture($data) + array_diff_key($data, ['image' => 1, 'no_photo' => 1]))->save();
        if ($row->agreed && $row->shown && $row->wasChanged(['name', 'bio_sw', 'bio_en', 'photo_version', 'agreed'])) {
            Notice::send(array_diff(User::office(null), [$request->user()->id]), "A leader changed their public profile: {$row->name}", "Kiongozi amebadili wasifu wake wa umma: {$row->name}", 'site', 'leader_page');
        }

        return $this->done(__('Saved'));
    }

    public function remind(Leader $leader)
    {
        abort_unless($leader->user_id, 404);
        Notice::send($leader->user_id, 'Fill in your public profile: photo, short biography and your agreement', 'Jaza wasifu wako wa umma: picha, maelezo mafupi na ridhaa yako', 'profile', 'leader_page');

        return $this->done(__('Reminder sent'));
    }

    private function picture(array $data): array
    {
        $change = [];
        if (filled($data['image'] ?? null)) {
            $change['photo'] = Picture::jpeg($data['image']) ?? $this->refuse('image', __('This picture cannot be used. Choose another one.'));
            $change['photo_version'] = now()->getTimestampMs();
        } elseif ($data['no_photo'] ?? false) {
            $change = ['photo' => null, 'photo_version' => null];
        }

        return $change;
    }

    /** One place up. */
    public function up(Leader $leader)
    {
        $ids = Leader::where('team', $leader->team)->where('is_head', false)->orderBy('place')->orderBy('id')->pluck('id')->all();
        $at = array_search($leader->id, $ids);
        if ($at > 0) {
            [$ids[$at - 1], $ids[$at]] = [$ids[$at], $ids[$at - 1]];
            DB::transaction(function () use ($ids) {
                foreach ($ids as $n => $id) {
                    Leader::whereKey($id)->update(['place' => $n + 1]);
                }
            });
        }

        return $this->done(__('Saved'));
    }

    public function destroy(Leader $leader)
    {
        abort_if($leader->is_head, 403);     // the founder; can be hidden
        $leader->delete();
        AuditEntry::record('Changed the leaders on the public page', $leader->name);

        return $this->done(__('Removed'));
    }

    public function photo(Request $request, Leader $leader)
    {
        $public = Leader::public()->whereKey($leader->id)->exists();
        abort_unless($leader->photo && ($public || $request->user()?->isAdmin() || ($leader->user_id && $leader->user_id === $request->user()?->id)), 404);

        return response(base64_decode($leader->photo), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => ($public ? 'public' : 'private').', max-age=86400']);
    }
}
