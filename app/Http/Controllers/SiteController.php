<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Setting;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Contacts at the foot of the public page, and the terms and privacy policy. */
class SiteController extends Controller
{
    public const CONTACT = ['address' => 'Bamaga-Sinza, mkabala na Chuo cha Ustawi wa Jamii, Dar es Salaam', 'address_en' => 'Bamaga-Sinza, opposite the Institute of Social Work, Dar es Salaam', 'map' => null, 'hours' => null, 'hours_en' => null, 'phone' => null, 'whatsapp' => null, 'email' => null, 'lines' => [], 'facebook' => null, 'instagram' => null, 'youtube' => null];

    /** Texts the administrator may replace. 'salvation' is shown at the last step of registering, before the question. */
    public const TEXTS = ['terms', 'privacy', 'salvation'];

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
        $data = $request->validate(['address' => 'nullable|string|max:300', 'address_en' => 'nullable|string|max:300', 'map' => $link, 'hours' => 'nullable|string|max:160', 'hours_en' => 'nullable|string|max:160', 'phone' => 'nullable|string|max:30', 'whatsapp' => 'nullable|string|max:30', 'email' => 'nullable|email|max:190',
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
        AuditEntry::record(['terms' => 'Changed the terms', 'privacy' => 'Changed the privacy policy', 'salvation' => 'Changed the meaning of salvation'][$name]);

        return $this->done(__('Saved'));
    }

    private static function draft(string $name, string $lang): string { return trim(file_get_contents(resource_path("legal/$name.$lang.txt"))); }
}
