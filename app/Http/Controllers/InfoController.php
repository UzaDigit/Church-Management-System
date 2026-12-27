<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Setting;
use Illuminate\Http\Request;

/** The "About KDTC" page: config/info.php, or the administrator's own words, and the founder's photo. */
class InfoController extends Controller
{
    private const LISTS = ['approach', 'work', 'training'];

    public function show()
    {
        return ['info' => Setting::read('info') ?: config('info'), 'own' => (bool) Setting::find('info'), 'photo' => ($v = Setting::read('founder_photo')['v'] ?? null) ? "/photos/founder?v=$v" : null];
    }

    public function save(Request $request)
    {
        if ($request->boolean('restore')) {
            Setting::where('key', 'info')->delete();
        } else {
            $rules = ['founder' => 'required|array:name,title', 'founder.name' => 'required|string|max:120', 'founder.title' => 'required|array:sw,en', 'founder.title.*' => 'required|string|max:120'];
            foreach (['story' => 6000, 'mission' => 600, 'verse' => 400, 'belief' => 600] as $key => $max) {
                $rules += [$key => 'required|array:sw,en', "$key.sw" => "required|string|max:$max", "$key.en" => "required|string|max:$max"];
            }
            foreach (self::LISTS as $key) {
                $rules += [$key => 'present|array|max:20', "$key.*" => 'array:name,text,note', "$key.*.name" => 'required|array:sw,en', "$key.*.name.*" => 'required|string|max:120', "$key.*.text" => 'required|array:sw,en', "$key.*.text.*" => 'required|string|max:600', "$key.*.note" => 'nullable|array:sw,en', "$key.*.note.*" => 'nullable|string|max:160'];
            }
            Setting::updateOrCreate(['key' => 'info'], ['value' => $request->validate($rules)]);
        }
        AuditEntry::record('Changed the About KDTC page');

        return $this->done(__('Saved'));
    }

    /** A small JPEG cut by the browser (picture.js). An empty image removes it. */
    public function savePhoto(Request $request)
    {
        $data = $request->validate(['image' => 'nullable|string|max:900000'])['image'] ?? null;
        if (! $data) {
            Setting::where('key', 'founder_photo')->delete();
        } else {
            $bytes = str_starts_with($data, 'data:image/jpeg;base64,') ? base64_decode(substr($data, 23), true) : false;
            $size = $bytes ? @getimagesizefromstring($bytes) : false;
            if (! $size || $size[2] !== IMAGETYPE_JPEG || $size[0] > 1000 || $size[1] > 1000) {
                $this->refuse('image', __('This picture cannot be used. Choose another one.'));
            }
            Setting::updateOrCreate(['key' => 'founder_photo'], ['value' => ['v' => now()->getTimestampMs(), 'data' => base64_encode($bytes)]]);
        }
        AuditEntry::record('Changed the About KDTC page');

        return $this->done(__('Saved'));
    }

    public function photo()
    {
        $data = Setting::read('founder_photo')['data'] ?? null;
        abort_unless($data, 404);

        return response(base64_decode($data), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=86400']);
    }
}
