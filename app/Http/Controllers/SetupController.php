<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Centre;
use App\Models\Notice;
use App\Models\Department;
use App\Models\Fund;
use App\Models\Project;
use App\Models\Setting;
use App\Models\WeeklySession;
use App\Services\WeeklySchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Departments, funds, centres and the weekly timetable. Administrators only, except readNotices. */
class SetupController extends Controller
{
    public function saveDepartment(Request $request, ?Department $department = null)
    {
        $data = $this->names($request);
        $department?->exists ? $department->update($data) : Department::create($data);

        return $this->done(__('Saved'));
    }

    public function saveFund(Request $request, ?Fund $fund = null)
    {
        $data = $this->names($request) + $request->validate(['goal' => 'nullable|integer|min:0|max:100000000000', 'is_open' => 'required|boolean', 'is_campaign' => 'required|boolean']);
        $data['goal'] ??= 0;
        if ($data['is_campaign'] && $data['goal'] < 1) {
            $this->refuse('goal', __('The fund on the public page needs a goal.'));
        }
        DB::transaction(function () use ($data, $fund) {
            if ($data['is_campaign']) {
                Fund::where('is_campaign', true)->update(['is_campaign' => false]);
            }
            $fund?->exists ? $fund->update($data) : Fund::create($data);
        });
        AuditEntry::record('Saved fund', $data['name_sw']);

        return $this->done(__('Saved'));
    }

    public function weekly(Request $request, WeeklySession $session, WeeklySchedule $schedule)
    {
        $schedule->changeTime($session, $request->validate(['start_time' => 'required|date_format:H:i'])['start_time']);

        return $this->done(__('Saved'));
    }

    /** The one-time gift that opens the calling result. Zero opens it to everyone. */
    public function callingGift(Request $request)
    {
        $data = $request->validate(['amount' => 'required|integer|min:0|max:10000000', 'fund_id' => ['nullable', 'required_unless:amount,0', Rule::exists('funds', 'id')->where('is_open', true)], 'how' => 'nullable|required_unless:amount,0|string|max:500']);
        Setting::updateOrCreate(['key' => 'calling'], ['value' => ['amount' => (int) $data['amount'], 'fund_id' => isset($data['fund_id']) ? (int) $data['fund_id'] : null, 'how' => $data['how'] ?? '']]);
        AuditEntry::record('Set the calling gift', 'TZS '.number_format($data['amount']));

        return $this->done(__('Saved'));
    }

    public function saveCentre(Request $request, ?Centre $centre = null)
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'church' => 'nullable|string|max:160', 'region' => 'nullable|string|max:60', 'contact' => 'nullable|string|max:160', 'is_open' => 'required|boolean']);
        $centre?->exists ? $centre->update($data) : Centre::create($data);

        return $this->done(__('Saved'));
    }

    public function saveProject(Request $request, ?Project $project = null)
    {
        $data = $this->names($request) + $request->validate(['nature' => ['required', Rule::in(Project::NATURES)], 'fund_id' => 'required|exists:funds,id', 'budget' => 'nullable|integer|min:0|max:100000000000', 'starts_on' => 'nullable|date_format:Y-m-d', 'ends_on' => 'nullable|date_format:Y-m-d', 'is_open' => 'required|boolean']);
        $data['budget'] ??= 0;
        $project?->exists ? $project->update($data) : Project::create($data);
        AuditEntry::record('Saved project', $data['name_sw']);

        return $this->done(__('Saved'));
    }

    /** Any member: marks their own notices as read. */
    public function readNotices(Request $request)
    {
        Notice::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return $this->done();
    }

    private function names(Request $request): array
    {
        $data = $request->validate(['name_sw' => 'required|string|max:120', 'name_en' => 'nullable|string|max:120']);
        $data['name_en'] = $data['name_en'] ?? $data['name_sw'];

        return $data;
    }
}
