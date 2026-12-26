<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Department;
use App\Models\Fund;
use App\Models\WeeklySession;
use App\Services\WeeklySchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Departments, funds and the weekly timetable. Administrators only. */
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

    private function names(Request $request): array
    {
        $data = $request->validate(['name_sw' => 'required|string|max:120', 'name_en' => 'nullable|string|max:120']);
        $data['name_en'] = $data['name_en'] ?? $data['name_sw'];

        return $data;
    }
}
