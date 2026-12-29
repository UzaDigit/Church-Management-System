<?php

namespace App\Services;

use App\Models\Duty;
use App\Models\HomeGroup;
use App\Models\HomeGroupPlan;
use App\Models\Mentorship;
use App\Models\Notice;
use App\Support\Operating;

/** Once a day (Daily): duties that are near, mentors and disciples who meet or went quiet, and groups whose week nobody has written. */
class Reminders
{
    public function run(): void
    {
        foreach (['regions', 'duties', 'meetings', 'quiet', 'groups', 'places'] as $step) {
            rescue(fn () => $this->$step());
        }
    }

    /** The groups of the regions, in case something was missed when a person was approved. */
    public function regions(): void { app(HomeGroups::class)->run(); }

    /** Two days before, to everyone who has not said no. */
    public function duties(): void
    {
        $rows = Duty::with('activity')->whereNull('reminded_on')->where(fn ($q) => $q->whereNull('answer')->orWhere('answer', 'yes'))
            ->whereHas('activity', fn ($q) => $q->where('cancelled', false)->whereBetween('starts_on', [now()->toDateString(), now()->addDays(2)->toDateString()]))->limit(500)->get();
        foreach ($rows as $d) {
            [$en, $sw] = $d->words();
            $d->update(['reminded_on' => now()->toDateString()]);
            Notice::send($d->user_id, "Remember, you serve: $en.".($d->answer ? '' : ' Say whether you can.'), "Kumbuka, una zamu: $sw.".($d->answer ? '' : ' Jibu kama utaweza.'), 'roster', 'duty', self: true);
        }
    }

    /** The day before they meet, or on the day itself. */
    public function meetings(): void
    {
        $rows = Mentorship::with('mentor', 'disciple')->running()->whereBetween('next_on', [now()->toDateString(), now()->addDay()->toDateString()])->where(fn ($q) => $q->whereNull('reminded_on')->orWhere('reminded_on', '<', now()->subDays(2)->toDateString()))->get();
        foreach ($rows as $m) {
            $m->update(['reminded_on' => now()->toDateString()]);
            $day = date('d/m/Y', strtotime($m->next_on));
            foreach ([[$m->mentor_id, $m->disciple], [$m->disciple_id, $m->mentor]] as [$to, $other]) {
                Notice::send($to, "You meet {$other->name} on $day for discipleship.", "Mnakutana na {$other->name} tarehe $day kwa ulezi wa kiroho.", 'discipleship', 'mentor', self: true);
            }
        }
    }

    /** To the mentor, not more often than the days KDTC allows between meetings. */
    public function quiet(): void
    {
        $days = (int) Operating::get('mentor_quiet');
        $rows = Mentorship::with('disciple')->withMax('meetings', 'met_on')->running()->where(fn ($q) => $q->whereNull('next_on')->orWhere('next_on', '<', now()->toDateString()))
            ->where(fn ($q) => $q->whereNull('reminded_on')->orWhere('reminded_on', '<', now()->subDays($days)->toDateString()))->get();
        foreach ($rows->filter(fn ($m) => $m->isQuiet($m->meetings_max_met_on)) as $m) {
            $m->update(['reminded_on' => now()->toDateString()]);
            Notice::send($m->mentor_id, "No meeting with {$m->disciple->name} was recorded for more than $days days. Call them today.", "Hakuna mkutano uliorekodiwa na {$m->disciple->name} kwa zaidi ya siku $days. Mpigie leo.", 'discipleship', 'mentor', self: true);
        }
    }

    /** The day before a home group meets where it agreed, or on the day itself. */
    public function places(): void
    {
        $rows = HomeGroupPlan::with('group')->whereNotNull('chosen_at')->whereNull('reminded_on')->whereBetween('meets_on', [now()->toDateString(), now()->addDay()->toDateString()])->get();
        foreach ($rows->filter(fn ($p) => $p->group->is_open) as $p) {
            [$en, $sw] = $p->words();
            $p->update(['reminded_on' => now()->toDateString()]);
            Notice::send($p->group->everyone(), "Your group meets. $en.", "Kikundi chako kinakutana. $sw.", 'home-groups', 'group', self: true);
        }
    }

    /** Once for each week that nobody wrote about. */
    public function groups(): void
    {
        foreach (HomeGroup::with('meetings')->where('is_open', true)->get() as $g) {
            $day = $g->lastDay();
            if ($g->isLate() && ($g->reminded_on === null || $g->reminded_on < $day)) {
                $g->update(['reminded_on' => now()->toDateString()]);
                $on = date('d/m/Y', strtotime($day));
                Notice::send([$g->leader_id, $g->assistant_id], "Write who came to {$g->name} on $on.", "Andika waliohudhuria {$g->name} tarehe $on.", 'home-groups', 'group', self: true);
            }
        }
    }
}
