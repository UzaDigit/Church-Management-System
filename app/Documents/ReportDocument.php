<?php

namespace App\Documents;

/** Turns the KDTC report and the financial report into Word files. The same sections as resources/js/pages/OrganisationReport.vue. */
class ReportDocument
{
    private const MONTHS = ['sw' => ['Januari', 'Februari', 'Machi', 'Aprili', 'Mei', 'Juni', 'Julai', 'Agosti', 'Septemba', 'Oktoba', 'Novemba', 'Desemba'], 'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']];

    private DocxWriter $d;

    // ---------- Words ----------

    private function t(string $en, string $sw): string { return app()->isLocale('sw') ? $sw : $en; }

    private function name(array $row, string $field = 'name'): string { return (string) ($row[$field.'_'.app()->getLocale()] ?? $row[$field.'_sw'] ?? ''); }

    private function money(int|float|null $n): string { return 'TZS '.number_format((float) $n); }

    private function number(int|float $n): string { return $n < 0 ? '('.number_format(abs($n)).')' : number_format($n); }

    private function month(string $value, bool $short = true): string
    {
        $m = self::MONTHS[app()->isLocale('sw') ? 'sw' : 'en'][(int) substr($value, 5, 2) - 1];

        return $short ? mb_substr($m, 0, 3) : $m.' '.substr($value, 0, 4);
    }

    private function date(?string $value, bool $monthOnly = false): string
    {
        return ! $value ? '–' : ($monthOnly ? $this->month($value, false) : (int) substr($value, 8, 2).' '.$this->month($value).' '.substr($value, 0, 4));
    }

    public function periodName(string $type, int $year, int $number): string
    {
        return match ($type) {
            'month' => $this->month(sprintf('%d-%02d-01', $year, $number), false),
            'quarter' => $this->t("Quarter $number, $year", "Robo ya $number, $year"),
            'half' => $number === 1 ? $this->t("First half of $year", "Nusu ya kwanza ya $year") : $this->t("Second half of $year", "Nusu ya pili ya $year"),
            default => $this->t("Year $year", "Mwaka $year"),
        };
    }

    private function choice(string $group, string $key): string
    {
        $words = [
            'nature' => ['operations' => ['Operations', 'Uendeshaji'], 'building' => ['Building', 'Ujenzi'], 'event' => ['Event', 'Tukio'], 'training' => ['Training', 'Mafunzo'], 'outreach' => ['Outreach', 'Huduma na vituo'], 'welfare' => ['Welfare', 'Ustawi'], 'other' => ['Other', 'Nyingine']],
            'category' => ['purpose' => ['Purpose', 'Kusudi'], 'growth' => ['Spiritual growth', 'Ukuaji wa kiroho'], 'family' => ['Family', 'Familia'], 'healing' => ['Healing', 'Uponyaji'], 'provision' => ['Provision', 'Riziki'], 'salvation' => ['Salvation', 'Wokovu']],
            'step' => ['joined' => ['Joined KDTC', 'Wamejiunga KDTC'], 'attending' => ['Attend regularly', 'Wanahudhuria mara kwa mara'], 'learning' => ['Began the ten weeks', 'Wameanza wiki kumi'], 'completed' => ['Completed the ten weeks', 'Wamemaliza wiki kumi'], 'serving' => ['Serve in a department', 'Wanahudumu kwenye idara'], 'discipling' => ['Help others grow', 'Wanawasaidia wengine kukua']],
        ][$group][$key] ?? [$key, $key];

        return $this->t(...$words);
    }

    /** Bars drawn against the largest value, or against $limit. */
    private function bars(array $rows, ?int $limit = null): void
    {
        $rows = array_values(array_filter($rows, fn ($r) => $limit || $r[1] > 0));
        $top = $limit ?: max([1, ...array_column($rows, 1)]);
        $rows ? $this->d->bars(array_map(fn ($r) => [$r[0], $limit ? number_format($r[1]).' / '.number_format($limit) : number_format($r[1]), $r[1] / $top], $rows)) : $this->d->text($this->t('No figures for this period.', 'Hakuna takwimu za kipindi hiki.'));
    }

    // ---------- Financial report ----------

    public function statement(array $s, string $path): void
    {
        $title = $this->t('Financial report', 'Ripoti ya fedha').': '.$this->periodName($s['type'], $s['year'], $s['number']);
        $this->d = new DocxWriter("KDTC $title", "KDTC · $title", public_path('logo.png'));
        $this->d->letterhead('Kingdom Discipleship Training Centre', $title, $this->date($s['from']).' – '.$this->date($s['to']));
        $this->unfinished($s);
        $this->finances($s);
        $this->d->signatures($this->t('Prepared by (Treasurer)', 'Imeandaliwa na (Mhazini)'), $this->t('Approved by', 'Imeidhinishwa na'));
        $this->d->save($path);
    }

    private function unfinished(array $s): void
    {
        if (! $s['finished']) {
            $this->d->text($this->t('This period is not over. Figures are up to ', 'Kipindi hiki hakijaisha. Takwimu ni hadi ').$this->date($s['made_on']).'.', ['bold' => true]);
        }
    }

    private function finances(array $s): void
    {
        $n = $this->number(...);
        $difference = $s['income'] - $s['spent'];
        $this->d->text($s['income'] || $s['spent']
            ? $this->t('KDTC received ', 'KDTC ilipokea ').$this->money($s['income']).$this->t(' and spent ', ' na kutumia ').$this->money($s['spent']).($difference >= 0 ? $this->t(', a surplus of ', ', hivyo kuna ziada ya ') : $this->t(', a shortfall of ', ', hivyo kuna upungufu wa ')).$this->money(abs($difference)).'.'
            : $this->t('No money was recorded in this period.', 'Hakuna fedha zilizorekodiwa kipindi hiki.'));
        $this->d->figures([[$n($s['opening']), $this->t('Opening balance', 'Salio la kuanzia')], [$n($s['income']), $this->t('Income', 'Mapato')], [$n($s['spent']), $this->t('Expenses', 'Matumizi')], [$n($s['closing']), $this->t('Closing balance', 'Salio la kufunga')]])
            ->text($this->t('All amounts in Tanzanian shillings (TZS).', 'Kiasi chote ni kwa shilingi za Tanzania (TZS).'), ['color' => '4B656C', 'size' => 20]);

        $columns = [$this->t('This period', 'Kipindi hiki'), $this->t('Previous', 'Kilichopita')];
        $wide = ['widths' => [56, 22, 22]];
        $income = collect($s['funds'])->filter(fn ($f) => $f['in'] || $f['in_before'])->map(fn ($f) => [$this->name($f), $n($f['in']), $n($f['in_before'])])->values()->all() ?: [[$this->t('None', 'Hakuna'), '', '']];
        $this->d->table([$this->t('Income', 'Mapato'), ...$columns], [...$income, [$this->t('Total income', 'Jumla ya mapato'), $n($s['income']), $n($s['income_before'])]], $wide + ['total' => [count($income)]]);
        $spent = collect($s['projects'])->map(fn ($p) => [$this->name($p).' ('.$this->choice('nature', $p['nature']).')', $n($p['out']), $n($p['out_before'])])->values()->all() ?: [[$this->t('None', 'Hakuna'), '', '']];
        $this->d->table([$this->t('Expenses by project', 'Matumizi kwa mradi'), ...$columns], [...$spent, [$this->t('Total expenses', 'Jumla ya matumizi'), $n($s['spent']), $n($s['spent_before'])],
            [$difference >= 0 ? $this->t('Surplus', 'Ziada') : $this->t('Shortfall', 'Upungufu'), $n($difference), $n($s['income_before'] - $s['spent_before'])]], $wide + ['total' => [count($spent)], 'mark' => [count($spent) + 1]]);

        if (count($s['months']) > 1 && ($s['income'] || $s['spent'])) {
            $top = max(1, ...collect($s['months'])->flatMap(fn ($m) => [$m['in'], $m['out']]));
            $this->d->heading($this->t('Month by month', 'Mwezi kwa mwezi'), 2)->bars(collect($s['months'])->filter(fn ($m) => $m['in'] || $m['out'])->flatMap(fn ($m) => [
                [$this->month($m['month']).' · '.$this->t('income', 'mapato'), $n($m['in']), $m['in'] / $top, DocxWriter::GREEN], [$this->month($m['month']).' · '.$this->t('expenses', 'matumizi'), $n($m['out']), $m['out'] / $top, DocxWriter::AMBER]])->all());
        }
        $funds = collect($s['funds'])->filter(fn ($f) => $f['opening'] || $f['in'] || $f['out'])->map(fn ($f) => [$this->name($f), $n($f['opening']), $n($f['in']), $n($f['out']), $n($f['closing'])])->values()->all();
        $this->d->heading($this->t('Movement of each fund', 'Mwenendo wa kila mfuko'), 2)->table([$this->t('Fund', 'Mfuko'), $this->t('Opening', 'Kuanzia'), $this->t('In', 'Mapato'), $this->t('Out', 'Matumizi'), $this->t('Closing', 'Kufunga')],
            [...$funds, [$this->t('Total', 'Jumla'), $n($s['opening']), $n($s['income']), $n($s['spent']), $n($s['closing'])]], ['widths' => [32, 17, 17, 17, 17], 'total' => [count($funds)]]);
        $notes = [$this->t('Counts confirmed contributions and paid expenses only.', 'Inahesabu michango iliyothibitishwa na matumizi yaliyolipwa tu.')];
        if ($s['waiting']['count']) {
            $notes[] = $this->t('Not included: contributions waiting to be confirmed, ', 'Haijajumuishwa: michango inayosubiri kuthibitishwa, ').$s['waiting']['count'].' ('.$this->money($s['waiting']['amount']).').';
        }
        if ($s['unpaid']['count'] && ! $s['finished']) {
            $notes[] = $this->t('Approved but not yet paid: ', 'Yaliyoidhinishwa lakini hayajalipwa: ').$s['unpaid']['count'].' ('.$this->money($s['unpaid']['amount']).').';
        }
        $this->d->text(implode("\n", $notes), ['color' => '4B656C', 'size' => 20]);
    }

    // ---------- KDTC report ----------

    /** @param array $report the answer of OrganisationReportController::show */
    public function organisation(array $report, string $path): void
    {
        $r = $report['figures'];
        $x = json_decode(json_encode($report['texts']), true) ?: [];
        $name = $this->periodName($report['type'], $report['year'], $report['number']);
        $title = $report['type'] === 'year' ? $this->t('Annual Report ', 'Ripoti ya Mwaka ').$report['year'] : $this->t('Report', 'Ripoti').': '.$name;
        $d = $this->d = new DocxWriter("KDTC $title", "KDTC · $title", public_path('logo.png'));
        $none = $this->t('None in this period.', 'Hakuna katika kipindi hiki.');
        $written = function (string $key, string $en, string $sw) use ($x, $d) {
            if ($x[$key] ?? null) {
                $d->heading($this->t($en, $sw))->text($x[$key]);
            }
        };

        $d->cover('Kingdom Discipleship Training Centre', $title, $this->date($r['from']).' – '.$this->date($r['to']), $report['completed_on'] ? $this->t('Completed on ', 'Imekamilishwa ').$this->date($report['completed_on']).', '.$report['completed_by'] : $this->t('Draft, made on ', 'Rasimu, imetolewa ').$this->date($r['made_on']));
        $this->unfinished($r);
        if ($x['message'] ?? null) {
            $written('message', 'Message from the leader', 'Ujumbe wa kiongozi');
            $d->text('Eng. Kabenda Balete', ['bold' => true])->text($this->t('Founder and Visionary Leader', 'Mwanzilishi na Kiongozi wa Maono'));
        }

        [$m, $f, $a, $g, $c] = [$r['members'], $r['finance'], $r['activities'], $r['growth'], $r['community']];
        $on = $this->date($r['finished'] ? $r['to'] : $r['made_on']);
        $d->heading($this->t('Summary', 'Muhtasari'))->text(app()->isLocale('sw')
            ? "Hadi $on, KDTC ina wanachama hai {$m['active']}, ambapo {$m['joined']} walijiunga katika kipindi hiki na {$m['graduated']} walimaliza wiki 10 za Safari ya Kugundua Kusudi. Kulikuwa na shughuli maalum ".count($a['special']).' na miradi '.count($r['projects']).". Mapato yalikuwa {$this->money($f['income'])} na matumizi {$this->money($f['spent'])}; salio la kufunga ni {$this->money($f['closing'])}."
            : "By $on, KDTC had {$m['active']} active members; {$m['joined']} joined in this period and {$m['graduated']} completed the ten weeks of the Purpose Discovery Journey. There were ".count($a['special']).' special activities and '.count($r['projects'])." projects. Income was {$this->money($f['income'])} and expenses {$this->money($f['spent'])}; the closing balance is {$this->money($f['closing'])}.")
            ->figures([[(string) $m['active'], $this->t('Active members', 'Wanachama hai')], [(string) $m['graduated'], $this->t('Completed ten weeks', 'Wamemaliza wiki 10')], [(string) $a['held'], $this->t('Activities held', 'Shughuli zilizofanyika')], [$this->money($f['closing']), $this->t('Closing balance', 'Salio la kufunga')]]);
        $written('achievements', 'Main achievements', 'Mafanikio makuu');

        $d->heading($this->t('Membership', 'Uanachama'))->table([$this->t('Members', 'Wanachama'), $this->t('Number', 'Idadi')], [[$this->t('Active', 'Hai'), $m['active']], [$this->t('Joined in this period', 'Waliojiunga kipindi hiki'), $m['joined']], [$this->t('Waiting for approval', 'Wanaosubiri idhini'), $m['pending']]], ['widths' => [75, 25]]);
        $d->heading($this->t('Members, month by month', 'Wanachama, mwezi kwa mwezi'), 2);
        $this->bars(array_map(fn ($row) => [$this->month($row['month'], false), $row['total']], [...$m['growth']]));
        $d->heading($this->t('By region', 'Kwa mkoa'), 2);
        $this->bars(array_map(fn ($row) => [$row['label'] ?: $this->t('Not given', 'Haijajazwa'), $row['value']], [...$m['regions']]));
        $d->heading($this->t('By department', 'Kwa idara'), 2);
        $this->bars(array_map(fn ($row) => [$this->name($row), $row['value']], [...$m['departments']]));
        if (count($m['centres'])) {
            $d->heading($this->t('By partner centre', 'Kwa kituo cha kanisa mshirika'), 2);
            $this->bars(array_map(fn ($row) => [$row['label'], $row['value']], [...$m['centres']]));
        }

        $d->heading($this->t('Spiritual growth of members', 'Ukuaji wa kiroho wa wanachama'))->text($this->t('KDTC does not score anyone’s faith. These are steps people have taken, and the average of private self-checks.', 'KDTC haimpi mtu alama ya imani. Hizi ni hatua ambazo watu wamechukua, na wastani wa tathmini binafsi.'))
            ->heading($this->t('Steps on the journey', 'Hatua za safari'), 2);
        $this->bars(collect($g['steps'])->map(fn ($v, $k) => [$this->choice('step', $k), $v])->values()->all(), max(1, $g['members']));
        $d->heading($this->t('Self-check averages, out of 5', 'Wastani wa tathmini, kati ya 5'), 2);
        $area = fn (string $k) => $this->t(config("growth.areas.$k.en"), config("growth.areas.$k.sw"));
        if ($g['last']) {
            $d->text($this->t("The same {$g['compared']} people, first and latest check.", "Watu {$g['compared']} walewale, tathmini ya kwanza na ya mwisho."))
                ->table([$this->t('Area', 'Eneo'), $this->t('First', 'Kwanza'), $this->t('Latest', 'Mwisho'), $this->t('Change', 'Badiliko')], collect($g['last'])->map(fn ($v, $k) => [$area($k), number_format($g['first'][$k], 1), number_format($v, 1), sprintf('%+.1f', $v - $g['first'][$k])])->values()->all(), ['widths' => [46, 18, 18, 18]]);
        } elseif ($g['now']) {
            $d->table([$this->t('Area', 'Eneo'), $this->t('Average', 'Wastani')], collect($g['now'])->map(fn ($v, $k) => [$area($k), number_format($v, 1)])->values()->all(), ['widths' => [75, 25]]);
        } else {
            $d->text($g['took_part'].' '.$this->t("answered. An average is shown when {$g['least']} or more people answer, to protect each person.", "wamejibu. Wastani unaonyeshwa watu {$g['least']} au zaidi wakijibu, ili kulinda kila mtu."));
        }
        $d->heading($this->t('Discipleship classes', 'Madarasa ya uanafunzi'), 2);
        count($r['classes']) ? $d->table([$this->t('Class', 'Darasa'), $this->t('Teacher', 'Mwalimu'), $this->t('Students', 'Wanafunzi'), $this->t('Completed', 'Wamemaliza')], collect($r['classes'])->map(fn ($k) => [$k['name'], $k['teacher'] ?? '–', $k['students'], $k['completed']])->all(), ['widths' => [36, 30, 17, 17], 'left' => 2]) : $d->text($this->t('No classes were recorded.', 'Hakuna madarasa yaliyorekodiwa.'));
        $kinds = collect($c['categories'])->map(fn ($v, $k) => $this->choice('category', $k).' '.$v)->join(', ');
        $d->text($this->t('Testimonies approved', 'Shuhuda zilizokubaliwa').": {$c['testimonies']}".($kinds ? " ($kinds)" : '').' · '.$this->t('prayer requests', 'maombi ya kuombewa').": {$c['prayers']}, ".$this->t('answered', 'yaliyojibiwa').": {$c['answered']}");

        $d->heading($this->t('Activities', 'Shughuli'))->heading($this->t('Weekly discipleship', 'Discipleship ya kila wiki'), 2);
        count($a['weekly']) ? $d->table([$this->t('Session', 'Kipindi'), $this->t('Held', 'Vilivyofanyika'), $this->t('Average attendance', 'Wastani wa mahudhurio')], collect($a['weekly'])->map(fn ($w) => [$this->name($w, 'title'), $w['sessions'], $w['recorded'] ? $w['average'] : $this->t('not recorded', 'haijarekodiwa')])->all(), ['widths' => [44, 24, 32]]) : $d->text($this->t('None recorded.', 'Hakuna iliyorekodiwa.'));
        $d->heading($this->t('Special programmes', 'Programu maalum'), 2);
        $reached = 0;
        $departments = collect($r['departments'])->keyBy('id');
        foreach ($a['special'] as $e) {
            $own = $x['activities'][$e['id']] ?? [];
            $people = (int) ($own['people'] ?? $e['attended']);
            $reached += $people;
            $d->heading($this->name($e, 'title'), 3)->text(implode(' · ', array_filter([$this->date($e['starts_on'], $e['month_only']), isset($departments[$e['department_id']]) ? $this->name($departments[$e['department_id']]) : null, $people ? $this->t(number_format($people).' people came', 'walihudhuria '.number_format($people)) : null])), ['color' => '4B656C', 'size' => 20])->text($this->name($e, 'details'));
            if ($own['note'] ?? null) {
                $d->labelled($this->t('Result:', 'Matokeo:'), $own['note']);
            }
        }
        $d->text(! count($a['special']) ? $none : ($reached ? $this->t('People reached through special programmes: ', 'Watu waliofikiwa kupitia programu maalum: ').number_format($reached) : ''), ['bold' => (bool) $reached]);

        $d->heading($this->t('Projects', 'Miradi'));
        foreach ($r['projects'] as $p) {
            $dates = array_filter([$p['starts_on'] ? $this->t('from ', 'kuanzia ').$this->date($p['starts_on']) : null, $p['ends_on'] ? $this->t('to ', 'hadi ').$this->date($p['ends_on']) : null]);
            $d->heading($this->name($p), 3)->text(implode(' · ', [$this->choice('nature', $p['nature']), $p['is_open'] ? $this->t('In progress', 'Unaendelea') : $this->t('Completed', 'Umekamilika'), ...$dates]), ['color' => '4B656C', 'size' => 20])
                ->text($this->t('Spent in this period: ', 'Imetumika kipindi hiki: ').$this->money($p['spent']).' · '.$this->t('in total: ', 'jumla: ').$this->money($p['spent_all']).($p['budget'] ? ' · '.$this->t('budget: ', 'bajeti: ').$this->money($p['budget']) : ''));
            if ($p['budget']) {
                $d->bars([[$this->t('Budget used', 'Bajeti iliyotumika'), round($p['spent_all'] / $p['budget'] * 100).'%', $p['spent_all'] / $p['budget'], DocxWriter::AMBER]]);
            }
            if ($x['projects'][$p['id']] ?? null) {
                $d->labelled($this->t('Result:', 'Matokeo:'), $x['projects'][$p['id']]);
            }
        }
        if (! count($r['projects'])) {
            $d->text($none);
        }

        $d->heading($this->t('Departments', 'Idara'))->table([$this->t('Department', 'Idara'), $this->t('Leader', 'Kiongozi'), $this->t('People', 'Watu'), $this->t('Tasks finished', 'Kazi zilizokamilika')], collect($r['departments'])->map(fn ($p) => [$this->name($p), $p['leader'] ?? '–', $p['people'], $p['tasks']])->all(), ['widths' => [34, 32, 12, 22], 'left' => 2]);
        foreach ($r['departments'] as $p) {
            if ($x['departments'][$p['id']] ?? null) {
                $d->heading($this->name($p), 3)->text($x['departments'][$p['id']]);
            }
        }

        $d->heading($this->t('Finances', 'Fedha'), 1, true);
        $this->finances($f);
        if ($r['pledges']['count']) {
            $d->text($this->t('Pledges: ', 'Ahadi: ').$r['pledges']['count'].$this->t(', worth ', ', zenye thamani ya ').$this->money($r['pledges']['amount']).$this->t('; paid so far ', '; zilizolipwa hadi sasa ').$this->money($r['pledges']['paid']).'.');
        }
        if ($r['assets']['kinds']) {
            $d->text($this->t("Property: {$r['assets']['kinds']} kinds of items, recorded value ", "Mali: aina {$r['assets']['kinds']}, thamani iliyorekodiwa ").$this->money($r['assets']['value']).$this->t("; {$r['assets']['repair']} need repair or are broken.", "; {$r['assets']['repair']} zinahitaji matengenezo au zimeharibika."));
        }
        $written('challenges', 'Challenges', 'Changamoto');
        $written('lessons', 'What we learned', 'Tuliyojifunza');
        if (($x['plans'] ?? null) || count($r['coming'])) {
            $d->heading($this->t('Plans for the next period', 'Mipango ya kipindi kijacho'))->text($x['plans'] ?? '');
            if (count($r['coming'])) {
                $d->table([$this->t('When', 'Lini'), $this->t('Programme', 'Programu'), $this->t('About', 'Maelezo')], collect($r['coming'])->map(fn ($e) => [$this->date($e['starts_on'], $e['month_only']), $this->name($e, 'title'), $this->name($e, 'details')])->all(), ['widths' => [20, 34, 46], 'left' => 3]);
            }
        }
        $written('thanks', 'Thanks', 'Shukrani');
        $d->signatures($this->t('Prepared by', 'Imeandaliwa na'), $this->t('Approved by', 'Imeidhinishwa na'));
        $d->save($path);
    }
}
