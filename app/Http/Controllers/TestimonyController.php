<?php

namespace App\Http\Controllers;

use App\Support\Operating;
use App\Support\Choices;
use App\Models\AuditEntry;
use App\Models\Notice;
use App\Models\Testimony;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TestimonyController extends Controller
{
    public function store(Request $request)
    {
        $this->tell(Testimony::create($this->validated($request) + ['user_id' => $request->user()->id, 'status' => 'pending']));

        return $this->done(__('Sent for approval'));
    }

    public function update(Request $request, Testimony $testimony)
    {
        abort_unless($testimony->user_id === $request->user()->id, 403);
        // Changed words are read again before anyone sees them.
        $testimony->update($this->validated($request, $testimony) + ['status' => 'pending', 'on_public_page' => false, 'declined_reason' => null]);
        $this->tell($testimony);

        return $this->done(__('Sent for approval'));
    }

    public function destroy(Request $request, Testimony $testimony)
    {
        abort_unless($testimony->user_id === $request->user()->id || $request->user()->may('testimonies'), 403);
        $testimony->delete();

        return $this->done(__('Removed'));
    }

    public function approve(Testimony $testimony)
    {
        abort_unless($testimony->status === 'pending', 409, __('Already handled.'));
        $testimony->update(['status' => 'approved', 'on_public_page' => $testimony->public_consent, 'photo_version' => $testimony->wantsPhoto() ? $testimony->user->photo_version : null]);
        Notice::send($testimony->user_id, 'Your testimony was approved: '.$testimony->title, 'Ushuhuda wako umekubaliwa: '.$testimony->title, 'testimonies', 'testimony_answer');
        AuditEntry::record('Approved testimony', $testimony->title);

        return $this->done($testimony->public_consent ? __('Now on the public page') : __('Now visible to members'));
    }

    /** With the reason, so that the member can correct it and send it again. */
    public function reject(Request $request, Testimony $testimony)
    {
        $why = $request->validate(['reason' => 'required|string|max:300'])['reason'];
        abort_unless($testimony->status === 'pending', 409, __('Already handled.'));
        $testimony->update(['status' => 'rejected', 'declined_reason' => $why]);
        Notice::send($testimony->user_id, "Your testimony \"{$testimony->title}\" was not published: $why", "Ushuhuda wako \"{$testimony->title}\" haukuchapishwa: $why", 'testimonies', 'testimony_answer');
        AuditEntry::record('Declined testimony', $testimony->title);

        return $this->done(__('Declined'));
    }

    /** The member changed their photo after approval; the new one is shown only after this. */
    public function approvePhoto(Testimony $testimony)
    {
        abort_unless($testimony->status === 'approved' && $testimony->wantsPhoto(), 409, __('Already handled.'));
        $testimony->update(['photo_version' => $testimony->user->photo_version]);

        return $this->done(__('Saved'));
    }

    /** The member allows or hides their photo without sending the words for approval again. An administrator still checks the photo. */
    public function showPhoto(Request $request, Testimony $testimony)
    {
        abort_unless($testimony->user_id === $request->user()->id, 403);
        $testimony->update(['show_photo' => $request->validate(['show' => 'required|boolean'])['show']]);
        if ($testimony->status !== 'approved' || ! $testimony->wantsPhoto() || $testimony->photoApproved()) {
            return $this->done(__('Saved'));
        }
        Notice::send(User::office('testimonies'), 'Testimony photo waiting for approval: '.$testimony->title, 'Picha ya ushuhuda inasubiri idhini: '.$testimony->title, 'testimonies', 'testimony_new');

        return $this->done(__('Sent for approval'));
    }

    public function publish(Request $request, Testimony $testimony)
    {
        $show = $request->validate(['show' => 'required|boolean'])['show'];
        abort_if($show && ! $testimony->public_consent, 409, __('The member chose members only, so it cannot be made public.'));
        abort_unless($testimony->status === 'approved', 409);
        $testimony->update(['on_public_page' => $show]);

        return $this->done(__('Saved'));
    }

    public function amen(Request $request, Testimony $testimony)
    {
        abort_unless($testimony->status === 'approved', 404);
        $testimony->amens()->toggle($request->user()->id);

        return $this->done();
    }

    private function tell(Testimony $testimony): void
    {
        Notice::send(User::office('testimonies'), 'Testimony waiting for approval: '.$testimony->title, 'Ushuhuda unasubiri idhini: '.$testimony->title, 'testimonies', 'testimony_new');
    }

    private function validated(Request $request, ?Testimony $testimony = null): array
    {
        [$min, $max] = [Operating::get('testimony_min'), Operating::get('testimony_max')];
        $words = count(preg_split('/\s+/u', (string) $request->input('body'), -1, PREG_SPLIT_NO_EMPTY));
        if ($words > 0 && ($words < $min || $words > $max)) {
            $this->refuse('body', __('Write between :min and :max words. You have :n.', ['min' => $min, 'max' => $max, 'n' => $words]));
        }

        return $request->validate(['title' => 'required|string|max:60', 'body' => 'required|string|max:3000', 'category' => ['required', Rule::in(Choices::open('testimonies', $testimony?->category))], 'name_display' => 'required|in:first,full,anonymous', 'public_consent' => 'required|boolean', 'show_photo' => 'boolean']);
    }
}
