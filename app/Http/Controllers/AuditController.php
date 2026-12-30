<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use Illuminate\Http\Request;

/** What was done in the app, newest first, for administrators. */
class AuditController extends Controller
{
    private const PAGE = 40;

    public function index(Request $request)
    {
        $request->validate(['kind' => 'nullable|string|max:20', 'q' => 'nullable|string|max:80', 'before' => 'nullable|integer']);
        // The kind and the translated words are worked out here, so they are looked for among the different actions there are.
        $actions = fn (callable $fits) => AuditEntry::distinct()->pluck('action')->filter($fits)->values();
        $rows = $this->within(AuditEntry::with('user:id,name'), $request, 'created_at', true)->latest('id')
            ->when($request->before, fn ($w, $id) => $w->where('id', '<', $id))
            ->when($request->kind, fn ($w, $kind) => $w->whereIn('action', $actions(fn ($a) => AuditEntry::kind($a) === $kind)))
            ->when($request->q, function ($w, $q) use ($actions) {
                $q = mb_strtolower($q);
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%';
                $w->where(fn ($w) => $w->whereRaw("lower(subject) like ? escape '!'", [$like])->orWhereIn('action', $actions(fn ($a) => str_contains(mb_strtolower($this->words($a)), $q)))
                    ->orWhereHas('user', fn ($u) => $u->whereRaw("lower(name) like ? escape '!'", [$like])));
            })->limit(self::PAGE + 1)->get();

        return ['rows' => $rows->take(self::PAGE)->map(fn ($a) => ['id' => $a->id, 'kind' => AuditEntry::kind($a->action), 'gone' => (bool) preg_match('/^(Deleted|Declined|Voided|Suspended|Removed|Ended|Withdrew)/', $a->action),
            // the list of sections in brackets says nothing to a reader
            'action' => $this->words($a->action), 'subject' => $a->action === 'Downloaded analytics' ? preg_replace('/ \(.*$/', '', $a->subject) : $a->subject,
            'by' => $a->user?->name, 'day' => $a->created_at->toDateString(), 'time' => $a->created_at->format('H:i')])->values(), 'more' => $rows->count() > self::PAGE];
    }

    /** The action in the reader's language. Changes made under "All records" are written as "Deleted: Contributions". */
    private function words(string $action): string
    {
        if (app()->getLocale() === 'sw' && preg_match('/^(Deleted for ever|Deleted|Corrected|Put back|Activated|Suspended): (.+)$/', $action, $m)) {
            return __($m[1]).': '.(collect(config('records'))->first(fn ($r) => is_array($r) && ($r['en'] ?? null) === $m[2])['sw'] ?? $m[2]);
        }

        return __($action);
    }
}
