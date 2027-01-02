<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\MediaSeries;
use App\Models\User;
use App\Services\FileStorage;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Series in the library. A new one is made while adding its first part (LibraryController); here it is changed or removed. */
class SeriesController extends Controller
{
    public function update(Request $request, MediaSeries $series)
    {
        abort_unless(self::mayEdit($request->user(), $series), 403);
        $data = $request->validate(['title' => 'required|string|max:120', 'description' => 'nullable|string|max:600', 'thumb' => 'nullable|string|max:200000']);
        if (MediaSeries::whereKeyNot($series->id)->whereRaw('lower(title) = ?', [mb_strtolower(trim($data['title']))])->exists()) {
            $this->refuse('title', __('There is already a series with this name.'));
        }
        if ($data['thumb'] ?? null) {
            $data['thumb'] = Picture::jpeg($data['thumb']) ?? $this->refuse('thumb', __('This picture cannot be opened. Choose a JPG or PNG.'));
            $data += ['thumb_en' => null, 'poster' => null];
        } else {
            unset($data['thumb']);
        }
        $series->update($data);
        AuditEntry::record('Changed a series', $series->title);

        return $this->done(__('Saved'));
    }

    /** The parts stay in the library, each standing alone; or, with ?items=1, they and their files go too. */
    public function destroy(Request $request, MediaSeries $series, FileStorage $storage)
    {
        abort_unless(self::mayEdit($request->user(), $series), 403);
        $me = $request->user();
        // Someone who is not an administrator removes only what is their own.
        $gone = $request->boolean('items') ? $series->items()->get()->filter(fn ($r) => $me->isAdmin() || $r->user_id === $me->id) : collect();
        DB::transaction(function () use ($series, $gone) {
            $gone->each->delete();
            $series->items()->update(['series_id' => null, 'part' => null]);
            $series->delete();
        });
        AuditEntry::record('Removed a series', $series->title.($gone->isNotEmpty() ? ", {$gone->count()}" : ''));
        if ($storage->ready()) {
            $gone->pluck('file_key')->filter()->each(fn ($key) => rescue(fn () => $storage->delete($key)));
        }

        return $this->done(__('Removed'));
    }

    public function picture(Request $request, MediaSeries $series)
    {
        abort_unless($series->thumb, 404);

        return response(base64_decode($request->query('l') === 'en' && $series->thumb_en ? $series->thumb_en : $series->thumb), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=86400']);
    }

    public static function mayEdit(User $user, MediaSeries $series): bool { return $user->isAdmin() || ($user->managesLibrary() && $series->user_id === $user->id); }

    /** What the form sends: a series that exists, the name of a new one, or neither. */
    public static function rules(): array { return ['series_id' => ['nullable', 'integer', Rule::exists('media_series', 'id')], 'series_title' => 'nullable|string|max:120', 'part' => 'nullable|integer|min:1|max:500']; }

    /** @return array{series_id: ?int, part: ?int} */
    public static function place(array $data, User $user): array
    {
        $title = trim($data['series_title'] ?? '');
        $series = $title !== '' ? (MediaSeries::whereRaw('lower(title) = ?', [mb_strtolower($title)])->first() ?? MediaSeries::create(['title' => $title, 'user_id' => $user->id])) : MediaSeries::find($data['series_id'] ?? 0);

        return ['series_id' => $series?->id, 'part' => $series ? ($data['part'] ?? $series->nextPart()) : null];
    }
}
