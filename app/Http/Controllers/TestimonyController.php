<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Testimony;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TestimonyController extends Controller
{
    public function store(Request $request)
    {
        Testimony::create($this->validated($request) + ['user_id' => $request->user()->id, 'status' => 'pending']);

        return $this->done(__('Sent for approval'));
    }

    public function update(Request $request, Testimony $testimony)
    {
        abort_unless($testimony->user_id === $request->user()->id, 403);
        // Changed words are read again before anyone sees them.
        $testimony->update($this->validated($request) + ['status' => 'pending', 'on_public_page' => false]);

        return $this->done(__('Sent for approval'));
    }

    public function destroy(Request $request, Testimony $testimony)
    {
        abort_unless($testimony->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $testimony->delete();

        return $this->done(__('Removed'));
    }

    public function approve(Testimony $testimony)
    {
        abort_unless($testimony->status === 'pending', 409, __('Already handled.'));
        $testimony->update(['status' => 'approved', 'on_public_page' => $testimony->public_consent]);
        AuditEntry::record('Approved testimony', $testimony->title);

        return $this->done($testimony->public_consent ? __('Now on the public page') : __('Now visible to members'));
    }

    public function reject(Testimony $testimony)
    {
        abort_unless($testimony->status === 'pending', 409, __('Already handled.'));
        $testimony->update(['status' => 'rejected']);

        return $this->done(__('Declined'));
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

    private function validated(Request $request): array
    {
        return $request->validate(['title' => 'required|string|max:100', 'body' => 'required|string|max:3000', 'category' => ['required', Rule::in(config('kdtc.testimony_categories'))], 'name_display' => 'required|in:first,full,anonymous', 'public_consent' => 'required|boolean']);
    }
}
