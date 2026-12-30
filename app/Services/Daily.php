<?php

namespace App\Services;

use App\Models\LoginRecord;
use App\Models\Pledge;
use App\Models\Notice;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * What the system does by itself once a day: reminds of pledges, duties, discipleship and home groups (Reminders), sends the monthly report, and makes a backup.
 * There is no timer on the server: the first visit of the day starts it, after the answer was sent (see ClassClock). On a server with
 * a timer, run "php artisan kdtc:daily" each night. Doing it twice does no harm.
 */
class Daily
{
    public function __construct(private Backups $backups, private FinancialStatement $statement, private Emails $emails, private Sms $sms) {}

    public function setting(): array { return Setting::read('daily', ['pledge_days' => 7, 'monthly' => true, 'backup' => true]); }

    public function run(bool $again = false): void
    {
        if (! $again && ! Cache::add('daily-work-'.now()->toDateString(), true, now()->endOfDay())) {
            return;
        }
        ignore_user_abort(true);
        set_time_limit(300);
        $s = $this->setting();
        foreach ([fn () => LoginRecord::where('created_at', '<', now()->subDays(LoginRecord::DAYS))->delete(), fn () => $s['pledge_days'] && $this->pledges((int) $s['pledge_days']), fn () => app(ClassTest::class)->tellOpened(), fn () => app(Reminders::class)->run(), fn () => $s['monthly'] && $this->monthly(), fn () => $this->emails->flush(), fn () => $s['backup'] && $this->backups->daily(), fn () => $this->emails->flush()] as $step) {
            rescue($step);   // one that fails must not stop the others
        }
    }

    /** Once for each pledge, before its day. A payment that waits for the treasurer counts as paid here. */
    private function pledges(int $days): void
    {
        $rows = Pledge::with('user', 'fund')->where('cancelled', false)->whereNull('reminded_on')->whereBetween('due_on', [now()->toDateString(), now()->addDays($days)->toDateString()])->limit(300)->get();
        foreach ($rows as $p) {
            $left = $p->amount - $p->paid() - $p->waiting();
            if ($left <= 0 || ! $p->user?->isActive() || ! Pledge::whereKey($p->id)->whereNull('reminded_on')->update(['reminded_on' => now()->toDateString()])) {
                continue;
            }
            $day = Carbon::parse($p->due_on)->format('d/m/Y');
            $sum = number_format($left);
            $sw = "Ahadi yako ya {$p->fund->name_sw} inafika $day. Imebaki TZS $sum.";
            Notice::send($p->user_id, 'Your pledge to '.($p->fund->name_en ?: $p->fund->name_sw)." is due on $day. TZS $sum is left.", $sw, 'my-contributions', 'pledge_due', self: true);
            if ($this->sms->setting()['reminders'] && $this->sms->ready()) {
                $this->sms->send($p->user, "KDTC: $sw Asante.", 'pledge_due');
            }
        }
    }

    /** In the first week of a month, last month's totals to those who see the money. */
    private function monthly(): void
    {
        $month = now()->subMonthNoOverflow();
        if (now()->day > 7 || (Setting::read('monthly_sent', ['month' => null])['month']) === $month->format('Y-m')) {
            return;
        }
        Setting::updateOrCreate(['key' => 'monthly_sent'], ['value' => ['month' => $month->format('Y-m')]]);
        $r = $this->statement->build('month', $month->year, $month->month);
        [$in, $out, $left] = array_map(fn ($k) => 'TZS '.number_format($r[$k]), ['income', 'spent', 'closing']);
        $name = $month->format('m/Y');
        Notice::send(User::office('finance_see'), "Financial report of $name. Income $in, spending $out, balance $left.", "Ripoti ya fedha ya $name. Mapato $in, matumizi $out, salio $left.", 'statement', 'monthly', self: true);
    }
}
