<?php

namespace App\Http\Controllers;

use App\Support\Choices;
use App\Models\AuditEntry;
use App\Models\Centre;
use App\Models\PartnerApplication;
use App\Models\StudyClass;
use App\Models\User;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Partner churches as visitors see them: logo, a few words and what KDTC has done there. The rows are centres. */
class PartnerPageController extends Controller
{
    private const FIELDS = ['id', 'name', 'church', 'region', 'place', 'partner_since', 'church_members', 'about_sw', 'about_en', 'quote_sw', 'quote_en', 'quote_by', 'website', 'trained_before', 'graduated_before', 'on_public_page', 'logo_version', 'kind', 'umbrella', 'umbrella_name'];

    public function index()
    {
        $rows = $this->rows(true)->map(fn ($c) => array_diff_key($c, array_flip(['trained_before', 'graduated_before', 'on_public_page', 'logo_version'])));

        return ['partners' => $rows, 'total' => ['trained' => $rows->sum('trained'), 'graduated' => $rows->sum('graduated')]];
    }

    public function all() { return ['partners' => $this->rows(false)]; }

    public function update(Request $request, Centre $centre)
    {
        $data = $request->validate(['church' => 'required|string|max:160', 'place' => 'nullable|string|max:160', 'partner_since' => 'nullable|date_format:Y-m-d|before_or_equal:today', 'church_members' => 'nullable|integer|min:1|max:1000000',
            'about_sw' => 'nullable|string|max:600', 'about_en' => 'nullable|string|max:600', 'quote_sw' => 'nullable|string|max:400', 'quote_en' => 'nullable|string|max:400', 'quote_by' => 'nullable|required_with:quote_sw,quote_en|string|max:160', 'website' => 'nullable|url:http,https|max:190',
            'trained_before' => 'required|integer|min:0|max:1000000', 'graduated_before' => 'required|integer|min:0|max:1000000|lte:trained_before', 'on_public_page' => 'required|boolean', 'kind' => 'sometimes|in:church,organisation', 'umbrella' => ['nullable', Rule::in(Choices::open('umbrellas', $centre->umbrella))], 'umbrella_name' => 'nullable|required_if:umbrella,other|string|max:120', 'image' => 'nullable|string|max:300000', 'no_logo' => 'boolean']);
        $change = array_diff_key($data, ['image' => 1, 'no_logo' => 1]);
        if (filled($data['image'] ?? null)) {
            $change += ['logo' => Picture::jpeg($data['image']) ?? $this->refuse('image', __('This picture cannot be used. Choose another one.')), 'logo_version' => now()->getTimestampMs()];
        } elseif ($data['no_logo'] ?? false) {
            $change += ['logo' => null, 'logo_version' => null];
        }
        $centre->update($change);
        AuditEntry::record('Changed a partner church on the public page', $centre->church);

        return $this->done(__('Saved'));
    }

    public function logo(Request $request, Centre $centre)
    {
        abort_unless($centre->logo && ($centre->on_public_page || $request->user()?->isAdmin()), 404);

        return response(base64_decode($centre->logo), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => ($centre->on_public_page ? 'public' : 'private').', max-age=86400']);
    }

    /** Trained: took at least one class. Graduated: took enough of them. Counted from people in the centre's classes and those who belong to it. */
    public function rows(bool $public)
    {
        $centres = Centre::when($public, fn ($q) => $q->where('on_public_page', true))->whereNotNull('church')->orderBy('partner_since')->orderBy('id')->get(self::FIELDS);
        $people = User::active()->whereNotNull('centre_id')->get(['id', 'centre_id'])->map(fn ($u) => [$u->centre_id, $u->id])
            ->concat(DB::table('study_class_user')->join('study_classes', 'study_classes.id', '=', 'study_class_id')->whereNotNull('centre_id')->get(['centre_id', 'user_id'])->map(fn ($r) => [$r->centre_id, $r->user_id]))
            ->groupBy(0)->map(fn ($rows) => $rows->pluck(1)->unique());
        $done = User::active()->whereIn('id', $people->flatten()->unique())->get(['id', 'weeks_completed', 'completed_on'])->keyBy('id');
        $classes = StudyClass::whereNotNull('centre_id')->selectRaw('centre_id, count(*) as n')->groupBy('centre_id')->pluck('n', 'centre_id');

        return $centres->map(function (Centre $c) use ($people, $done, $classes) {
            $mine = ($people[$c->id] ?? collect())->map(fn ($id) => $done[$id] ?? null)->filter();

            return $c->only(self::FIELDS) + ['logo' => $c->logo_version ? "/photos/partners/{$c->id}?v={$c->logo_version}" : null, 'classes' => (int) ($classes[$c->id] ?? 0),
                'trained' => $c->trained_before + $mine->filter(fn ($u) => $u->weeks_completed > 0 || $u->completed_on)->count(), 'graduated' => $c->graduated_before + $mine->whereNotNull('completed_on')->count()];
        })->toBase();
    }
}
