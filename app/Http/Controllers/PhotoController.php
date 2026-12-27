<?php

namespace App\Http\Controllers;

use App\Models\Testimony;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PhotoController extends Controller
{
    /** The browser sends a small square JPEG, already cropped (resources/js/components/PhotoPicker.vue). */
    public function store(Request $request)
    {
        $data = $request->validate(['image' => 'required|string|max:700000'])['image'];
        $bytes = str_starts_with($data, 'data:image/jpeg;base64,') ? base64_decode(substr($data, 23), true) : false;
        $size = $bytes ? @getimagesizefromstring($bytes) : false;
        if (! $size || $size[2] !== IMAGETYPE_JPEG || $size[0] > 800 || $size[1] > 800) {
            $this->refuse('image', __('This picture cannot be used. Choose another one.'));
        }

        $user = $request->user();
        DB::transaction(function () use ($user, $bytes) {
            DB::table('photos')->updateOrInsert(['user_id' => $user->id], ['data' => base64_encode($bytes), 'updated_at' => now(), 'created_at' => now()]);
            // A new number, so an approved testimony never shows a photo that no one has checked.
            $user->update(['photo_version' => max(now()->getTimestampMs(), ($user->photo_version ?? 0) + 1)]);
        });

        return $this->done(__('Photo saved'));
    }

    public function destroy(Request $request)
    {
        DB::table('photos')->where('user_id', $request->user()->id)->delete();
        $request->user()->update(['photo_version' => null]);

        return $this->done(__('Removed'));
    }

    /** For the member and the leadership. */
    public function member(Request $request, User $member)
    {
        abort_unless($member->id === $request->user()->id || $request->user()->role !== 'member', 404);

        return $this->send($member);
    }

    /** Only when the member allowed it and an administrator approved this photo. */
    public function testimony(Request $request, Testimony $testimony)
    {
        $viewer = $request->user();
        $insider = $viewer && $viewer->isActive() && ($viewer->may('testimonies') || $viewer->id === $testimony->user_id);
        $approved = $testimony->status === 'approved' && $testimony->photoApproved()
            && ($viewer?->isActive() || ($testimony->on_public_page && $testimony->public_consent));
        abort_unless($approved || ($insider && $testimony->wantsPhoto()), 404);

        return $this->send($testimony->user);
    }

    private function send(User $user)
    {
        $data = DB::table('photos')->where('user_id', $user->id)->value('data');
        abort_unless($data, 404);

        return response(base64_decode($data), 200, ['Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline; filename="photo.jpg"', 'Cache-Control' => 'private, max-age=300']);
    }
}
