<?php

namespace App\Http\Controllers;

use App\Support\Operating;
use App\Models\AuditEntry;
use App\Models\ClassWeek;
use App\Models\MediaSeries;
use App\Models\Resource;
use App\Services\FileStorage;
use App\Support\Picture;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Videos, audio, documents and links for members. Leaders and administrators add them. */
class LibraryController extends Controller
{
    public function __construct(private FileStorage $storage) {}

    public function index(Request $request)
    {
        $me = $request->user();

        return [
            'items' => Resource::where('for_class', false)->latest('id')->get()->map(fn (Resource $r) => $r->present() + ['can_delete' => $me->isAdmin() || ($me->managesLibrary() && $r->user_id === $me->id)]),
            'series' => MediaSeries::orderByDesc('updated_at')->get()->map(fn (MediaSeries $s) => $s->only(['id', 'title', 'description']) + ['picture' => $s->picture(), 'picture_en' => $s->pictureEn(), 'poster' => $s->poster, 'can_edit' => SeriesController::mayEdit($me, $s)]),
            'uploads' => $this->storage->ready() ? collect(Operating::uploads())->map(fn ($k) => ['max' => $k['max'], 'types' => array_keys($k['types'])]) : null,
        ];
    }

    /** Step 1: a signed address the browser sends the file to, and a sealed note of what was allowed. */
    public function upload(Request $request)
    {
        abort_unless($request->user()->managesLibrary(), 403);
        abort_unless($this->storage->ready(), 409, __('Uploading files is not set up yet.'));
        $data = $request->validate(['name' => 'required|string|max:200', 'size' => 'required|integer|min:1']);
        $extension = strtolower(pathinfo($data['name'], PATHINFO_EXTENSION));
        $kind = collect(config('kdtc.uploads'))->search(fn ($k) => isset($k['types'][$extension]));
        if (in_array($extension, ['doc', 'ppt', 'xls', 'epub'], true)) {
            $this->refuse('file', __('This kind of file cannot be read inside KDTC. Save it as PDF, then upload the PDF.'));
        }
        if (! $kind) {
            $this->refuse('file', __('This kind of file cannot be uploaded.'));
        }
        $max = Operating::get("upload_$kind");
        if ($data['size'] > $max * 1048576) {
            $this->refuse('file', __('This file is too big. The limit is :max MB.', ['max' => $max]));
        }
        $type = config("kdtc.uploads.$kind.types.$extension");
        $key = 'library/'.Str::uuid().'.'.$extension;

        return ['url' => $this->storage->sign('PUT', $key, 7200, [], ['content-type' => $type]), 'type' => $type, 'kind' => $kind,
            'ticket' => Crypt::encrypt(['key' => $key, 'name' => $data['name'], 'size' => (int) $data['size'], 'kind' => $kind, 'user' => $request->user()->id])];
    }

    /** Step 2, or the only step for a link. */
    public function store(Request $request)
    {
        // Added inside a class: it belongs to that week and stays out of the library.
        $week = $request->filled('class_week_id') ? ClassWeek::findOrFail($request->integer('class_week_id')) : null;
        abort_unless($week ? $request->user()->managesClasses() : $request->user()->managesLibrary(), 403);
        $data = $request->validate([
            'title' => 'required|string|max:160', 'description' => 'nullable|string|max:600',
            'kind' => 'required|in:video,audio,document,book,link', 'ticket' => 'nullable|string|max:4000', 'url' => 'nullable|required_without:ticket|url:https|max:500', 'thumb' => 'nullable|string|max:400000',
        ] + SeriesController::rules());
        $row = ['user_id' => $request->user()->id] + collect($data)->only(['title', 'description', 'kind'])->all();

        if ($data['ticket'] ?? null) {
            try {
                $file = Crypt::decrypt($data['ticket']);
            } catch (DecryptException) {
                $file = null;
            }
            abort_unless($file && $file['user'] === $request->user()->id && ! Resource::where('file_key', $file['key'])->exists(), 422, __('The upload did not finish. Try again.'));
            if ($this->storage->size($file['key']) !== $file['size']) {
                $this->storage->delete($file['key']);
                $this->refuse('file', __('The upload did not finish. Try again.'));
            }
            $row = ['file_key' => $file['key'], 'file_name' => $file['name'], 'file_size' => $file['size'], 'thumb' => Picture::jpeg($data['thumb'] ?? null)] + $row;
            if ($file['kind'] !== 'document' || $row['kind'] !== 'book') {
                $row['kind'] = $file['kind'];
            }
        } else {
            $row = ['url' => $data['url'], 'thumb' => Picture::jpeg($data['thumb'] ?? null)] + $row;
            if (Resource::youtube($data['url'])) {
                $row['kind'] = 'video';
            }
        }
        $item = Resource::create($row + ['for_class' => $week !== null] + ($week ? [] : SeriesController::place($data, $request->user())));
        MediaSeries::whereKey($item->series_id)->update(['updated_at' => now()]);   // the newest comes first
        $week?->resources()->attach($item->id);
        AuditEntry::record($week ? 'Added to a class' : 'Added to the library', $row['title']);

        return $this->done(__('Saved'));
    }

    /**
     * Opens a file for a signed-in member. Video and audio come from the storage, at an address that works for a few hours.
     * Audio and documents are for listening and reading inside KDTC only: opening their address in the browser gives nothing.
     */
    public function file(Request $request, Resource $resource)
    {
        abort_unless($resource->file_key && $this->storage->ready() && $resource->opensFor($request->user()), 404);
        $extension = pathinfo($resource->file_key, PATHINFO_EXTENSION);
        $kind = collect(config('kdtc.uploads'))->search(fn ($k) => isset($k['types'][$extension])) ?: 'document';
        $type = config("kdtc.uploads.$kind.types.$extension", 'application/octet-stream');
        if ($kind === 'document') {
            // Only the reader (Reader.vue) sends this header; a link or a typed address cannot.
            return $request->hasHeader('X-KDTC-Reader') ? $this->pages($resource, $type) : $this->insideOnly();
        }
        if ($kind === 'audio' && (in_array($request->header('Sec-Fetch-Dest'), ['document', 'iframe', 'embed', 'object'], true) || str_contains((string) $request->header('Accept'), 'text/html'))) {
            return $this->insideOnly();
        }

        return redirect()->away($this->storage->sign('GET', $resource->file_key, 14400, ['response-content-type' => $type, 'response-content-disposition' => 'inline']))
            ->header('Cache-Control', 'private, no-store');
    }

    private function insideOnly()
    {
        return redirect('/app/library')->header('Cache-Control', 'private, no-store');
    }

    /** The document itself, passed on piece by piece, so that the browser never learns where it is kept. */
    private function pages(Resource $resource, string $type)
    {
        $file = Http::withOptions(['stream' => true])->timeout(120)->get($this->storage->sign('GET', $resource->file_key, 300));
        abort_unless($file->successful(), 502, __('The document could not be opened. Try again.'));
        $body = $file->toPsrResponse()->getBody();

        return response()->stream(function () use ($body) {
            while (! $body->eof()) {
                echo $body->read(65536);
                if (ob_get_level()) {
                    ob_flush();
                }
                flush();
            }
        }, 200, ['Content-Type' => 'application/octet-stream', 'X-File-Type' => $type, 'Content-Length' => $resource->file_size, 'Cache-Control' => 'private, no-store']);
    }

    public function thumb(Request $request, Resource $resource)
    {
        abort_unless($resource->thumb && $resource->opensFor($request->user()), 404);

        return response(base64_decode($request->query('l') === 'en' && $resource->thumb_en ? $resource->thumb_en : $resource->thumb), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    /** Title, words, and the series it belongs to. */
    public function update(Request $request, Resource $resource)
    {
        abort_unless(! $resource->for_class && ($request->user()->isAdmin() || ($request->user()->managesLibrary() && $resource->user_id === $request->user()->id)), 403);
        $data = $request->validate(['title' => 'required|string|max:160', 'description' => 'nullable|string|max:600'] + SeriesController::rules());
        $resource->update(['title' => $data['title'], 'description' => $data['description'] ?? null] + SeriesController::place($data, $request->user()));
        AuditEntry::record('Changed a library item', $resource->title);

        return $this->done(__('Saved'));
    }

    /** A picture made in the app, in one language or two, or one's own (without a poster). For an item or for a series. */
    public function setPoster(Request $request, Resource $resource)
    {
        abort_unless($request->user()->isAdmin() || ($request->user()->managesLibrary() && $resource->user_id === $request->user()->id), 403);

        return $this->keepPoster($request, $resource);
    }

    public function setSeriesPoster(Request $request, MediaSeries $series)
    {
        abort_unless(SeriesController::mayEdit($request->user(), $series), 403);

        return $this->keepPoster($request, $series);
    }

    private function keepPoster(Request $request, Resource|MediaSeries $x)
    {
        $data = $request->validate(['sw' => 'required|string|max:500000', 'en' => 'nullable|string|max:500000', 'poster' => 'nullable|array:scene,sw,en,sub_sw,sub_en', 'poster.scene' => 'required_with:poster|string|alpha|max:30', 'poster.*' => 'nullable|string|max:80']);
        $sw = Picture::jpeg($data['sw']);
        $en = Picture::jpeg($data['en'] ?? null);
        if (! $sw || (filled($data['en'] ?? null) && ! $en)) {
            $this->refuse('sw', __('This picture cannot be opened. Choose a JPG or PNG.'));
        }
        $x->update(['thumb' => $sw, 'thumb_en' => $en, 'poster' => $data['poster'] ?? null]);
        AuditEntry::record('Changed a library picture', $x->title);

        return $this->done(__('Saved'));
    }

    /** Adds or replaces the picture shown for an item. */
    public function setThumb(Request $request, Resource $resource)
    {
        abort_unless($request->user()->isAdmin() || ($request->user()->managesLibrary() && $resource->user_id === $request->user()->id), 403);
        $picture = Picture::jpeg($request->validate(['thumb' => 'required|string|max:400000'])['thumb']);
        if (! $picture) {
            $this->refuse('thumb', __('This picture cannot be opened. Choose a JPG or PNG.'));
        }
        $resource->update(['thumb' => $picture, 'thumb_en' => null, 'poster' => null]);
        AuditEntry::record('Changed a library picture', $resource->title);

        return $this->done(__('Saved'));
    }

    public function destroy(Request $request, Resource $resource)
    {
        abort_unless($request->user()->isAdmin() || ($request->user()->managesLibrary() && $resource->user_id === $request->user()->id), 403);
        $key = $resource->file_key;
        $resource->delete();
        AuditEntry::record('Removed from the library', $resource->title);
        if ($key && $this->storage->ready()) {
            $this->storage->delete($key);
        }

        return $this->done(__('Removed'));
    }
}
