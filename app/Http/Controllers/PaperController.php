<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Notice;
use App\Models\PaperSignature;
use App\Models\User;
use App\Services\Papers;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Signing a report with a finger or a pen before it is downloaded. Everyone signs alone, from their own account. */
class PaperController extends Controller
{
    public function __construct(private Papers $papers) {}

    /** The signatures on it now, and who else may be asked. */
    public function show(Request $request, string $kind)
    {
        [$paper, , , , $sections] = $this->paper($request, $kind);
        $signed = $this->papers->signed($kind, $paper);
        $may = User::active()->orderBy('name')->get()->filter(fn ($u) => Papers::may($u, $kind, $sections) && ! in_array($u->id, array_column($signed, 'user_id'), true));

        return ['signed' => $signed, 'fallen' => $this->papers->fallen($kind, $paper), 'others' => $may->where('id', '!=', $request->user()->id)->map(fn ($u) => $u->only(['id', 'name']))->values()];
    }

    public function sign(Request $request, string $kind)
    {
        $data = $request->validate(['image' => 'required|string|max:400000', 'place' => ['required', Rule::in(array_keys(Papers::PLACES))], 'agree' => 'accepted']);
        [$paper, $sw] = $this->paper($request, $kind);
        $me = $request->user();
        PaperSignature::updateOrCreate(['kind' => $kind, 'ref' => $paper[0], 'user_id' => $me->id], ['stamp' => $paper[1], 'place' => $data['place'], 'image' => base64_encode($this->drawing($data['image'])), 'name' => $me->name,
            'title_sw' => $me->leadership()?->name_sw, 'title_en' => $me->leadership()?->name_en, 'signed_at' => now()]);
        AuditEntry::record('Signed a report', $sw);

        return $this->done(__('Your signature is on the report'));
    }

    /** Takes one's own signature off. */
    public function unsign(Request $request, string $kind)
    {
        [$paper, $sw] = $this->paper($request, $kind);
        abort_unless(PaperSignature::where(['kind' => $kind, 'ref' => $paper[0], 'user_id' => $request->user()->id])->delete(), 404);
        AuditEntry::record('Took a signature off a report', $sw);

        return $this->done(__('Removed'));
    }

    public function ask(Request $request, string $kind)
    {
        $user = User::active()->findOrFail($request->validate(['user_id' => 'required|integer'])['user_id']);
        [, $sw, $en, $page, $sections] = $this->paper($request, $kind);
        Papers::may($user, $kind, $sections) || $this->refuse('user_id', __('This person cannot sign this report.'));
        Notice::send($user->id, $request->user()->name." asks you to sign: $en. Open it, choose the same dates, press Download, then Sign.", $request->user()->name." anakuomba usaini: $sw. Ifungue, chagua tarehe hizohizo, bonyeza Pakua, kisha Saini.", $page, 'sign', true);

        return $this->done(__('Notification sent'));
    }

    private function paper(Request $request, string $kind): array
    {
        $q = $request->validate(['from' => 'nullable|required_with:to|date_format:Y-m-d', 'to' => 'nullable|required_with:from|date_format:Y-m-d|after_or_equal:from', 'sections' => 'nullable|string|max:300', 'class' => 'nullable|required_if:kind,comparison|integer']);
        $sections = array_values(array_filter(explode(',', $q['sections'] ?? '')));
        abort_unless(Papers::may($request->user(), $kind, $sections), 403);

        return $this->papers->find($kind, $q, $request->user());
    }
}
