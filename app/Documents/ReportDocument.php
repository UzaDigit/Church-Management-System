<?php

namespace App\Documents;

use App\Support\Choices;
use App\Models\Department;

/** Turns the KDTC report and the financial report into Word files. The same sections as resources/js/components/ReportBody.vue. */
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
            'week' => $this->t('Week of ', 'Wiki ya ').implode(' – ', array_map(fn ($d) => $this->date($d->toDateString()), app(\App\Services\FinancialStatement::class)->period('week', $year, $number))),
            'month' => $this->month(sprintf('%d-%02d-01', $year, $number), false),
            'quarter' => $this->t("Quarter $number, $year", "Robo ya $number, $year"),
            'half' => $number === 1 ? $this->t("First half of $year", "Nusu ya kwanza ya $year") : $this->t("Second half of $year", "Nusu ya pili ya $year"),
            default => $this->t("Year $year", "Mwaka $year"),
        };
    }

    private function choice(string $group, string $key): string
    {
        if ($list = ['nature' => 'natures', 'category' => 'testimonies'][$group] ?? null) {
            return Choices::word($list, $key);
        }
        $words = [
            'step' => ['joined' => ['Joined KDTC', 'Wamejiunga KDTC'], 'attending' => ['Attend regularly', 'Wanahudhuria mara kwa mara'], 'learning' => ['Began the ten weeks', 'Wameanza wiki kumi'], 'completed' => ['Graduated', 'Wamehitimu'], 'serving' => ['Serve in a department', 'Wanahudumu kwenye idara'], 'discipling' => ['Help others grow', 'Wanawasaidia wengine kukua']],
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
        $title = $this->t('Financial report', 'Ripoti ya fedha').': '.($s['type'] === 'dates' ? $this->date($s['from']).' – '.$this->date($s['to']) : $this->periodName($s['type'], $s['year'], $s['number']));
        $this->d = new DocxWriter("KDTC $title", "KDTC · $title", public_path('logo.png'));
        $this->d->letterhead('Kingdom Discipleship Training Centre', $title, $this->date($s['from']).' – '.$this->date($s['to']));
        $this->unfinished($s);
        $this->finances($s);
        $this->sign($s['signatures'] ?? []);
        $this->d->save($path);
    }

    // ---------- Accounting (App\Services\Accounting) ----------

    /** The statements that were chosen. @return array<int, array{0: string, 1: string, 2: array, 3: array}> title, days, head of the columns, rows */
    private function books(array $a): array
    {
        $then = $a['before'] !== null;
        $span = $this->date($a['from']).' – '.$this->date($a['to']);
        $flow = [$this->t('This period', 'Kipindi hiki'), ...($then ? [$this->t('Previous', 'Kilichopita')] : [])];

        $all = ['income' => [$this->t('Income statement', 'Taarifa ya mapato na matumizi'), $span, $flow, $a['income']], 'cash' => [$this->t('Cash flow statement', 'Taarifa ya mtiririko wa fedha'), $span, $flow, $a['cash']],
            'balance' => [$this->t('Balance sheet', 'Mizania'), $this->t('On ', 'Tarehe ').$this->date($a['end']), [$this->date($a['end']), ...($then ? [$this->date($a['start'])] : [])], $a['balance']]];

        return array_values(array_intersect_key($all, array_flip($a['parts'])));
    }

    public function accounting(array $a, string $path): void
    {
        $books = $this->books($a);
        $one = count($books) === 1;
        $title = $one ? $books[0][0] : $this->t('Accounting statements', 'Taarifa za uhasibu');
        $this->d = new DocxWriter("KDTC $title", "KDTC · $title", public_path('logo.png'));
        $this->d->letterhead('Kingdom Discipleship Training Centre', $title, $this->date($a['from']).' – '.$this->date($a['to']));
        $this->unfinished($a);
        $this->d->text($this->t('All amounts in Tanzanian shillings (TZS). Brackets mean money going out, or less than nothing.', 'Kiasi chote ni kwa shilingi za Tanzania (TZS). Mabano yanaonyesha fedha zinazotoka, au chini ya sifuri.'), ['color' => '4B656C', 'size' => 20]);
        foreach ($books as $i => [$name, $days, $columns, $rows]) {
            $of = fn (string $kind) => array_keys(array_filter($rows, fn ($r) => $r['kind'] === $kind));
            $one || $this->d->heading($name, 1, $i > 0)->text($days);
            $this->d->table([$this->t('TZS', 'TZS'), ...$columns], array_map(fn ($r) => [$this->t($r['en'], $r['sw']), ...array_map(fn ($k) => $r[$k] === null ? '' : $this->number($r[$k]), array_slice(['now', 'before'], 0, count($columns)))], $rows),
                ['widths' => count($columns) > 1 ? [52, 24, 24] : [70, 30], 'total' => [...$of('head'), ...$of('total')], 'mark' => $of('mark')]);
        }
        $this->d->text(implode("\n", array_map(fn ($n) => $this->t($n['en'], $n['sw']), $a['notes'])), ['color' => '4B656C', 'size' => 20]);
        $this->sign($a['signatures'] ?? []);
        $this->d->save($path);
    }

    public function accountingBook(array $a, string $path): void
    {
        $book = new XlsxWriter;
        foreach ($this->books($a) as [$name, $days, $columns, $rows]) {
            $book->sheet($name, [['title', ['KDTC · '.$name]], [null, [$days]], [null, []], ['head', ['TZS', ...$columns]],
                ...array_map(fn ($r) => [$r['kind'] === 'line' ? null : 'total', [$this->t($r['en'], $r['sw']), ...array_slice([$r['now'], $r['before']], 0, count($columns))]], $rows), [null, []], ...array_map(fn ($n) => [null, [$this->t($n['en'], $n['sw'])]], $a['notes']), [null, []],
                ...array_map(fn ($s) => [null, [$this->name($s, 'role').': '.$s['name'].', '.$this->date($s['signed'])]], $a['signatures'] ?? [])]);
        }
        $book->save($path);
    }

    /** The signatures drawn on the screen (App\Services\Papers), or two lines to sign on paper. */
    private function sign(array $people): void
    {
        $people ? $this->d->signed(array_map(fn ($s) => ['image' => base64_decode(substr($s['image'], 22)), 'name' => $s['name'], 'role' => $this->name($s, 'role'), 'day' => $this->date($s['signed'])], $people))
            : $this->d->signatures($this->t('Prepared by (Treasurer)', 'Imeandaliwa na (Mhazini)'), $this->t('Approved by', 'Imeidhinishwa na'));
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
        if ($accounts = $s['accounts'] ?? []) {   // reports completed before there were accounts have none
            $sum = fn ($k) => $n(array_sum(array_column($accounts, $k)));
            $this->d->heading($this->t('Where the money is kept', 'Fedha zilipo'), 2)->table([$this->t('Account', 'Akaunti'), $this->t('Opening', 'Kuanzia'), $this->t('In', 'Zilizoingia'), $this->t('Out', 'Zilizotoka'), $this->t('Moved', 'Uhamisho'), $this->t('Closing', 'Kufunga')],
                [...array_map(fn ($a) => [$a['name'], $n($a['opening']), $n($a['in']), $n($a['out']), $n($a['moved']), $n($a['closing'])], [...$accounts]), [$this->t('Total', 'Jumla'), $sum('opening'), $sum('in'), $sum('out'), $sum('moved'), $sum('closing')]], ['widths' => [25, 15, 15, 15, 15, 15], 'total' => [count($accounts)]]);
        }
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

    /** Blocks of App\Services\Together, as resources/js/components/FigureBlocks.vue shows them. */
    private function blocks(?array $blocks): void
    {
        $say = fn ($x) => is_array($x) ? $this->t(...$x) : (is_int($x) ? number_format($x) : (is_float($x) ? number_format($x, 1) : (string) $x));
        foreach ($blocks ?? [] as $b) {
            if (! $b['cards'] && ! $b['rows']) {
                continue;
            }
            $this->d->heading($say($b['title']), 2);
            $b['note'] && $this->d->text($say($b['note']));
            $b['cards'] && $this->d->table([$this->t('What', 'Jambo'), $this->t('Number', 'Idadi')], array_map(fn ($c) => [$this->t($c[0], $c[1]), $say($c[2])], $b['cards']), ['widths' => [78, 22]]);
            if ($b['rows']) {
                $many = count($b['head']);
                $first = $many > 5 ? 22 : 34;
                $this->d->table(array_map($say, $b['head']), array_map(fn ($r) => array_map($say, $r), $b['rows']), ['widths' => [$first, ...array_fill(0, $many - 1, (100 - $first) / max(1, $many - 1))], 'left' => is_string($b['rows'][0][1] ?? null) ? 2 : 1]);
            }
        }
    }

    /** What the students of one class knew before it and after it (App\Services\Improvement). */
    public function improvement(string $class, array $blocks, string $path, array $signed = []): void
    {
        $title = $this->t('Before and after the class', 'Kabla na baada ya darasa');
        $this->d = new DocxWriter("KDTC $title", "KDTC · $title", public_path('logo.png'));
        $this->d->cover('Kingdom Discipleship Training Centre', $title, $class, $this->t('Made on ', 'Imetolewa ').$this->date(now()->toDateString()));
        $this->blocks($blocks);
        $signed && $this->sign($signed);
        $this->d->save($path);
    }

    /** @param array $report from ReportParts::only: a part that is not in 'parts' is not there at all */
    public function organisation(array $report, string $path): void
    {
        $r = $report['figures'];
        $x = json_decode(json_encode($report['texts']), true) ?: [];
        $name = $this->periodName($report['type'], $report['year'], $report['number']);
        $title = $report['type'] === 'year' ? $this->t('Annual Report ', 'Ripoti ya Mwaka ').$report['year'] : $this->t('Report', 'Ripoti').': '.$name;
        $d = $this->d = new DocxWriter("KDTC $title", "KDTC · $title", public_path('logo.png'));
        $none = $this->t('None in this period.', 'Hakuna katika kipindi hiki.');
        $has = fn (string $part) => in_array($part, $report['parts'], true);
        $written = function (string $key, string $en, string $sw) use ($x, $d, $has) {
            if ($has($key) && ($x[$key] ?? null)) {
                $d->heading($this->t($en, $sw))->text($x[$key]);
            }
        };

        $d->cover('Kingdom Discipleship Training Centre', $title, $this->date($r['from']).' – '.$this->date($r['to']), $report['completed_on'] ? $this->t('Completed on ', 'Imekamilishwa ').$this->date($report['completed_on']).', '.$report['completed_by'] : $this->t('Draft, made on ', 'Rasimu, imetolewa ').$this->date($r['made_on']));
        $this->unfinished($r);
        if ($has('message') && ($x['message'] ?? null)) {
            $written('message', 'Message from the leader', 'Ujumbe wa kiongozi');
            $d->text('Eng. Kabenda Balete', ['bold' => true])->text($this->t('Founder and Visionary Leader', 'Mwanzilishi na Kiongozi wa Maono'));
        }

        if ($has('summary')) {
            $h = $r['headline'];
            $rich = isset($h['income']);
            $on = $this->date($r['finished'] ? $r['to'] : $r['made_on']);
            $d->heading($this->t('Summary', 'Muhtasari'))->text(app()->isLocale('sw')
                ? "Hadi $on, KDTC ina wanachama hai {$h['active']}, ambapo {$h['joined']} walijiunga katika kipindi hiki na {$h['graduated']} walihitimu Safari ya Kugundua Kusudi. Kulikuwa na shughuli maalum {$h['special']} na miradi {$h['projects']}.".($h['partners'] ? " Makanisa na taasisi washirika ni {$h['partners']}." : '').(isset($h['mentored']) ? " Wenye mlezi wa kiroho ni {$h['mentored']}, na walio kwenye vikundi vya nyumbani ni {$h['grouped']}." : '').($rich ? " Mapato yalikuwa {$this->money($h['income'])} na matumizi {$this->money($h['spent'])}; salio la kufunga ni {$this->money($h['closing'])}." : '')
                : "By $on, KDTC had {$h['active']} active members; {$h['joined']} joined in this period and {$h['graduated']} graduated from the Purpose Discovery Journey. There were {$h['special']} special activities and {$h['projects']} projects.".($h['partners'] ? " Partner churches and organisations: {$h['partners']}." : '').(isset($h['mentored']) ? " {$h['mentored']} have a mentor, and {$h['grouped']} are in home groups." : '').($rich ? " Income was {$this->money($h['income'])} and expenses {$this->money($h['spent'])}; the closing balance is {$this->money($h['closing'])}." : ''))
                ->figures([[(string) $h['active'], $this->t('Active members', 'Wanachama hai')], [(string) $h['graduated'], $this->t('Graduated', 'Wamehitimu')], [(string) $h['held'], $this->t('Activities held', 'Shughuli zilizofanyika')], $rich ? [$this->money($h['closing']), $this->t('Closing balance', 'Salio la kufunga')] : [(string) ($h['partners'] ?? 0), $this->t('Partners', 'Washirika')]]);
        }
        $written('achievements', 'Main achievements', 'Mafanikio makuu');

        if ($has('leadership') && ($r['leaders'] ?? null)) {
            $d->heading($this->t('Leadership and management', 'Uongozi na menejimenti'))->table([$this->t('Name', 'Jina'), $this->t('Role', 'Cheo')], array_map(fn ($l) => [$l['name'], $this->name($l, 'role')], $r['leaders']), ['widths' => [46, 54], 'left' => 2]);
        }

        if ($has('members')) {
            $m = $r['members'];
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
            foreach (['gender' => ['Gender', 'Jinsia'], 'age_group' => ['Age group', 'Umri'], 'work' => ['Type of work', 'Aina ya kazi']] as $key => $words) {
                if ($r['profile'][$key] ?? null) {
                    $d->heading($this->t(...$words), 2);
                    $this->bars(array_map(fn ($row) => [$this->name($row, 'label'), $row['value']], $r['profile'][$key]));
                }
            }
        }

        if ($has('growth')) {
            $g = $r['growth'];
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
        }

        if ($has('classes')) {
            $d->heading($this->t('Classes and certificates', 'Madarasa na vyeti'));
            count($r['classes']) ? $d->table([$this->t('Class', 'Darasa'), $this->t('Teacher', 'Mwalimu'), $this->t('Students', 'Wanafunzi'), $this->t('Weeks held', 'Wiki'), $this->t('Average', 'Wastani'), $this->t('Graduated', 'Wamehitimu')],
                collect($r['classes'])->map(fn ($k) => [$this->t(($k['name_en'] ?? null) ?: $k['name'], $k['name']).(($k['centre'] ?? null) ? " ({$k['centre']})" : ''), $k['teacher'] ?? '–', $k['students'], ($k['held'] ?? '–').'/'.($k['lessons'] ?? 10), $k['average'] ?? '–', $k['completed'] ?? '–'])->all(), ['widths' => [30, 20, 13, 11, 12, 14], 'left' => 2]) : $d->text($this->t('No classes were recorded.', 'Hakuna madarasa yaliyorekodiwa.'));
            if (isset($r['certificates'])) {
                $d->text($this->t('Certificates given in this period: ', 'Vyeti vilivyotolewa kipindi hiki: ').$r['certificates']['given'].' · '.$this->t('in total: ', 'jumla: ').$r['certificates']['all']);
            }
            collect($r['tests'] ?? [])->contains(fn ($b) => $b['rows']) && $this->blocks($r['tests']);
        }

        if ($has('together') && isset($r['together'])) {
            $d->heading($this->t('Discipleship, home groups and serving', 'Ulezi, vikundi vya nyumbani na kuhudumu'));
            $this->blocks($r['together']);
        }

        if ($has('community')) {
            $c = $r['community'];
            $d->heading($this->t('Testimonies, prayer, Bible and library', 'Shuhuda, maombi, Biblia na maktaba'));
            $kinds = collect($c['categories'])->map(fn ($v, $k) => $this->choice('category', $k).' '.$v)->join(', ');
            $rows = [[$this->t('Testimonies approved', 'Shuhuda zilizokubaliwa').($kinds ? " ($kinds)" : ''), $c['testimonies']], [$this->t('Prayer requests', 'Maombi ya kuombewa'), $c['prayers']], [$this->t('Prayers answered', 'Maombi yaliyojibiwa'), $c['answered']]];
            if (isset($r['bible'])) {
                $rows = [...$rows, [$this->t('People who read the Bible', 'Waliosoma Biblia'), $r['bible']['readers']], [$this->t('Chapters read', 'Sura zilizosomwa'), number_format($r['bible']['chapters'])], [$this->t('Finished the whole Bible', 'Waliomaliza Biblia nzima'), $r['bible']['finished']],
                    [$this->t('Teachings added to the library', 'Mafundisho mapya Maktaba'), $r['library']['added']], [$this->t('Discovered their calling', 'Waliopima wito wao'), $r['calling']], [$this->t('Members followed up', 'Waliofuatiliwa'), $r['care']['done']], [$this->t('Members who were saved', 'Wanachama waliookoka'), $r['care']['saved']]];
            }
            $d->table([$this->t('What', 'Jambo'), $this->t('Number', 'Idadi')], $rows, ['widths' => [78, 22]]);
            $this->blocks($r['reach'] ?? null);
        }

        if ($has('salvation') && isset($r['salvation'])) {
            $say = fn ($en, $sw) => $this->t($en, $sw);
            $d->heading($this->t('Salvation', 'Wokovu'))->table([$this->t('Status', 'Hali'), $this->t('People', 'Watu')], AnalyticsDocument::status($r['salvation'], $say), ['widths' => [78, 22]])
                ->heading($this->t('Results of those finished', 'Matokeo ya waliokamilishwa'), 2)->table([$this->t('Result', 'Matokeo'), $this->t('People', 'Watu')], AnalyticsDocument::results($r['salvation'], $say), ['widths' => [78, 22]])
                ->heading($this->t('What active members say today', 'Wanachama hai wanavyosema leo'), 2)->table([$this->t('Answer', 'Jibu'), $this->t('Members', 'Wanachama')], AnalyticsDocument::standing($r['salvation'], $say), ['widths' => [78, 22]]);
        }

        if ($has('activities')) {
            $a = $r['activities'];
            $d->heading($this->t('Activities', 'Shughuli'))->heading($this->t('Weekly discipleship', 'Uanafunzi wa kila wiki'), 2);
            count($a['weekly']) ? $d->table([$this->t('Session', 'Kipindi'), $this->t('Held', 'Vilivyofanyika'), $this->t('Average attendance', 'Wastani wa mahudhurio')], collect($a['weekly'])->map(fn ($w) => [$this->name($w, 'title'), $w['sessions'], $w['recorded'] ? $w['average'] : $this->t('not recorded', 'haijarekodiwa')])->all(), ['widths' => [44, 24, 32]]) : $d->text($this->t('None recorded.', 'Hakuna iliyorekodiwa.'));
            $d->heading($this->t('Special programmes', 'Programu maalum'), 2);
            $reached = 0;
            $departments = Department::all()->keyBy('id')->map->toArray();
            foreach ($a['special'] as $e) {
                $own = $x['activities'][$e['id']] ?? [];
                $people = (int) ($own['people'] ?? $e['attended']);
                $reached += $people;
                $d->heading($this->name($e, 'title'), 3)->text(implode(' · ', array_filter([$this->date($e['starts_on'], $e['month_only']), isset($departments[$e['department_id']]) ? $this->name($departments[$e['department_id']]) : null, ($e['coordinator'] ?? null) ? $this->t('Coordinator: ', 'Mratibu: ').$e['coordinator'] : null, ($e['going'] ?? 0) ? $this->t($e['going'].' signed up', 'walijisajili '.$e['going']) : null, $people ? $this->t(number_format($people).' people came', 'walihudhuria '.number_format($people)) : null])), ['color' => '4B656C', 'size' => 20])->text($this->name($e, 'details'));
                if ($own['note'] ?? null) {
                    $d->labelled($this->t('Result:', 'Matokeo:'), $own['note']);
                }
            }
            $d->text(! count($a['special']) ? $none : ($reached ? $this->t('People reached through special programmes: ', 'Watu waliofikiwa kupitia programu maalum: ').number_format($reached) : ''), ['bold' => (bool) $reached]);
        }

        if ($has('partners') && isset($r['partners'])) {
            $p = $r['partners'];
            $d->heading($this->t('Partner churches and organisations', 'Makanisa na taasisi washirika'));
            count($p['list']) ? $d->table([$this->t('Name', 'Jina'), $this->t('Place', 'Mahali'), $this->t('Since', 'Tangu'), $this->t('Trained', 'Waliofundishwa'), $this->t('Graduated', 'Waliohitimu')],
                array_map(fn ($c) => [$c['name'].($c['umbrella'] ? " ({$c['umbrella']})" : ''), $c['place'] ?: '–', $this->date($c['since']), $c['trained'], $c['graduated']], $p['list']), ['widths' => [30, 23, 17, 16, 14], 'left' => 3]) : $d->text($this->t('There are no partners yet.', 'Bado hakuna washirika.'));
            foreach (['requests' => ['Requests for partnership', 'Maombi ya ushirika'], 'training' => ['Requests for training', 'Maombi ya mafunzo']] as $key => $words) {
                $d->text($this->t(...$words).": {$p[$key]['asked']}; ".$this->t("approved {$p[$key]['approved']}, waiting {$p[$key]['waiting']}.", "yaliyokubaliwa {$p[$key]['approved']}, yanayosubiri {$p[$key]['waiting']}."));
            }
            if ($p['training']['topics']) {
                $d->text($this->t('Topics: ', 'Mada: ').implode(', ', array_map(fn ($q) => "{$q['topic']} ({$q['count']})", $p['training']['topics'])).'.');
            }
        }

        if ($has('projects')) {
            $d->heading($this->t('Projects', 'Miradi'));
            foreach ($r['projects'] as $p) {
                $dates = array_filter([$p['starts_on'] ? $this->t('from ', 'kuanzia ').$this->date($p['starts_on']) : null, $p['ends_on'] ? $this->t('to ', 'hadi ').$this->date($p['ends_on']) : null]);
                $d->heading($this->name($p), 3)->text(implode(' · ', [$this->choice('nature', $p['nature']), $p['is_open'] ? $this->t('In progress', 'Unaendelea') : $this->t('Completed', 'Umekamilika'), ...$dates]), ['color' => '4B656C', 'size' => 20]);
                if (isset($p['spent'])) {
                    $d->text($this->t('Spent in this period: ', 'Imetumika kipindi hiki: ').$this->money($p['spent']).' · '.$this->t('in total: ', 'jumla: ').$this->money($p['spent_all']).($p['budget'] ? ' · '.$this->t('budget: ', 'bajeti: ').$this->money($p['budget']) : ''));
                }
                if ($p['budget'] ?? null) {
                    $d->bars([[$this->t('Budget used', 'Bajeti iliyotumika'), round($p['spent_all'] / $p['budget'] * 100).'%', $p['spent_all'] / $p['budget'], DocxWriter::AMBER]]);
                }
                if ($x['projects'][$p['id']] ?? null) {
                    $d->labelled($this->t('Result:', 'Matokeo:'), $x['projects'][$p['id']]);
                }
            }
            if (! count($r['projects'])) {
                $d->text($none);
            }
        }

        if ($has('departments')) {
            $d->heading($this->t('Departments', 'Idara'))->table([$this->t('Department', 'Idara'), $this->t('Leader', 'Kiongozi'), $this->t('People', 'Watu'), $this->t('Tasks finished', 'Kazi zilizokamilika')], collect($r['departments'])->map(fn ($p) => [$this->name($p), $p['leader'] ?? '–', $p['people'], $p['tasks']])->all(), ['widths' => [34, 32, 12, 22], 'left' => 2]);
            foreach ($r['departments'] as $p) {
                if ($own = collect($r['department_reports'] ?? [])->firstWhere('department_id', $p['id'])) {
                    $d->heading($this->name($p), 3);
                    foreach (['work' => ['Work done:', 'Kazi zilizofanyika:'], 'achievements' => ['Achievements:', 'Mafanikio:'], 'challenges' => ['Challenges:', 'Changamoto:'], 'plans' => ['Plans for the next period:', 'Mipango ya kipindi kijacho:'], 'needs' => ['What the department needs:', 'Mahitaji ya idara:']] as $key => $words) {
                        if ($own[$key] ?? null) {
                            $d->labelled($this->t(...$words), $own[$key]);
                        }
                    }
                }
                if ($x['departments'][$p['id']] ?? null) {
                    $d->heading($this->name($p), 3)->text($x['departments'][$p['id']]);
                }
            }
        }

        if ($has('finance')) {
            $d->heading($this->t('Finances', 'Fedha'), 1, true);
            $this->finances($r['finance']);
            if ($r['pledges']['count']) {
                $d->text($this->t('Pledges: ', 'Ahadi: ').$r['pledges']['count'].$this->t(', worth ', ', zenye thamani ya ').$this->money($r['pledges']['amount']).$this->t('; paid so far ', '; zilizolipwa hadi sasa ').$this->money($r['pledges']['paid']).'.');
            }
            if ($r['assets']['kinds']) {
                $d->text($this->t("Property: {$r['assets']['kinds']} kinds of items, recorded value ", "Mali: aina {$r['assets']['kinds']}, thamani iliyorekodiwa ").$this->money($r['assets']['value']).$this->t("; {$r['assets']['repair']} need repair or are broken.", "; {$r['assets']['repair']} zinahitaji matengenezo au zimeharibika."));
            }
            $this->blocks($r['budget'] ?? null);
        }

        $written('challenges', 'Challenges', 'Changamoto');
        $written('lessons', 'What we learned', 'Tuliyojifunza');
        if ($has('plans') && (($x['plans'] ?? null) || count($r['coming']))) {
            $d->heading($this->t('Plans for the next period', 'Mipango ya kipindi kijacho'))->text($x['plans'] ?? '');
            if (count($r['coming'])) {
                $d->table([$this->t('When', 'Lini'), $this->t('Programme', 'Programu'), $this->t('About', 'Maelezo')], collect($r['coming'])->map(fn ($e) => [$this->date($e['starts_on'], $e['month_only']), $this->name($e, 'title'), $this->name($e, 'details')])->all(), ['widths' => [20, 34, 46], 'left' => 3]);
            }
        }
        $written('thanks', 'Thanks', 'Shukrani');
        $report['signatures'] ? $d->signed(array_map(fn ($s) => ['image' => $s['image'] ? base64_decode(substr($s['image'], 22)) : null, 'name' => $s['name'], 'role' => $this->name($s, 'role'), 'day' => $s['signed'] ? $this->date($s['signed']) : $this->t('not signed yet', 'bado hajasaini')], $report['signatures']))
            : $d->signatures($this->t('Prepared by', 'Imeandaliwa na'), $this->t('Approved by', 'Imeidhinishwa na'));
        $d->save($path);
    }
}
