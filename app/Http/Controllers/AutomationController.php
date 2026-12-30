<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Backup;
use App\Models\Setting;
use App\Services\Backups;
use App\Services\Daily;
use Illuminate\Http\Request;

/** What the system does by itself, and its backups. Administrators only (see routes/web.php). */
class AutomationController extends Controller
{
    public function index(Daily $daily)
    {
        return [
            'daily' => $daily->setting(),
            'backups' => Backup::latest('id')->limit(40)->get()->map(fn ($b) => $b->only(['id', 'place', 'bytes', 'records', 'ok', 'problem']) + ['at' => $b->created_at->format('Y-m-d H:i')]),
        ];
    }

    public function save(Request $request)
    {
        $data = $request->validate(['pledge_days' => 'required|integer|min:0|max:60', 'monthly' => 'required|boolean', 'backup' => 'required|boolean']);
        Setting::updateOrCreate(['key' => 'daily'], ['value' => $data]);
        AuditEntry::record('Set automatic work');

        return $this->done(__('Saved'));
    }

    public function backup(Backups $backups)
    {
        set_time_limit(300);
        $row = $backups->make();
        AuditEntry::record('Made a backup');
        abort_unless($row->ok, 502, __('The backup was not made: :why', ['why' => $row->problem]));

        return $this->done(__('Backup made and checked: :n records.', ['n' => number_format($row->records)]));
    }

    public function download(Backup $backup, Backups $backups)
    {
        abort_unless($backup->ok, 404);
        AuditEntry::record('Downloaded a backup', $backup->created_at->format('Y-m-d H:i'));

        return ($link = $backups->link($backup)) ? redirect()->away($link) : response()->download($backups->disk($backup));
    }
}
