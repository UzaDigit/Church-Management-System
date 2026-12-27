<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Backup;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Services\Backups;
use App\Services\Daily;
use App\Services\Sms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/** What the system does by itself, its backups, and SMS. Administrators only (see routes/web.php). */
class AutomationController extends Controller
{
    public function index(Daily $daily, Sms $sms)
    {
        return [
            'daily' => $daily->setting(), 'sms' => $sms->shown(),
            'sent' => SmsMessage::latest('id')->limit(20)->get()->map(fn ($m) => $m->only(['id', 'to', 'event', 'status', 'problem']) + ['at' => $m->created_at->format('Y-m-d H:i')]),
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

    public function sms(Request $request, Sms $sms)
    {
        $data = $request->validate(['on' => 'required|boolean', 'user' => 'nullable|required_if:on,true|string|max:80', 'key' => 'nullable|string|max:300', 'from' => 'nullable|string|max:20', 'limit' => 'required|integer|min:1|max:20000', 'reminders' => 'required|boolean']);
        $old = $sms->setting()['key'];
        if ($data['on'] && ! $old && blank($data['key'] ?? null)) {
            $this->refuse('key', __('Paste the API key.'));
        }
        $data['key'] = filled($data['key'] ?? null) ? Crypt::encryptString(trim($data['key'])) : $old;
        Setting::updateOrCreate(['key' => 'sms'], ['value' => $data]);
        AuditEntry::record('Set up SMS', $data['on'] ? $data['user'] : __('off'));

        return $this->done(__('Saved'));
    }

    public function testSms(Request $request, Sms $sms)
    {
        $why = $sms->send($request->user(), 'KDTC: jaribio la SMS limefanikiwa.', 'test');
        abort_if($why !== null, 502, (string) $why);

        return $this->done(__('Sent to :to', ['to' => $request->user()->phone]));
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
