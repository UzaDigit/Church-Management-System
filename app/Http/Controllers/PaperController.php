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
        [$paper, , , , $sections, $about] = $this->paper($request, $kind, true);
        $me = $request->user();
        $can = Papers::may($me, $kind, $sections, $about);
        $signed = $this->papers->signed($kind, $paper);
        $may = ! $can ? collect() : User::active()->orderBy('name')->get()->filter(fn ($u) => Papers::may($u, $kind, $sections, $about) && ! in_array($u->id, array_column($signed, 'user_id'), true));

        return ['signed' => $signed, 'fallen' => $this->papers->fallen($kind, $paper), 'others' => $may->where('id', '!=', $me->id)->map(fn ($u) => $u->only(['id', 'name']))->values(),
            'can' => $can, 'places' => array_map(fn ($p) => ['key' => $p, 'sw' => Papers::PLACES[$p][0], 'en' => Papers::PLACES[$p][1]], Papers::places($me, $kind, $about))];
    }

    public function sign(Request $request, string $kind)
    {
        [$paper, $sw, , , , $about] = $this->paper($request, $kind);
        $me = $request->user();
        $data = $request->validate(['place' => ['required', Rule::in(Papers::places($me, $kind, $about))], 'agree' => 'accepted']);
        // A member signs their own calling as a member, whatever they are at KDTC.
        [$title_sw, $title_en] = $data['place'] === 'member' ? [null, null] : $me->title(true);
        $image = $this->signature($request);
        PaperSignature::updateOrCreate(['kind' => $kind, 'ref' => $paper[0], 'user_id' => $me->id], ['stamp' => $paper[1], 'place' => $data['place'], 'image' => $image, 'name' => $me->name,
            'title_sw' => $title_sw, 'title_en' => $title_en, 'signed_at' => now()]);
        AuditEntry::record('Signed a report', $sw);
        if ($data['place'] === 'mentor') {
            Notice::send($about->user_id, "$me->name signed your calling report.", "$me->name amesaini ripoti yako ya wito.", 'calling', 'calling');
        }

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
        [, $sw, $en, $page, $sections, $about] = $this->paper($request, $kind);
        Papers::may($user, $kind, $sections, $about) || $this->refuse('user_id', __('This person cannot sign this report.'));
        if ($kind === 'calling') {   // the kind of notice that never shows a name outside the app
            $own = $about->user_id === $user->id;
            $by = $request->user()->name;
            Notice::send($user->id, $own ? "$by asks you to sign your calling report. Open it and press Sign or download." : "$by asks you to sign: $en. Open Members’ giftings, open the name, then Sign.", $own ? "$by anakuomba usaini ripoti yako ya wito. Ifungue, kisha bonyeza Saini au pakua." : "$by anakuomba usaini: $sw. Fungua Vipawa vya wanachama, fungua jina hilo, kisha Saini.", $own ? 'calling' : 'giftings', 'calling', true);

            return $this->done(__('Notification sent'));
        }
        if (in_array($kind, ['giftings', 'receipt'], true)) {
            Notice::send($user->id, $request->user()->name." asks you to sign: $en.", $request->user()->name." anakuomba usaini: $sw.", $page, 'sign', true);

            return $this->done(__('Notification sent'));
        }
        Notice::send($user->id, $request->user()->name." asks you to sign: $en. Open it, choose the same dates, press Download, then Sign.", $request->user()->name." anakuomba usaini: $sw. Ifungue, chagua tarehe hizohizo, bonyeza Pakua, kisha Saini.", $page, 'sign', true);

        return $this->done(__('Notification sent'));
    }

    /** What Papers::find gives, and what it is about. $look: seeing the signatures is enough. */
    private function paper(Request $request, string $kind, bool $look = false): array
    {
        $q = $request->validate(['from' => 'nullable|required_with:to|date_format:Y-m-d', 'to' => 'nullable|required_with:from|date_format:Y-m-d|after_or_equal:from', 'sections' => 'nullable|string|max:300', 'class' => [Rule::requiredIf($kind === 'comparison'), 'integer'], 'id' => [Rule::requiredIf(in_array($kind, Papers::ONE, true)), 'integer']]);
        $sections = array_values(array_filter(explode(',', $q['sections'] ?? '')));
        $me = $request->user();
        $about = $this->papers->about($kind, $q, $me);
        abort_unless(Papers::may($me, $kind, $sections, $about) || ($look && Papers::sees($me, $kind, $about)), 403);

        return [...$this->papers->find($kind, $q, $me, $about), $about];
    }
}
