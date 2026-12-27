<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Setting;
use App\Support\About;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Contacts at the foot of the public page, and the terms and privacy policy. */
class SiteController extends Controller
{
    public const CONTACT = ['address' => 'Bamaga-Sinza, mkabala na Chuo cha Ustawi wa Jamii, Dar es Salaam', 'address_en' => 'Bamaga-Sinza, opposite the Institute of Social Work, Dar es Salaam', 'map' => null, 'week' => [null, null, null, null, null, null, null], 'phone' => null, 'whatsapp' => null, 'email' => null, 'lines' => [], 'facebook' => null, 'instagram' => null, 'youtube' => null];

    /** Texts the administrator may replace. 'salvation' is shown at the last step of registering, before the question. */
    public const TEXTS = ['terms', 'privacy', 'salvation', 'prayer'];

    /** The day the texts in resources/legal were written. */
    private const DRAFTED = '2026-12-27';

    /** What a support number is for. 'other' has its own words. */
    public const TOPICS = ['join', 'password', 'giving', 'classes', 'prayer', 'partners', 'other'];

    public static function contact(): array { return array_intersect_key(Setting::read('contact', self::CONTACT), self::CONTACT); }

    /** Public: the administrator's text, or the one that came with the system. */
    public function legal(string $name)
    {
        $saved = Setting::read('legal')[$name] ?? [];

        return ['sw' => $saved['sw'] ?? self::draft($name, 'sw'), 'en' => $saved['en'] ?? self::draft($name, 'en'), 'on' => $saved['on'] ?? self::DRAFTED];
    }

    public function show()
    {
        return ['contact' => self::contact(), 'legal' => collect(self::TEXTS)->mapWithKeys(fn ($n) => [$n => $this->legal($n) + ['own' => isset(Setting::read('legal')[$n])]])];
    }

    public function saveContact(Request $request)
    {
        $link = 'nullable|url:http,https|max:300';
        $data = $request->validate(['address' => 'nullable|string|max:300', 'address_en' => 'nullable|string|max:300', 'map' => $link, 'week' => 'array|size:7', 'week.*' => 'nullable|array|size:2', 'week.*.0' => 'required_with:week.*|date_format:H:i', 'week.*.1' => 'required_with:week.*|date_format:H:i|after:week.*.0', 'phone' => 'nullable|string|max:30', 'whatsapp' => 'nullable|string|max:30', 'email' => 'nullable|email|max:190',
            'lines' => 'present|array|max:15', 'lines.*' => 'array:topic,label,name,phone,call,whatsapp', 'lines.*.topic' => ['required', Rule::in(self::TOPICS)], 'lines.*.label' => 'nullable|required_if:lines.*.topic,other|string|max:80', 'lines.*.name' => 'nullable|string|max:120', 'lines.*.phone' => 'required|string|max:30', 'lines.*.call' => 'required|boolean', 'lines.*.whatsapp' => 'required|boolean',
            'facebook' => $link, 'instagram' => $link, 'youtube' => $link]);
        foreach ($data['lines'] as $i => $line) {
            $data['lines'][$i]['phone'] = Phone::normalize($line['phone']);
            Phone::valid($data['lines'][$i]['phone']) || $this->refuse("lines.$i.phone", __('Check the phone number.'));
            $line['call'] || $line['whatsapp'] || $this->refuse("lines.$i.phone", __('Choose calls, WhatsApp or both.'));
        }
        foreach (['phone', 'whatsapp'] as $field) {
            if (filled($data[$field] ?? null)) {
                $data[$field] = Phone::normalize($data[$field]);
                Phone::valid($data[$field]) || $this->refuse($field, __('Check the phone number.'));
            }
        }
        Setting::updateOrCreate(['key' => 'contact'], ['value' => $data]);
        AuditEntry::record('Changed public contacts');

        return $this->done(__('Saved'));
    }

    /** Words of the public page: config/front.php with the administrator's changes. */
    public static function front(): array { return array_replace_recursive(config('front'), Setting::read('front')); }

    public function saveFront(Request $request)
    {
        if ($request->boolean('restore')) {
            Setting::where('key', 'front')->delete();
        } else {
            $data = $request->validate(['title' => 'required|array:sw,en', 'title.*' => 'required|string|max:120', 'intro' => 'required|array:sw,en', 'intro.*' => 'required|string|max:900', 'about' => 'required|array:sw,en', 'about.*' => 'required|string|max:1500', 'gains' => 'required|array:sw,en', 'gains.*' => 'required|string|max:1500', 'gains_org' => 'required|array:sw,en', 'gains_org.*' => 'required|string|max:1500', 'services' => 'required|array:'.implode(',', array_keys(config('front.services'))),
                'services.*' => 'array:name,text,off', 'services.*.name' => 'required|array:sw,en', 'services.*.name.*' => 'required|string|max:80', 'services.*.text' => 'required|array:sw,en', 'services.*.text.*' => 'required|string|max:200', 'services.*.off' => 'boolean']);
            Setting::updateOrCreate(['key' => 'front'], ['value' => $data]);
        }
        AuditEntry::record('Changed the words of the public page');

        return $this->done(__('Saved'));
    }

    /** The questions asked when registering. New answers get their own key; old keys never change, because members' answers hold them. */
    public function saveAbout(Request $request)
    {
        if ($request->boolean('restore')) {
            About::save(null);
        } else {
            $data = $request->validate(['questions' => 'required|array:'.implode(',', array_keys(config('about'))), 'questions.*.sw' => 'required|string|max:120', 'questions.*.en' => 'required|string|max:120', 'questions.*.ask' => 'required|in:need,free,off',
                'questions.*.options' => 'array|max:25', 'questions.*.options.*.key' => 'nullable|string|max:20|regex:/^[\w+-]+$/', 'questions.*.options.*.sw' => 'required|string|max:80', 'questions.*.options.*.en' => 'required|string|max:80', 'questions.*.options.*.off' => 'boolean'])['questions'];
            $now = About::questions();
            $changes = [];
            foreach ($data as $key => $q) {
                $changes[$key] = ['sw' => $q['sw'], 'en' => $q['en'], 'ask' => $q['ask']];
                if (isset($now[$key]['options'])) {
                    $options = [];
                    foreach ($q['options'] ?? [] as $o) {
                        $id = isset($o['key'], $now[$key]['options'][$o['key']]) ? $o['key'] : 'x'.Str::lower(Str::random(8));
                        $options[$id] = ['sw' => $o['sw'], 'en' => $o['en'], 'off' => $o['off'] ?? false];
                    }
                    if (! array_filter($options, fn ($o) => ! $o['off'])) {
                        $this->refuse("questions.$key.options", __('Leave at least one answer.'));
                    }
                    $changes[$key]['options'] = $options;
                }
            }
            About::save($changes);
        }
        AuditEntry::record('Changed the registration questions');

        return $this->done(__('Saved'));
    }

    /** Empty text in both languages brings back the text that came with the system. */
    public function saveLegal(Request $request, string $name)
    {
        $data = $request->validate(['sw' => 'nullable|required_with:en|string|max:40000', 'en' => 'nullable|required_with:sw|string|max:40000']);
        $all = Setting::read('legal');
        unset($all[$name]);
        if (filled($data['sw'] ?? null)) {
            $all[$name] = ['sw' => trim($data['sw']), 'en' => trim($data['en']), 'on' => now()->toDateString()];
        }
        Setting::updateOrCreate(['key' => 'legal'], ['value' => $all]);
        AuditEntry::record(['terms' => 'Changed the terms', 'privacy' => 'Changed the privacy policy', 'salvation' => 'Changed the meaning of salvation', 'prayer' => 'Changed the prayer of salvation'][$name]);

        return $this->done(__('Saved'));
    }

    private static function draft(string $name, string $lang): string { return trim(file_get_contents(resource_path("legal/$name.$lang.txt"))); }
}
