<?php

namespace App\Services;

use App\Models\CallingAssessment;
use App\Models\Contribution;
use App\Models\PaperSignature;
use App\Models\StudyClass;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Reports that are signed on the screen before they are downloaded. A signature belongs to the figures that were read: when a
 * figure changes afterwards, it no longer stands on the report and the person signs again.
 */
class Papers
{
    public const PLACES = ['prepared' => ['Imeandaliwa na', 'Prepared by'], 'checked' => ['Imekaguliwa na', 'Checked by'], 'approved' => ['Imeidhinishwa na', 'Approved by'],
        'member' => ['Mwanachama', 'Member'], 'mentor' => ['Kiongozi au mshauri', 'Leader or mentor'], 'received' => ['Imepokelewa na', 'Received by']];

    /** The kinds that are about one thing, found by its id. */
    public const ONE = ['calling', 'receipt'];

    public function __construct(private FinancialStatement $statement, private Accounting $books, private Analytics $analytics, private Improvement $improvement, private ClassTest $tests) {}

    /**
     * Who may sign each kind. Money: the treasurer and administrators. Analytics: whoever may open those sections. A calling: the member,
     * once the result is open, and the leaders who may see it. $about comes from about().
     */
    public static function may(User $user, string $kind, array $sections = [], mixed $about = null): bool
    {
        return match ($kind) {
            'statement', 'accounting' => $user->keepsBooks(),
            'comparison' => $user->managesClasses(),
            'analytics' => $sections && ! in_array('mine', $sections, true) && ! array_diff($sections, Analytics::open($user)),
            'calling' => $about->user_id === $user->id ? $about->is_open || app(CallingGift::class)->opened($user) : $user->seesGiftings() && ($user->may('giftings_all') || $about->user?->department_id === $user->department_id),
            'giftings' => $user->seesGiftings() && self::scope($user) === $about,
            'receipt' => $user->keepsBooks() && $about->user_id !== $user->id,   // as when confirming: not one's own
            default => false,
        };
    }

    /** Who may see the signatures without signing: the member whose receipt it is. */
    public static function sees(User $user, string $kind, mixed $about): bool { return $kind === 'receipt' && $about->user_id === $user->id; }

    /** What this person may sign as. @return array<int, string> */
    public static function places(User $user, string $kind, mixed $about): array
    {
        return match ($kind) {
            'calling' => [$about->user_id === $user->id ? 'member' : 'mentor'],
            'receipt' => ['received'],
            default => ['prepared', 'checked', 'approved'],
        };
    }

    /** What the paper is about, for the rules above: one result, one gift, or the members a leader sees (all, or a department). */
    public function about(string $kind, array $q, User $me): mixed
    {
        return match ($kind) {
            'calling' => CallingAssessment::with('user')->findOrFail($q['id']),
            'receipt' => Contribution::where('status', 'confirmed')->findOrFail($q['id']),
            'giftings' => self::scope($me),
            default => null,
        };
    }

    public static function scope(User $user): string { return $user->may('giftings_all') ? 'all' : (string) $user->department_id; }

    // ---------- Which report it is: [ref, stamp] ----------

    public function ofCalling(CallingAssessment $a): array
    {
        $scores = $a->category_scores;
        ksort($scores);

        return ["calling-$a->id", $this->stamp([$a->top_primary, $a->top_secondary, $scores, $a->heart_tags, $a->ability_tags, $a->experience_tags])];
    }

    /** The latest result of each member in it. */
    public function ofGiftings(string $scope): array
    {
        $users = User::active()->when($scope !== 'all', fn ($q) => $q->where('department_id', $scope))->pluck('id');
        $last = CallingAssessment::whereIn('user_id', $users)->orderBy('completed_at')->orderBy('id')->get()->keyBy('user_id')->sortKeys();

        return ["giftings-$scope", $this->stamp($last->map(fn ($a) => [$a->id, $a->top_primary, $a->top_secondary, $a->heart_tags])->values()->all())];
    }

    public function ofReceipt(Contribution $c): array { return ["receipt-$c->id", $this->stamp([$c->receipt_no, (int) $c->amount, (int) $c->fund_id, (string) $c->reference])]; }


    /** @param array $s from FinancialStatement */
    public function ofStatement(array $s): array
    {
        $s = json_decode(json_encode($s), true);

        return ["{$s['from']}_{$s['to']}", $this->stamp([$s['opening'], $s['income'], $s['spent'], $s['closing'], array_map(fn ($f) => [$f['id'], $f['opening'], $f['in'], $f['out']], $s['funds']), array_map(fn ($p) => [$p['id'], $p['out']], $s['projects']), array_map(fn ($a) => [$a['id'], $a['opening'], $a['in'], $a['out'], $a['moved']], $s['accounts'])])];
    }

    /** @param array $a from Accounting: one signature stands under all three statements */
    public function ofAccounting(array $a): array
    {
        return ["{$a['from']}_{$a['to']}", $this->stamp(array_map(fn ($part) => array_map(fn ($r) => [$r['kind'], $r['now']], array_values(array_filter($a[$part], fn ($r) => $r['now']))), Accounting::STATEMENTS))];
    }

    /** @param array<string, array> $parts the sections, as they are in the file */
    public function ofAnalytics(array $parts): array
    {
        ksort($parts);
        $first = reset($parts);

        return ["{$first['from']}_{$first['to']}_".substr(md5(implode(',', array_keys($parts))), 0, 12), $this->stamp($parts)];
    }

    public function ofClass(StudyClass $class): array { return ["class-$class->id", $this->stamp($this->improvement->report($class, $this->tests->lessons($class)))]; }

    /** Through JSON, so that a figure read from the database and one worked out are the same. */
    private function stamp(array $figures): string { return hash('sha256', json_encode(json_decode(json_encode($figures), true))); }

    // ---------- The signatures ----------

    /** Those that still hold, in the order: prepared, checked, approved. */
    public function signed(string $kind, array $paper): array
    {
        [$ref, $stamp] = $paper;
        $order = array_flip(array_keys(self::PLACES));

        return PaperSignature::where(['kind' => $kind, 'ref' => $ref, 'stamp' => $stamp])->orderBy('id')->get()->sortBy(fn ($s) => $order[$s->place])->values()->map(fn (PaperSignature $s) => ['id' => $s->id, 'place' => $s->place, 'user_id' => $s->user_id, 'name' => $s->name,
            'role_sw' => self::PLACES[$s->place][0].($s->title_sw ? " ({$s->title_sw})" : ''), 'role_en' => self::PLACES[$s->place][1].($s->title_en ? " ({$s->title_en})" : ''), 'signed' => $s->signed_at->toDateString(), 'image' => 'data:image/png;base64,'.$s->image])->all();
    }

    /** Signed before, by people whose signature fell away because the figures changed. */
    public function fallen(string $kind, array $paper): array { return PaperSignature::where(['kind' => $kind, 'ref' => $paper[0]])->where('stamp', '!=', $paper[1])->pluck('name')->all(); }

    /** @return array{0: array, 1: string, 2: string, 3: string, 4: array} paper, its name in Swahili and in English, the page it is on, sections */
    public function find(string $kind, array $q, User $me, mixed $about = null): array
    {
        if ($kind === 'calling') {
            return [$this->ofCalling($about), 'Ripoti ya wito, '.$about->user->name, 'Calling report, '.$about->user->name, 'giftings', []];
        }
        if ($kind === 'giftings') {
            return [$this->ofGiftings($about), 'Ripoti ya vipawa vya wanachama', 'Report of the members’ giftings', 'giftings', []];
        }
        if ($kind === 'receipt') {
            return [$this->ofReceipt($about), "Risiti $about->receipt_no", "Receipt $about->receipt_no", 'finance', []];
        }
        [$from, $to] = [isset($q['from']) ? CarbonImmutable::parse($q['from']) : null, isset($q['to']) ? CarbonImmutable::parse($q['to']) : null];
        $days = fn ($a, $b) => date('d/m/Y', strtotime($a)).' - '.date('d/m/Y', strtotime($b));
        if ($kind === 'statement') {
            $s = $from ? $this->statement->between($from, $to) : $this->statement->all();

            return [$this->ofStatement($s), 'Ripoti ya fedha, '.$days($s['from'], $s['to']), 'Financial report, '.$days($s['from'], $s['to']), 'statement', []];
        }
        if ($kind === 'accounting') {
            $a = $this->books->build($from, $to);

            return [$this->ofAccounting($a), 'Taarifa za uhasibu, '.$days($a['from'], $a['to']), 'Accounting statements, '.$days($a['from'], $a['to']), 'accounting', []];
        }
        if ($kind === 'comparison') {
            $class = StudyClass::findOrFail($q['class']);

            return [$this->ofClass($class), 'Ulinganisho wa darasa, '.$class->name, 'Comparison of the class, '.$class->english(), 'class-comparison', []];
        }
        $sections = array_values(array_unique(array_filter(explode(',', $q['sections'] ?? ''))));
        abort_unless($from && $to && $sections && ! array_diff($sections, Analytics::open($me)), 403);
        $parts = [];
        foreach ($sections as $s) {
            $parts[$s] = json_decode(json_encode($this->analytics->build($s, $from, $to, $me)), true);
        }

        return [$this->ofAnalytics($parts), 'Ripoti ya uchambuzi, '.$days($q['from'], $q['to']), 'Analytical report, '.$days($q['from'], $q['to']), 'reports', $sections];
    }
}
