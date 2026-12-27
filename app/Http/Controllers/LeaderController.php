<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Leader;
use App\Models\Setting;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** "Our leaders" on the public page. */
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

    public function store(Request $request) { return $this->write($request, new Leader(['place' => Leader::max('place') + 1])); }

    public function update(Request $request, Leader $leader) { return $this->write($request, $leader); }

    private function write(Request $request, Leader $leader)
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'role_sw' => 'required|string|max:120', 'role_en' => 'nullable|string|max:120', 'bio_sw' => 'nullable|string|max:900', 'bio_en' => 'nullable|string|max:900', 'shown' => 'boolean',
            'image' => 'nullable|string|max:900000', 'no_photo' => 'boolean']);
        $change = array_diff_key($data, ['image' => 1, 'no_photo' => 1]);
        $change['role_en'] = $change['role_en'] ?? $change['role_sw'];
        if (filled($data['image'] ?? null)) {
            $change['photo'] = Picture::jpeg($data['image']) ?? $this->refuse('image', __('This picture cannot be used. Choose another one.'));
            $change['photo_version'] = now()->getTimestampMs();
        } elseif ($data['no_photo'] ?? false) {
            $change += ['photo' => null, 'photo_version' => null];
        }
        $leader->fill($change)->save();
        AuditEntry::record('Changed the leaders on the public page', $leader->name);

        return $this->done(__('Saved'));
    }

    /** One place up. */
    public function up(Leader $leader)
    {
        $ids = Leader::orderBy('place')->orderBy('id')->pluck('id')->all();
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
        $leader->delete();
        AuditEntry::record('Changed the leaders on the public page', $leader->name);

        return $this->done(__('Removed'));
    }

    public function photo(Request $request, Leader $leader)
    {
        abort_unless($leader->photo && ($leader->shown || $request->user()?->role === 'admin'), 404);

        return response(base64_decode($leader->photo), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => ($leader->shown ? 'public' : 'private').', max-age=86400']);
    }
}
