<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Resource;
use App\Services\FileStorage;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/** Videos, audio, documents and links for members. Leaders and administrators add them. */
class LibraryController extends Controller
{
    public function __construct(private FileStorage $storage) {}

    public function index(Request $request)
    {
        $me = $request->user();

        return [
            'items' => Resource::latest('id')->get()->map(fn (Resource $r) => $r->only(['id', 'title', 'description', 'url', 'kind', 'file_name', 'file_size']) + [
                'youtube' => self::youtube($r->url), 'drive' => preg_match('~^https://drive\.google\.com/file/d/([\w-]{10,})~', (string) $r->url, $m) ? $m[1] : null,
                'file' => $r->file_key ? "/files/library/{$r->id}" : null, 'thumb' => $r->thumb ? "/files/library/{$r->id}/thumb?v=".$r->updated_at->timestamp : null,
                'date' => $r->created_at->toDateString(), 'can_delete' => $me->isAdmin() || ($me->managesLibrary() && $r->user_id === $me->id),
            ]),
            'uploads' => $this->storage->ready() ? collect(config('kdtc.uploads'))->map(fn ($k) => ['max' => $k['max'], 'types' => array_keys($k['types'])]) : null,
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
        if (! $kind) {
            $this->refuse('file', __('This kind of file cannot be uploaded.'));
        }
        $max = config("kdtc.uploads.$kind.max");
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
        abort_unless($request->user()->managesLibrary(), 403);
        $data = $request->validate([
            'title' => 'required|string|max:160', 'description' => 'nullable|string|max:600',
            'kind' => 'required|in:video,audio,document,book,link', 'ticket' => 'nullable|string|max:4000', 'url' => 'nullable|required_without:ticket|url:https|max:500', 'thumb' => 'nullable|string|max:200000',
        ]);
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
            $row = ['file_key' => $file['key'], 'file_name' => $file['name'], 'file_size' => $file['size'], 'thumb' => $this->picture($data['thumb'] ?? null)] + $row;
            if ($file['kind'] !== 'document' || $row['kind'] !== 'book') {
                $row['kind'] = $file['kind'];
            }
        } else {
            $row = ['url' => $data['url'], 'thumb' => $this->picture($data['thumb'] ?? null)] + $row;
            if (self::youtube($data['url'])) {
                $row['kind'] = 'video';
            }
        }
        Resource::create($row);
        AuditEntry::record('Added to the library', $row['title']);

        return $this->done(__('Saved'));
    }

    /** Sends a signed-in member to the private file. The address works for a few hours only. */
    public function file(Request $request, Resource $resource)
    {
        abort_unless($resource->file_key && $this->storage->ready(), 404);
        $extension = pathinfo($resource->file_key, PATHINFO_EXTENSION);
        $type = collect(config('kdtc.uploads'))->pluck('types')->collapse()->get($extension, 'application/octet-stream');
        $save = $request->boolean('save') || ! ($type === 'application/pdf' || str_starts_with($type, 'video/') || str_starts_with($type, 'audio/'));
        $name = Str::ascii(preg_replace('/[^\pL\pN ._()-]/u', '', $resource->file_name)) ?: "kdtc.$extension";

        return redirect()->away($this->storage->sign('GET', $resource->file_key, 14400, ['response-content-type' => $type, 'response-content-disposition' => ($save ? 'attachment' : 'inline')."; filename=\"$name\""]))
            ->header('Cache-Control', 'private, no-store');
    }

    public function thumb(Resource $resource)
    {
        abort_unless($resource->thumb, 404);

        return response(base64_decode($resource->thumb), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    /** Adds or replaces the picture shown for an item. */
    public function setThumb(Request $request, Resource $resource)
    {
        abort_unless($request->user()->isAdmin() || ($request->user()->managesLibrary() && $resource->user_id === $request->user()->id), 403);
        $picture = $this->picture($request->validate(['thumb' => 'required|string|max:200000'])['thumb']);
        if (! $picture) {
            $this->refuse('thumb', __('This picture cannot be opened. Choose a JPG or PNG.'));
        }
        $resource->update(['thumb' => $picture]);
        AuditEntry::record('Changed a library picture', $resource->title);

        return $this->done(__('Saved'));
    }

    public function destroy(Request $request, Resource $resource)
    {
        abort_unless($request->user()->isAdmin() || ($request->user()->managesLibrary() && $resource->user_id === $request->user()->id), 403);
        $key = $resource->file_key;
        $resource->delete();
        if ($key && $this->storage->ready()) {
            $this->storage->delete($key);
        }

        return $this->done(__('Removed'));
    }

    public static function youtube(?string $url): ?string
    {
        return preg_match('~^https://(?:(?:www\.|m\.|music\.)?youtube\.com/(?:watch\?(?:[^#]*&)?v=|shorts/|live/|embed/)|youtu\.be/)([\w-]{11})(?![\w-])~', (string) $url, $m) ? $m[1] : null;
    }

    private function picture(?string $data): ?string
    {
        $bytes = $data && str_starts_with($data, 'data:image/jpeg;base64,') ? base64_decode(substr($data, 23), true) : false;
        $size = $bytes ? @getimagesizefromstring($bytes) : false;

        return $size && $size[2] === IMAGETYPE_JPEG ? base64_encode($bytes) : null;
    }
}
