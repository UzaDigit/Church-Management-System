<?php

namespace App\Http\Controllers;

use App\Support\Choices;
use App\Models\AuditEntry;
use App\Models\Centre;
use App\Models\Notice;
use App\Models\PartnerApplication;
use App\Models\User;
use App\Services\Emails;
use App\Support\Phone;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Churches and faith-based organisations apply on the public page without an account; administrators approve or decline. */
class PartnerController extends Controller
{
    public function store(Request $request)
    {
        // People do not see this field, so whoever fills it is a program.
        if (filled($request->input('company'))) {
            return ['number' => 'KDTC-P-0'];
        }
        $training = $request->input('purpose') === 'training';
        $data = $request->validate([
            'purpose' => 'required|in:partner,training', 'kind' => 'required|in:church,organisation', 'topic' => 'nullable|required_if:purpose,training|string|max:160',
            'umbrella' => ['required', Rule::in(Choices::open('umbrellas'))], 'umbrella_name' => 'nullable|required_if:umbrella,other|string|max:120',
            'church' => 'required|string|max:160', 'denomination' => 'nullable|string|max:120', 'registration_no' => 'nullable|string|max:80', 'founded' => 'nullable|integer|min:1800|max:'.now()->year, 'members' => 'required|integer|min:1|max:1000000',
            'region' => 'required|string|max:60', 'district' => 'required|string|max:80', 'ward' => 'required|string|max:120', 'website' => 'nullable|url:http,https|max:190',
            'pastor' => 'required|string|max:120', 'pastor_phone' => 'required|string|max:30', 'contact_name' => 'required|string|max:120', 'contact_role' => 'required|string|max:80', 'contact_phone' => 'required|string|max:30', 'contact_email' => 'nullable|email|max:190',
            'students' => 'required|integer|min:1|max:100000', 'seats' => [Rule::requiredIf(! $training), 'nullable', 'integer', 'min:1', 'max:100000'], 'facilitators' => [Rule::requiredIf(! $training), 'nullable', 'integer', 'min:0', 'max:1000'], 'equipment' => 'present|array', 'equipment.*' => ['distinct', Rule::in(Choices::open('equipment'))],
            'days' => 'required|string|max:120', 'start_on' => 'required|date_format:Y-m-d|after_or_equal:today', 'reason' => 'required|string|max:2000', 'heard' => 'nullable|string|max:160', 'authorised' => 'accepted', 'agree' => 'accepted', 'logo' => 'nullable|string|max:300000', 'may_show' => 'boolean',
        ]);
        unset($data['authorised'], $data['agree']);
        $data['denomination'] = $data['denomination'] ?? '';
        $data['umbrella_name'] = $data['umbrella'] === 'other' ? $data['umbrella_name'] : null;
        if ($training) {
            $data = ['seats' => $data['seats'] ?? 0, 'facilitators' => 0, 'may_show' => false, 'logo' => null] + $data;
        } else {
            $data['topic'] = null;
        }
        if (filled($data['logo'] ?? null)) {
            $data['logo'] = Picture::jpeg($data['logo']) ?? $this->refuse('logo', __('This picture cannot be used. Choose another one.'));
        }
        foreach (['pastor_phone', 'contact_phone'] as $field) {
            $data[$field] = Phone::normalize($data[$field]);
            Phone::valid($data[$field]) || $this->refuse($field, __('Check the phone number.'));
        }
        if (PartnerApplication::where('status', 'pending')->where('purpose', $data['purpose'])->where('topic', $data['topic'] ?? null)->where('contact_phone', $data['contact_phone'])->whereRaw('lower(church) = ?', [mb_strtolower($data['church'])])->exists()) {
            $this->refuse('church', __('This request is already waiting. KDTC will contact you.'));
        }
        $row = PartnerApplication::create($data);
        $row->update(['number' => ($training ? 'KDTC-T-' : 'KDTC-P-').str_pad((string) $row->id, 3, '0', STR_PAD_LEFT)]);
        $what = "{$row->church}, {$row->region} ({$row->number})";
        $training ? Notice::send(User::office(null), "Training requested, {$row->topic}: $what", "Ombi la mafunzo, {$row->topic}: $what", 'partners', 'partner_new')
            : Notice::send(User::office(null), "A church or organisation asks to be a partner: $what", "Kanisa au taasisi inaomba ushirika: $what", 'partners', 'partner_new');

        return ['number' => $row->number];
    }

    public function index()
    {
        return ['rows' => PartnerApplication::with('decider:id,name')->orderByRaw("status <> 'pending'")->latest('id')->limit(300)->get()
            ->map(fn (PartnerApplication $p) => collect($p->getAttributes())->except(['logo', 'equipment', 'decided_by', 'updated_at'])->all() + ['has_logo' => (bool) $p->logo, 'equipment' => $p->equipment, 'decider' => $p->decider?->name, 'date' => $p->created_at->toDateString(), 'decided' => $p->decided_at?->toDateString()])];
    }

    /** Creates the centre, so members can choose it when they register. */
    public function approve(Request $request, PartnerApplication $partner, Emails $emails)
    {
        if ($partner->isTraining()) {
            return $this->approveTraining($request, $partner, $emails);
        }
        $data = $request->validate(['centre' => 'required|string|max:120', 'is_open' => 'required|boolean', 'note' => 'nullable|string|max:500', 'show' => 'boolean']);
        DB::transaction(function () use ($request, $partner, $data) {
            $row = PartnerApplication::lockForUpdate()->findOrFail($partner->id);
            abort_unless($row->status === 'pending', 409, __('Already handled.'));
            $centre = Centre::create(['name' => $data['centre'], 'church' => $row->church, 'region' => $row->region, 'contact' => mb_strimwidth($row->contact_name.', '.$row->contact_phone, 0, 160), 'is_open' => $data['is_open'],
                'on_public_page' => $data['show'] ?? false, 'logo' => $row->logo, 'logo_version' => $row->logo ? now()->getTimestampMs() : null, 'place' => mb_strimwidth(implode(', ', array_unique([$row->district, $row->region])), 0, 160), 'kind' => $row->kind, 'umbrella' => $row->umbrella, 'umbrella_name' => $row->umbrella_name, 'partner_since' => now()->toDateString(), 'church_members' => $row->members, 'website' => $row->website]);
            $row->update(['status' => 'approved', 'note' => $data['note'] ?? null, 'centre_id' => $centre->id, 'decided_by' => $request->user()->id, 'decided_at' => now()]);
        });
        AuditEntry::record('Approved partner church', $partner->church);
        $this->answer($emails, $partner, "Your church, {$partner->church}, is now a KDTC partner centre. We will contact you about the next steps.", "Kanisa lako, {$partner->church}, limekubaliwa kuwa kituo mshirika cha KDTC. Tutawasiliana nawe kuhusu hatua zinazofuata.", $data['note'] ?? null);

        return $this->done(__('Approved. The centre was added.'));
    }

    /** A training has no centre. The answer says when and how it will be held. */
    private function approveTraining(Request $request, PartnerApplication $partner, Emails $emails)
    {
        $data = $request->validate(['note' => 'nullable|string|max:500']);
        abort_unless($partner->status === 'pending', 409, __('Already handled.'));
        $partner->update(['status' => 'approved', 'note' => $data['note'] ?? null, 'decided_by' => $request->user()->id, 'decided_at' => now()]);
        AuditEntry::record('Approved training request', $partner->church.': '.$partner->topic);
        $this->answer($emails, $partner, "KDTC accepted the training request of {$partner->church}: {$partner->topic}. We will contact you to agree on the arrangements.", "KDTC imekubali ombi la mafunzo la {$partner->church}: {$partner->topic}. Tutawasiliana nawe ili tukubaliane maandalizi.", $data['note'] ?? null);

        return $this->done(__('Approved'));
    }

    /** The logo that came with the application. */
    public function logo(PartnerApplication $partner)
    {
        abort_unless($partner->logo, 404);

        return response(base64_decode($partner->logo), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=300']);
    }

    public function decline(Request $request, PartnerApplication $partner, Emails $emails)
    {
        $data = $request->validate(['note' => 'required|string|max:500']);
        abort_unless($partner->status === 'pending', 409, __('Already handled.'));
        $partner->update($data + ['status' => 'declined', 'decided_by' => $request->user()->id, 'decided_at' => now()]);
        AuditEntry::record('Declined partner church', $partner->church);
        $this->answer($emails, $partner, "KDTC could not accept the application of {$partner->church} at this time.", "KDTC haikuweza kukubali ombi la {$partner->church} kwa sasa.", $data['note']);

        return $this->done(__('Declined'));
    }

    /** For example when the church asks for its details to be deleted. The centre, if there is one, stays. */
    public function destroy(PartnerApplication $partner)
    {
        abort_if($partner->status === 'pending', 409, __('Answer this application first.'));
        AuditEntry::record('Deleted partner application', $partner->church);
        $partner->delete();

        return $this->done(__('Removed'));
    }

    private function answer(Emails $emails, PartnerApplication $p, string $en, string $sw, ?string $note): void
    {
        if ($p->contact_email) {
            $emails->outsider($p->contact_email, $p->contact_name, 'partner_answer', ['sw' => trim("$sw $note"), 'en' => trim("$en $note"), 'page' => '/']);
        }
    }
}
