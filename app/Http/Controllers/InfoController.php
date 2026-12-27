<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Leader;
use App\Models\Setting;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The "About KDTC" page: config/info.php, or the administrator's own words, and the founder's photo. */
class InfoController extends Controller
{
    /** The same names as CHOICES in resources/js/icons.js. */
    private const ICONS = ['book', 'people', 'school', 'media', 'heart', 'world', 'work', 'business', 'music', 'counsel', 'purpose', 'announce', 'idea', 'home'];

    private const LISTS = ['approach', 'work', 'training'];

    public function show()
    {
        $info = Setting::read('info', config('info'));
        $own = self::founderPhoto();

        // One upload is enough: without a photo here, the one under "Our leaders" is used.
        return ['info' => $info, 'own' => (bool) Setting::find('info'), 'photo' => $own ?? Leader::listed()->firstWhere('name', $info['founder']['name'])['photo'] ?? null, 'photo_own' => (bool) $own];
    }

    public static function founderPhoto(): ?string { return ($v = Setting::read('founder_photo')['v'] ?? null) ? "/photos/founder?v=$v" : null; }

    public function save(Request $request)
    {
        if ($request->boolean('restore')) {
            Setting::where('key', 'info')->delete();
        } else {
            $rules = ['founder' => 'required|array:name,title', 'founder.name' => 'required|string|max:120', 'founder.title' => 'required|array:sw,en', 'founder.title.*' => 'required|string|max:120'];
            foreach (['story' => 6000, 'mission' => 600, 'verse' => 400, 'belief' => 600, 'when' => 600] as $key => $max) {
                $rules += [$key => 'required|array:sw,en', "$key.sw" => "required|string|max:$max", "$key.en" => "required|string|max:$max"];
            }
            foreach (self::LISTS as $key) {
                $rules += [$key => 'present|array|max:20', "$key.*" => 'array:icon,name,text', "$key.*.icon" => ['nullable', Rule::in(self::ICONS)], "$key.*.name" => 'required|array:sw,en', "$key.*.name.*" => 'required|string|max:120', "$key.*.text" => 'required|array:sw,en', "$key.*.text.*" => 'required|string|max:600'];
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
            $picture = Picture::jpeg($data) ?? $this->refuse('image', __('This picture cannot be used. Choose another one.'));
            Setting::updateOrCreate(['key' => 'founder_photo'], ['value' => ['v' => now()->getTimestampMs(), 'data' => $picture]]);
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
