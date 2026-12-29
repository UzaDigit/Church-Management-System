<?php

namespace App\Http\Controllers;

use App\Support\Operating;
use App\Services\ClassClock;
use App\Models\ClassWeek;
use App\Models\Lesson;
use App\Models\MediaSeries;
use App\Models\Resource;
use App\Models\StudyClass;
use App\Support\Picture;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * What a visitor sees of the classes and the library: names and pictures. Addresses and files are never sent here, and what is
 * inside a class is not even named. Only the notes of an open lesson can be read by everyone.
 */
class PublicClassController extends Controller
{
    private const COLUMNS = ['resources.id', 'title', 'description', 'kind', 'url', 'series_id', 'part', 'resources.updated_at', 'resources.created_at'];

    public function index(Request $request, ClassClock $clock)
    {
        // A shared teaching or series is always in the answer, however old it is.
        $item = (int) $request->query('item');
        $series = (int) $request->query('series') ?: (int) ($item ? Resource::where('for_class', false)->whereKey($item)->value('series_id') : 0);
        $clock->tick();
        $lessons = Lesson::get()->keyBy('week');
        $classes = StudyClass::with(['teacher:id,name', 'weeks.teacher:id,name'])->withCount('students')->where('is_open', true)->orderByRaw('case when starts_on >= ? then 1 else 0 end', [StudyClass::LATER])->orderByDesc('starts_on')->orderBy('id')->get();
        // The last classes that came to their end; one that never began is not shown.
        $finished = StudyClass::with('teacher:id,name')->withCount('students')->where('is_open', false)->whereHas('weeks', fn ($q) => $q->whereNotNull('activated_at')->orWhereNotNull('ended_at'))->orderByDesc('starts_on')->limit(3)->get();

        return [
            'now' => now()->timestamp, 'needed' => Operating::get('graduate_weeks'),
            'classes' => $classes->map(fn (StudyClass $c) => $c->only(['id', 'name', 'name_en', 'centre_id', 'starts_on', 'enrolling', 'kind', 'about', 'about_en']) + $c->cover() + ['needed' => $c->needed(), 'length' => $c->length(), 'every' => $c->every, 'teacher' => $c->teacher?->name, 'count' => $c->students_count,
                'last_on' => $c->weeks->max('held_on'), 'weeks' => $c->weeks->map(fn (ClassWeek $w) => ['week' => $w->week] + $w->setRelation('studyClass', $c)->words($lessons) + $w->pictures() + [
                    'held_on' => $w->held_on, 'start_time' => $w->start_time ?? $c->start_time, 'at' => $w->startsAt()->timestamp, 'until' => $w->endsAt()->timestamp, 'teacher' => $w->teacher?->name ?? $c->teacher?->name, 'active' => $w->isActive(), 'ended' => $w->hasEnded()]
                    + ($w->isActive() ? ['has_notes' => $w->hasNotes(), 'read' => $w->readable() ? ['id' => $w->id, 'first' => $this->start($w->notes ?? $w->notes_en), 'first_en' => $this->start($w->notes_en ?? $w->notes)] : null] : []))]),
            'finished' => $finished->map(fn (StudyClass $c) => $c->only(['id', 'name', 'name_en', 'centre_id', 'starts_on']) + ['teacher' => $c->teacher?->name, 'count' => $c->students_count]),
            'series' => MediaSeries::select(['id', 'title', 'description', 'updated_at'])->selectRaw('thumb is not null as has_thumb, thumb_en is not null as has_thumb_en')->with(['items' => fn ($q) => $q->select(self::COLUMNS)->selectRaw('thumb is not null as has_thumb, thumb_en is not null as has_thumb_en')])->whereHas('items')->orderByRaw('case when id = ? then 0 else 1 end', [$series])->latest('updated_at')->limit(12)->get()
                ->map(fn (MediaSeries $s) => $s->only(['id', 'title', 'description']) + ['items' => $items = $s->items->map(fn ($r) => $this->item($r) + ['part' => $r->part]), 'parts' => $s->items->unique('part')->count(), 'picture' => $s->picture() ?? $items->pluck('picture')->filter()->first(), 'picture_en' => $s->picture() ? $s->pictureEn() : $items->firstWhere('picture')['picture_en'] ?? null]),
            'library' => Resource::where('for_class', false)->whereNull('series_id')->select(self::COLUMNS)->selectRaw('thumb is not null as has_thumb, thumb_en is not null as has_thumb_en')->orderByRaw('case when id = ? then 0 else 1 end', [$item])->latest('id')->limit(12)->get()->map(fn ($r) => $this->item($r)),
        ];
    }

    /** The notes of one open lesson, for anyone. Its materials and meeting links are for members, so they are not even mentioned. */
    public function lesson(ClassWeek $week)
    {
        abort_unless($week->readable(), 404);
        $c = $week->studyClass;
        $lessons = Lesson::get()->keyBy('week');
        $next = $c->weeks()->where('week', $week->week + 1)->first()?->setRelation('studyClass', $c);

        return ['lesson' => $week->only(['id', 'week', 'notes', 'notes_en', 'held_on']) + $week->words($lessons) + $week->pictures() + ['teacher' => $week->teacher?->name ?? $c->teacher?->name, 'needed' => $c->needed(),
            'class' => $c->only(['id', 'name', 'name_en', 'kind', 'enrolling', 'lessons']),
            'next' => $next ? $next->only(['id', 'week', 'held_on']) + $next->words($lessons) + $next->pictures() + ['open' => $next->readable()] : null]];
    }

    /** The page itself, with a name and a picture for WhatsApp and Facebook. */
    public function lessonPage(ClassWeek $week)
    {
        $words = $week->readable() ? $week->words(Lesson::get()->keyBy('week')) : null;

        return view('app', $words ? ['share' => ['title' => $words['title_sw'].' | '.$week->studyClass->name, 'text' => $this->start($week->notes ?? $week->notes_en, 180), 'picture' => ($p = $week->pictures()['picture']) ? url($p) : null]] : []);
    }

    /** The first words of the notes, without the marks for headings and lists. */
    private function start(?string $notes, int $length = 320): string { return mb_strimwidth(trim(preg_replace('/\s+/', ' ', preg_replace('/^\s*(## |- )/m', '', (string) $notes))), 0, $length, '…'); }

    private function item(Resource $r): array
    {
        return $r->only(['id', 'title', 'description', 'kind']) + ['date' => $r->created_at->toDateString(), 'picture' => $r->has_thumb || Resource::youtube($r->url) ? "/picha/kifaa/{$r->id}?v=".$r->updated_at->timestamp : null, 'picture_en' => $r->has_thumb_en ? "/picha/kifaa/{$r->id}?l=en&v=".$r->updated_at->timestamp : null];
    }

    public function weekPicture(ClassWeek $week)
    {
        $data = DB::table('week_pictures')->where('class_week_id', $week->id)->value('data');
        abort_unless($data, 404);

        return $this->jpeg($data);
    }

    /** The picture of a library item. A YouTube picture is fetched once and kept, because its address would give the video away. */
    public function itemPicture(Request $request, Resource $resource)
    {
        abort_if($resource->for_class, 404);
        if (! $resource->thumb && $id = Resource::youtube($resource->url)) {
            try {
                $picture = Picture::check(Http::timeout(6)->get("https://i.ytimg.com/vi/$id/hqdefault.jpg")->body());
            } catch (ConnectionException) {
                $picture = null;
            }
            $picture && Resource::withoutTimestamps(fn () => $resource->update(['thumb' => $picture]));
        }
        abort_unless($resource->thumb, 404);

        return $this->jpeg($request->query('l') === 'en' && $resource->thumb_en ? $resource->thumb_en : $resource->thumb);
    }

    private function jpeg(string $data)
    {
        return response(base64_decode($data), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=86400']);
    }
}
