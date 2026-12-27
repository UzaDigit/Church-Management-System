<?php

namespace App\Http\Controllers;

use App\Services\ClassClock;
use App\Models\ClassWeek;
use App\Models\Lesson;
use App\Models\MediaSeries;
use App\Models\Resource;
use App\Models\StudyClass;
use App\Support\Picture;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * What a visitor sees of the classes and the library: names and pictures. Addresses, files and notes are never sent here,
 * only that they exist, so watching, listening and reading begin with membership.
 */
class PublicClassController extends Controller
{
    private const COLUMNS = ['resources.id', 'title', 'description', 'kind', 'url', 'series_id', 'part', 'resources.updated_at', 'resources.created_at'];

    public function index(ClassClock $clock)
    {
        $clock->tick();
        $lessons = Lesson::get()->keyBy('week');
        $classes = StudyClass::with(['teacher:id,name', 'weeks.teacher:id,name', 'weeks.resources' => fn ($q) => $q->select(self::COLUMNS)->selectRaw('thumb is not null as has_thumb')])->withCount('students')->where('is_open', true)->orderByDesc('starts_on')->get();
        // The last classes that came to their end; one that never began is not shown.
        $finished = StudyClass::with('teacher:id,name')->withCount('students')->where('is_open', false)->whereHas('weeks', fn ($q) => $q->whereNotNull('activated_at')->orWhereNotNull('ended_at'))->orderByDesc('starts_on')->limit(3)->get();

        return [
            'now' => now()->timestamp, 'needed' => config('kdtc.graduate_weeks'),
            'classes' => $classes->map(fn (StudyClass $c) => $c->only(['id', 'name', 'centre_id', 'starts_on', 'enrolling']) + ['teacher' => $c->teacher?->name, 'count' => $c->students_count,
                'last_on' => $c->weeks->max('held_on'), 'weeks' => $c->weeks->map(fn (ClassWeek $w) => ['week' => $w->week, 'title_sw' => $w->title ?? $lessons[$w->week]?->title_sw, 'title_en' => $w->title ?? $lessons[$w->week]?->title_en, 'verse' => $w->verse ?? $lessons[$w->week]?->verse,
                    'held_on' => $w->held_on, 'start_time' => $w->start_time ?? $c->start_time, 'at' => $w->setRelation('studyClass', $c)->startsAt()->timestamp, 'until' => $w->endsAt()->timestamp, 'teacher' => $w->teacher?->name ?? $c->teacher?->name, 'active' => $w->isActive(), 'ended' => $w->hasEnded(), 'picture' => $w->picture()]
                    + ($w->isActive() ? ['has_notes' => filled($w->notes), 'materials' => $w->resources->map(fn ($r) => $this->item($r))] : []))]),
            'finished' => $finished->map(fn (StudyClass $c) => $c->only(['id', 'name', 'centre_id', 'starts_on']) + ['teacher' => $c->teacher?->name, 'count' => $c->students_count]),
            'series' => MediaSeries::select(['id', 'title', 'description', 'updated_at'])->selectRaw('thumb is not null as has_thumb')->with(['items' => fn ($q) => $q->select(self::COLUMNS)->selectRaw('thumb is not null as has_thumb')])->whereHas('items')->latest('updated_at')->limit(12)->get()
                ->map(fn (MediaSeries $s) => $s->only(['id', 'title', 'description']) + ['items' => $items = $s->items->map(fn ($r) => $this->item($r) + ['part' => $r->part]), 'parts' => $s->items->unique('part')->count(), 'picture' => $s->picture() ?? $items->pluck('picture')->filter()->first()]),
            'library' => Resource::where('for_class', false)->whereNull('series_id')->select(self::COLUMNS)->selectRaw('thumb is not null as has_thumb')->latest('id')->limit(12)->get()->map(fn ($r) => $this->item($r)),
        ];
    }

    private function item(Resource $r): array
    {
        return $r->only(['id', 'title', 'description', 'kind']) + ['date' => $r->created_at->toDateString(), 'picture' => $r->has_thumb || Resource::youtube($r->url) ? "/picha/kifaa/{$r->id}?v=".$r->updated_at->timestamp : null];
    }

    public function weekPicture(ClassWeek $week)
    {
        $data = DB::table('week_pictures')->where('class_week_id', $week->id)->value('data');
        abort_unless($data, 404);

        return $this->jpeg($data);
    }

    /** The picture of a library item, or of a material in a week that is open. A YouTube picture is fetched once and kept, because its address would give the video away. */
    public function itemPicture(Resource $resource)
    {
        abort_unless(! $resource->for_class || $resource->classWeeks()->whereNotNull('activated_at')->exists(), 404);
        if (! $resource->thumb && $id = Resource::youtube($resource->url)) {
            try {
                $picture = Picture::check(Http::timeout(6)->get("https://i.ytimg.com/vi/$id/hqdefault.jpg")->body());
            } catch (ConnectionException) {
                $picture = null;
            }
            $picture && Resource::withoutTimestamps(fn () => $resource->update(['thumb' => $picture]));
        }
        abort_unless($resource->thumb, 404);

        return $this->jpeg($resource->thumb);
    }

    private function jpeg(string $data)
    {
        return response(base64_decode($data), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=86400']);
    }
}
