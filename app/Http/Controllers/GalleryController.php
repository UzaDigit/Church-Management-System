<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Album;
use App\Models\AlbumPhoto;
use App\Models\AuditEntry;
use App\Models\Notice;
use App\Models\User;
use App\Services\FileStorage;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Events and gallery: the pictures of what KDTC did, for visitors and members, and for those who add them. */
class GalleryController extends Controller
{
    private const MOST = 200;   // pictures in one album

    public function __construct(private FileStorage $storage) {}

    public function index(Request $request)
    {
        $me = $request->user();
        $adds = $me?->isActive() && ($me->may('gallery') || $me->may('activities'));

        return [
            'can_add' => (bool) $adds, 'can_publish' => (bool) ($me?->isActive() && $me->may('gallery')), 'ready' => $this->storage->ready(),
            'albums' => $this->storage->ready() ? Album::seenBy($me)->with('photos')->orderByDesc('held_on')->orderByDesc('id')->limit(300)->get()->map(fn (Album $a) => $this->card($a)) : [],
            // What was held in the last three months and has no pictures yet.
            'waiting' => $adds ? Activity::where('cancelled', false)->where('month_only', false)->whereBetween('starts_on', [now()->subMonths(3)->toDateString(), now()->toDateString()])->whereNotIn('id', Album::whereNotNull('activity_id')->select('activity_id'))
                ->orderByDesc('starts_on')->get()->filter(fn ($a) => $me->may('gallery') || $me->managesActivitiesOf($a->department_id))->take(20)->values()
                ->map(fn ($a) => $a->only(['id', 'title_sw', 'title_en', 'starts_on']) + ['weekly' => $a->weekly_session_id !== null]) : [],
        ];
    }

    public function show(Request $request, Album $album)
    {
        abort_unless($this->storage->ready() && Album::seenBy($request->user())->whereKey($album->id)->exists(), 404);

        return $this->card($album->load('photos')) + $album->only(['about_sw', 'about_en', 'department_id', 'activity_id', 'cover_id']) + [
            'photos' => $album->photos->map->present(), 'can_manage' => $album->managedBy($request->user()), 'can_publish' => (bool) $request->user()?->may('gallery'), 'most' => self::MOST,
        ];
    }

    /** The page people send to each other. Only an album on the website shows its name and picture there. */
    public function page(int $album)
    {
        $a = Album::where('shown_to', 'public')->has('photos')->find($album);

        return view('app', $a ? ['share' => ['title' => $a->title_sw, 'text' => Str::limit($a->about_sw ?: 'Picha za tukio, KDTC', 150), 'picture' => url("/gallery/{$a->id}/cover.jpg")]] : []);
    }

    public function cover(int $album)
    {
        $a = Album::where('shown_to', 'public')->findOrFail($album);
        abort_unless($this->storage->ready() && $a->cover(), 404);

        return redirect()->away($a->cover()->address())->header('Cache-Control', 'public, max-age=3600');
    }

    public function save(Request $request, ?Album $album = null)
    {
        $me = $request->user();
        $new = ! $album?->exists;
        $data = $request->validate(['title_sw' => 'required_without:title_en|nullable|string|max:160', 'title_en' => 'nullable|string|max:160', 'about_sw' => 'nullable|string|max:2000', 'about_en' => 'nullable|string|max:2000', 'held_on' => 'required|date_format:Y-m-d|before_or_equal:today']
            + ($new ? ['activity_id' => ['nullable', 'integer', Rule::exists('activities', 'id')->where('cancelled', false), 'unique:albums,activity_id'], 'department_id' => 'nullable|integer|exists:departments,id'] : []),
            ['title_sw.required_without' => __('Write the name of the event.'), 'held_on.before_or_equal' => __('Choose the day it was held.'), 'activity_id.unique' => __('This event has an album already.')]);
        foreach (['title', 'about'] as $f) {
            [$data[$f.'_sw'], $data[$f.'_en']] = [($data[$f.'_sw'] ?? null) ?: ($data[$f.'_en'] ?? null), ($data[$f.'_en'] ?? null) ?: ($data[$f.'_sw'] ?? null)];
        }
        if ($new) {
            if ($data['activity_id'] ?? null) {
                $data['department_id'] = Activity::find($data['activity_id'])->department_id;
            }
            $album = new Album(['department_id' => $data['department_id'] ?? null, 'shown_to' => 'draft']);
        }
        abort_unless($album->managedBy($me), 403);
        $album->fill($data + ($new ? ['user_id' => $me->id] : []))->save();

        return $this->done(__('Saved'), ['id' => $album->id]);
    }

    /** Who sees the album. The website needs someone who may publish, and the agreement of those in the pictures. */
    public function showTo(Request $request, Album $album)
    {
        $me = $request->user();
        abort_unless($album->managedBy($me), 403);
        $to = $request->validate(['shown_to' => 'required|in:draft,members,public'])['shown_to'];
        if ($to === 'public') {
            abort_unless($me->may('gallery'), 403, __('An administrator puts pictures on the website.'));
            $album->shown_to === 'public' || $request->validate(['agreed' => 'accepted'], ['agreed.*' => __('Tick to confirm that the people in the pictures agreed.')]);
        }
        abort_if($to !== 'draft' && ! $album->photos()->exists(), 409, __('Add pictures first.'));
        $album->update(['shown_to' => $to]);
        AuditEntry::record('Showed an album to: '.$to, $album->title_sw);
        if ($to !== 'draft' && ! $album->told_at) {
            $album->update(['told_at' => now()]);
            Notice::send(User::active()->whereKeyNot($me->id)->pluck('id'), "New pictures: {$album->title_en}", "Picha mpya: {$album->title_sw}", 'gallery', 'gallery');
        }

        return $this->done(__('Saved'));
    }

    public function destroy(Request $request, Album $album)
    {
        abort_unless($album->managedBy($request->user()), 403);
        $photos = $album->photos()->get();
        $album->delete();
        $photos->each(fn ($p) => $this->clean($p->file_key));
        AuditEntry::record('Deleted an album', $album->title_sw.', '.$photos->count());

        return $this->done(__('Removed'));
    }

    /** Step 1: two signed addresses, for the picture and its small copy. The browser has already made both, which removes where it was taken. */
    public function upload(Request $request, Album $album)
    {
        abort_unless($album->managedBy($request->user()), 403);
        abort_unless($this->storage->ready(), 409, __('Uploading files is not set up yet.'));
        abort_if($album->photos()->count() >= self::MOST, 409, __('An album holds :n pictures. Begin another one.', ['n' => self::MOST]));
        $data = $request->validate(['size' => 'required|integer|min:1|max:4000000', 'small' => 'required|integer|min:1|max:400000', 'width' => 'required|integer|min:20|max:4000', 'height' => 'required|integer|min:20|max:4000']);
        $key = 'gallery/'.Str::uuid().'.jpg';
        $put = fn ($k) => $this->storage->sign('PUT', $k, 3600, [], ['content-type' => 'image/jpeg']);

        return ['large' => $put($key), 'small' => $put(AlbumPhoto::small($key)), 'ticket' => Crypt::encrypt($data + ['key' => $key, 'album' => $album->id, 'user' => $request->user()->id])];
    }

    /** Step 2: both files are there. */
    public function store(Request $request, Album $album)
    {
        abort_unless($album->managedBy($request->user()), 403);
        try {
            $f = Crypt::decrypt($request->validate(['ticket' => 'required|string|max:4000'])['ticket']);
        } catch (DecryptException) {
            $f = null;
        }
        abort_unless(($f['album'] ?? null) === $album->id && $f['user'] === $request->user()->id, 422, __('The upload did not finish. Try again.'));
        if ($same = AlbumPhoto::firstWhere('file_key', $f['key'])) {
            return ['photo' => $same->present()];   // the answer was lost on the way, not the picture
        }
        if ($this->storage->size($f['key']) !== $f['size'] || $this->storage->size(AlbumPhoto::small($f['key'])) !== $f['small']) {
            $this->clean($f['key']);
            abort(422, __('The upload did not finish. Try again.'));
        }

        return ['photo' => $album->photos()->create(['file_key' => $f['key'], 'width' => $f['width'], 'height' => $f['height'], 'user_id' => $request->user()->id])->present()];
    }

    public function photo(Request $request, AlbumPhoto $photo)
    {
        abort_unless($photo->album->managedBy($request->user()), 403);
        $data = $request->validate(['caption_sw' => 'nullable|string|max:300', 'caption_en' => 'nullable|string|max:300', 'cover' => 'boolean']);
        if ($data['cover'] ?? false) {
            $photo->album->update(['cover_id' => $photo->id]);
        } else {
            $photo->update(['caption_sw' => ($data['caption_sw'] ?? null) ?: ($data['caption_en'] ?? null), 'caption_en' => ($data['caption_en'] ?? null) ?: ($data['caption_sw'] ?? null)]);
        }

        return $this->done(__('Saved'));
    }

    public function remove(Request $request, AlbumPhoto $photo)
    {
        abort_unless($photo->album->managedBy($request->user()), 403);
        $photo->delete();
        $this->clean($photo->file_key);

        return $this->done(__('Removed'));
    }

    /** "I am in this picture, please remove it." */
    public function ask(Request $request, AlbumPhoto $photo)
    {
        abort_unless(Album::seenBy($request->user())->whereKey($photo->album_id)->exists(), 404);
        $n = $photo->album->photos()->where('id', '<=', $photo->id)->count();
        [$name, $a] = [$request->user()->name, $photo->album];
        Notice::send(User::office('gallery'), "$name asks you to remove picture $n of the album {$a->title_en}.", "$name anaomba uondoe picha ya $n ya albamu {$a->title_sw}.", 'gallery', 'gallery_ask');

        return $this->done(__('Sent. KDTC will see to it.'));
    }

    private function card(Album $a): array
    {
        $cover = $a->cover();
        $few = $a->photos->sortBy(fn ($p) => $p->id === $cover?->id ? 0 : 1)->take(3)->values();

        return $a->only(['id', 'title_sw', 'title_en', 'held_on', 'shown_to']) + ['count' => $a->photos->count(), 'cover' => $cover?->address(), 'few' => $few->map(fn ($p) => $p->address(true))];
    }

    private function clean(string $key): void
    {
        if ($this->storage->ready()) {
            $this->storage->delete($key);
            $this->storage->delete(AlbumPhoto::small($key));
        }
    }
}
