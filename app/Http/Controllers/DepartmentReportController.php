<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Department;
use App\Models\DepartmentReport;
use App\Models\Notice;
use App\Models\PeriodReport;
use App\Models\User;
use App\Services\FinancialStatement;
use App\Services\OrganisationReport;
use Illuminate\Http\Request;

/** The leader of a department writes its part of the KDTC report. The figures come from the system; the words from the leader. */
class DepartmentReportController extends OrganisationReportController
{
    public function mine(Request $request, OrganisationReport $report, FinancialStatement $statement)
    {
        $key = $this->key($request);
        $department = $this->department($request);
        $row = DepartmentReport::where($key)->where('department_id', $department->id)->first();
        [$from, $to] = $statement->period(...array_values($key));

        return $key + ['department' => $department->only(['id', 'name_sw', 'name_en']), 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'figures' => $report->department($department, $from, $to),
            'texts' => $row?->texts ?: (object) [], 'sent' => $row?->sent_at?->toDateString(), 'written_by' => $row?->written_by, 'note' => $row?->note, 'closed' => $this->closed($key)];
    }

    public function write(Request $request)
    {
        $key = $this->key($request);
        $department = $this->department($request);
        abort_if($this->closed($key), 409, __('The KDTC report of this period is already completed.'));
        $data = $request->validate(['send' => 'required|boolean', 'texts' => 'required|array:'.implode(',', DepartmentReport::FIELDS)] + collect(DepartmentReport::FIELDS)->mapWithKeys(fn ($f) => ["texts.$f" => 'nullable|string|max:4000'])->all());
        $texts = array_filter($data['texts'], 'filled');
        if ($data['send'] && ! isset($texts['work'])) {
            $this->refuse('texts.work', __('Write what the department did before sending.'));
        }
        $row = DepartmentReport::firstOrNew($key + ['department_id' => $department->id]);
        // Once sent, a correction stays sent.
        $first = $data['send'] && ! $row->sent_at;
        $row->fill(['texts' => $texts, 'user_id' => $request->user()->id, 'written_by' => $request->user()->name] + ($first ? ['sent_at' => now(), 'note' => null] : []))->save();
        if ($first) {
            AuditEntry::record('Sent department report', $department->name_sw.', '.$this->label($key));
            Notice::send([...User::office(null), ...User::allowed('report')->pluck('id')], "Department report received: {$department->name_en}, {$this->label($key)}", "Ripoti ya idara imepokelewa: {$department->name_sw}, {$this->label($key)}", 'kdtc-report', 'report');
        }

        return $this->done($first ? __('Sent. It is now part of the KDTC report.') : __('Saved'));
    }

    /** Which departments have written, for those who prepare the KDTC report. */
    public function board(Request $request)
    {
        $key = $this->key($request);
        $rows = DepartmentReport::where($key)->get()->keyBy('department_id');
        $leaders = $this->leaders();

        return ['rows' => Department::orderBy('id')->get()->map(fn ($d) => $d->only(['id', 'name_sw', 'name_en']) + ['leaders' => ($leaders[$d->id] ?? collect())->pluck('name')->values(),
            'state' => ! isset($rows[$d->id]) ? 'none' : ($rows[$d->id]->sent_at ? 'sent' : 'draft'), 'sent' => $rows[$d->id]->sent_at ?? null ? $rows[$d->id]->sent_at->toDateString() : null, 'written_by' => $rows[$d->id]->written_by ?? null])];
    }

    public function remind(Request $request)
    {
        $key = $this->key($request);
        abort_if($this->closed($key), 409, __('The KDTC report of this period is already completed.'));
        $sent = DepartmentReport::where($key)->whereNotNull('sent_at')->pluck('department_id');
        $ids = $this->leaders()->except($sent->all())->flatten()->pluck('id');
        abort_if($ids->isEmpty(), 409, __('Every department with a leader has sent its report.'));
        Notice::send($ids, "Please write your department's report, {$this->label($key)}.", "Tafadhali andika ripoti ya idara yako, {$this->label($key)}.", 'department-report', 'task', true);

        return $this->done(__('Reminder sent to :n leaders.', ['n' => $ids->count()]));
    }

    /** Back to the leader, with the reason. It leaves the KDTC report until it is sent again. */
    public function giveBack(Request $request)
    {
        $key = $this->key($request);
        abort_if($this->closed($key), 409, __('The KDTC report of this period is already completed.'));
        $data = $request->validate(['department_id' => 'required|integer', 'note' => 'required|string|max:500']);
        $row = DepartmentReport::with('department')->where($key)->where('department_id', $data['department_id'])->whereNotNull('sent_at')->firstOrFail();
        $row->update(['sent_at' => null, 'note' => $data['note']]);
        AuditEntry::record('Gave back department report', $row->department->name_sw.', '.$this->label($key));
        Notice::send($row->user_id, "Your department's report needs a correction: {$data['note']}", "Ripoti ya idara yako inahitaji marekebisho: {$data['note']}", 'department-report', 'task');

        return $this->done(__('Given back to the leader'));
    }

    /** Leaders of each department who may write. */
    private function leaders()
    {
        return User::active()->whereNotNull('department_id')->whereIn('id', User::allowed('department')->select('id'))->get(['id', 'name', 'department_id'])->toBase()->groupBy('department_id');
    }

    private function closed(array $key): bool { return PeriodReport::where($key)->whereNotNull('completed_on')->exists(); }

    /** An administrator may write for any department, a leader only for their own. */
    private function department(Request $request): Department
    {
        $me = $request->user();
        abort_unless($me->isAdmin() || ($me->may('department') && $me->department_id), 403);

        return Department::findOrFail($me->isAdmin() ? $request->integer('department_id') ?: ($me->department_id ?? Department::orderBy('id')->value('id')) : $me->department_id);
    }
}
