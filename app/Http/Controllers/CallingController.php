<?php

namespace App\Http\Controllers;

use App\Support\Choices;
use App\Documents\CallingDocument;
use App\Models\AuditEntry;
use App\Models\CallingAssessment;
use App\Models\Department;
use App\Models\Notice;
use App\Models\PaperSignature;
use App\Models\User;
use App\Services\CallingGift;
use App\Services\CallingSample;
use App\Services\Papers;
use App\Services\CallingScore;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Biblical calling discovery. Words and questions: config/calling.php. */
class CallingController extends Controller
{
    private const TAGS = ['heart' => 'heart_tags', 'abilities' => 'ability_tags', 'experiences' => 'experience_tags'];

    public function __construct(private CallingGift $gift, private CallingSample $sample, private Papers $papers) {}

    public function index(Request $request)
    {
        $me = $request->user();
        $mine = CallingAssessment::where('user_id', $me->id)->latest('completed_at')->latest('id')->get();
        $opened = $this->gift->opened($me);
        $sample = $this->sample->member();
        // Until the gift is given only the name of the first area goes out; the rest stays on the server.
        $full = $opened || $mine->contains('is_open', true) ? array_keys(config('calling.categories')) : [$sample['result']['primary'], $sample['result']['secondary']];

        return ['categories' => collect(config('calling.categories'))->map(fn ($c, $k) => in_array($k, $full, true) ? $c : collect($c)->only(['title', 'verse', 'instinct'])), 'tags' => Choices::tags()] + [
            'sample' => $sample,
            'gift' => ['open' => $opened, 'amount' => $this->gift->amount(), 'pending' => ! $opened && $this->gift->given($me, 'pending')] + collect($this->gift->setting())->only(['fund_id', 'how'])->all(),
            'questions' => collect(config('calling.questions'))->map(fn ($q, $id) => ['id' => $id, 'text' => collect($q)->only(['sw', 'en'])])->values(),
            'limits' => config('calling.limits'),
            'mine' => $mine->map(fn ($a) => $opened || $a->is_open ? $this->row($a) + ['signed' => $this->signed($a)] : collect($this->row($a))->only(['id', 'date', 'primary'])->all() + ['locked' => true]),
        ];
    }

    public function store(Request $request, CallingScore $score)
    {
        $rules = ['answers' => 'required|array'];
        foreach (array_keys(config('calling.questions')) as $id) {
            $rules["answers.$id"] = 'required|integer|min:1|max:5';
        }
        foreach (config('calling.limits') as $group => $limit) {
            $rules[$group] = "present|array|max:$limit";
            $rules["$group.*"] = ['string', 'distinct', Rule::in(Choices::open($group))];
        }
        $data = $request->validate($rules, ['answers.*.required' => __('Please answer every statement.')]);
        $answers = array_map('intval', array_intersect_key($data['answers'], config('calling.questions')));
        $scores = $score->rank($answers);
        [$primary, $secondary] = array_keys($scores);
        CallingAssessment::create(['user_id' => $request->user()->id, 'raw_answers' => $answers, 'category_scores' => $scores, 'top_primary' => $primary, 'top_secondary' => $secondary, 'completed_at' => now(), 'is_open' => $this->gift->amount() === 0]
            + collect(self::TAGS)->mapWithKeys(fn ($column, $group) => [$column => array_values($data[$group])])->all());

        return $this->done(__('Saved'));
    }

    public function destroy(Request $request, CallingAssessment $assessment)
    {
        abort_unless($assessment->user_id === $request->user()->id, 404);
        PaperSignature::where(['kind' => 'calling', 'ref' => "calling-$assessment->id"])->delete();
        $assessment->delete();

        return $this->done(__('Removed'));
    }

    /** Each member's latest result: everyone for administrators, their own department for its leader. */
    public function members(Request $request)
    {
        $me = $request->user();
        abort_unless($me->seesGiftings(), 403);
        if ($request->boolean('sample')) {
            return $this->words() + ['everyone' => $me->may('giftings_all'), 'sample' => true, 'gift' => 0, 'members' => $this->sample->members(), 'missing' => []];
        }
        $users = User::active()->when(! $me->may('giftings_all'), fn ($q) => $q->where('department_id', $me->department_id))->orderBy('name')->get(['id', 'name', 'phone', 'department_id', 'position', 'role', 'status', 'calling_open']);
        $latest = CallingAssessment::whereIn('user_id', $users->pluck('id'))->orderBy('completed_at')->orderBy('id')->get()->keyBy('user_id');
        [$done, $missing] = $users->partition(fn ($u) => isset($latest[$u->id]));

        return $this->words() + [
            'everyone' => $me->may('giftings_all'), 'gift' => $this->gift->amount(),
            // Life experiences can be personal, so only administrators see them.
            'members' => $done->map(fn ($u) => $u->only(['id', 'name', 'phone', 'department_id', 'position']) + ['locked' => ! $latest[$u->id]->is_open && ! $this->gift->opened($u), 'result' => collect($this->row($latest[$u->id]))->except($me->isAdmin() ? [] : ['experiences'])])->values(),
            'missing' => $missing->pluck('name')->values(),
        ];
    }

    /** An administrator opens a member's result without a gift. */
    public function open(Request $request, User $member)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $member->update(['calling_open' => true]);
        AuditEntry::record('Opened calling result for', $member->name);
        Notice::send($member->id, 'Your calling result is open.', 'Matokeo ya wito wako yamefunguliwa.', 'calling', 'calling');

        return $this->done(__('Saved'));
    }

    /** The Word report of one result: the member's own, or a member the leader may see. */
    public function word(Request $request, CallingDocument $document, ?CallingAssessment $assessment = null)
    {
        if (! $assessment?->exists) {
            $sample = $this->sample->member();

            return $this->send(fn ($path) => $document->person($sample['name'], $sample['result'], $path, true), 'KDTC-wito-mfano');
        }
        $me = $request->user();
        $owner = $assessment->user;
        $own = $owner->id === $me->id;
        abort_unless($own || ($me->seesGiftings() && ($me->may('giftings_all') || $owner->department_id === $me->department_id)), 404);
        abort_if($own && ! $assessment->is_open && ! $this->gift->opened($me), 403, __('Give once to open your full result.'));
        $row = $this->row($assessment);
        if (! $own && ! $me->isAdmin()) {
            unset($row['experiences']);
        }

        return $this->send(fn ($path) => $document->person($owner->name, $row, $path, false, $this->signed($assessment)), 'KDTC-wito-'.Str::slug($owner->name));
    }

    /** The Word report of everyone the leader may see. */
    public function overviewWord(Request $request, CallingDocument $document)
    {
        $data = json_decode(json_encode($this->members($request)), true);
        $names = Department::get()->mapWithKeys(fn ($d) => [$d->id => app()->isLocale('sw') ? $d->name_sw : $d->name_en]);
        $rows = array_map(fn ($m) => $m + ['department' => $names[$m['department_id']] ?? null], $data['members']);
        $sample = $data['sample'] ?? false;
        $scope = $request->user()->may('giftings_all') ? 'KDTC' : (string) $names[$request->user()->department_id];
        $signed = $sample ? [] : $this->papers->signed('giftings', $this->papers->ofGiftings(Papers::scope($request->user())));
        AuditEntry::record('Downloaded giftings report', $scope);

        return $this->send(fn ($path) => $document->overview($rows, count($rows) + count($data['missing']), $scope, $path, $sample, $signed), 'KDTC-vipawa'.($sample ? '-mfano' : ''));
    }

    private function signed(CallingAssessment $a): array { return $this->papers->signed('calling', $this->papers->ofCalling($a)); }

    private function send(callable $write, string $name)
    {
        $path = tempnam(sys_get_temp_dir(), 'kdtc');
        $write($path);

        return response()->download($path, "$name.docx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->deleteFileAfterSend();
    }

    private function row(CallingAssessment $a): array
    {
        // A list keeps the order; Postgres sorts the keys of a JSON object its own way.
        $scores = collect(array_keys(config('calling.categories')))->filter(fn ($k) => isset($a->category_scores[$k]))
            ->map(fn ($k) => ['key' => $k, 'percent' => $a->category_scores[$k]])->sortByDesc('percent')->values()->all();

        return ['id' => $a->id, 'date' => $a->completed_at->toDateString(), 'primary' => $a->top_primary, 'secondary' => $a->top_secondary, 'locked' => false, 'scores' => $scores]
            + collect(self::TAGS)->map(fn ($column) => $a->$column)->all();
    }

    private function words(): array
    {
        return ['categories' => config('calling.categories'), 'tags' => Choices::tags()];
    }
}
