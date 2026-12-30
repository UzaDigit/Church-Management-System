<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Contribution;
use App\Models\Expense;
use App\Models\User;
use App\Support\About;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CSV files that open in Excel. */
class ExportController extends Controller
{
    public function members(Request $request)
    {
        AuditEntry::record('Downloaded member list');

        return self::csv('kdtc-members', ['Name', 'Phone', 'Email', 'Region', 'Church', 'Department', 'Position', 'Role', 'Weeks', 'Status', 'Registered', 'Joined', ...array_column(About::questions(), 'en')],
            $this->within(User::with(['department', 'details']), $request, 'created_at', true)->orderBy('name')->lazy()->map(fn ($u) => [$u->name, $u->phone, $u->email, $u->region, $u->church, $u->department?->name_sw, $u->position, $u->leadership()?->name_sw ?? 'Mwanachama', $u->weeks_completed, $u->status, $u->created_at?->format('Y-m-d H:i'), $u->joined_on, ...array_map(fn ($key) => $u->details?->words($key) ?? '', array_keys(About::questions()))]));
    }

    public function contributions(Request $request)
    {
        AuditEntry::record('Downloaded contributions');

        return self::csv('kdtc-contributions', ['Date', 'Receipt', 'From', 'Fund', 'Amount TZS', 'Method', 'Account', 'Reference', 'Status'],
            $this->within(Contribution::with(['user', 'fund', 'account']), $request, 'paid_on')->orderBy('id')->lazy()->map(fn ($c) => [$c->paid_on, $c->receipt_no, $c->payer(), $c->fund->name_sw, $c->amount, $c->method, $c->account?->name, $c->reference, $c->status]));
    }

    public function expenses(Request $request)
    {
        AuditEntry::record('Downloaded expenses');

        return self::csv('kdtc-expenses', ['Requested', 'Paid', 'Kind', 'Project', 'Department', 'Description', 'Fund', 'Paid from', 'Amount TZS', 'Status', 'Requested by'],
            Expense::with(['user', 'fund', 'department', 'project', 'account'])->when($this->dates($request)[0], fn ($q) => $q->happened(...$this->dates($request)))->orderBy('id')->lazy()->map(fn ($e) => [$e->requested_on, $e->paid_on, $e->category ? \App\Support\Choices::word('expense_kinds', $e->category) : '', $e->project?->name_sw, $e->department->name_sw, $e->description, $e->fund->name_sw, $e->account?->name, $e->amount, $e->status, $e->user?->name]));
    }

    public static function csv(string $name, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, escape: '');
            foreach ($rows as $row) {
                // A leading =, +, - or @ would run as a formula in Excel.
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $row), escape: '');
            }
            fclose($out);
        }, $name.'-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
