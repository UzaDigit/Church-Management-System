<?php

namespace App\Http\Controllers;

use App\Models\MediaSeries;
use App\Models\Resource;
use App\Models\StudyClass;
use Illuminate\Support\Str;

/**
 * Pages behind the links that people share. The app opens the public page at the right place (router.js); here WhatsApp and Facebook get the name and the
 * picture. Only what a visitor sees on the public page is given: never a file, a YouTube address or a meeting link.
 */
class ShareController extends Controller
{
    private const LIBRARY = ['title' => 'Maktaba ya KDTC', 'text' => 'Mafundisho ya kutazama, kusikiliza na kusoma, wakati wowote unaoupata.', 'picture' => '/share/library.jpg'];

    public function studyClass(int $class)
    {
        $c = StudyClass::with('weeks')->where('is_open', true)->find($class);

        return $this->page($c ? ['title' => $c->name, 'text' => $c->about ?: "Darasa la KDTC, masomo {$c->lessons}. Tazama masomo na ujiunge.", 'picture' => $c->cover()['picture']] : null);
    }

    public function library(?int $series = null)
    {
        $s = $series ? MediaSeries::whereHas('items')->find($series) : null;

        return $this->page($s ? ['title' => $s->title, 'text' => $s->description ?: 'Mfululizo wa mafundisho, Maktaba ya KDTC', 'picture' => $s->picture()] : self::LIBRARY);
    }

    public function item(int $item)
    {
        $r = Resource::where('for_class', false)->find($item);

        return $this->page($r ? ['title' => $this->name($r), 'text' => $r->description ?: self::LIBRARY['title'], 'picture' => $r->thumb || Resource::youtube($r->url) ? "/picha/kifaa/{$r->id}?v=".$r->updated_at->timestamp : null] : self::LIBRARY);
    }

    /** A name such as "AUD 20250814 WA0079" says nothing (titleOf in media.js). */
    private function name(Resource $r): string { return ! preg_match('/^(aud|vid|img|doc|ptt|rec|whatsapp \w+)[\s_-]*\d{4}/i', $r->title) ? $r->title : (Str::limit(strtok((string) $r->description, "\n") ?: '', 90) ?: 'Fundisho la KDTC'); }

    private function page(?array $share) { return view('app', $share ? ['share' => ['title' => $share['title'], 'text' => Str::limit(trim(preg_replace('/\s+/', ' ', $share['text'])), 160), 'picture' => url($share['picture'] ?? self::LIBRARY['picture'])]] : []); }
}
