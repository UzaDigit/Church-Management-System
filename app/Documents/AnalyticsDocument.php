<?php

namespace App\Documents;

use App\Models\FollowUp;
use App\Support\Choices;

/** The advanced analytics as a Word or an Excel file. The same figures as resources/js/components/AnalyticsSection.vue; $parts = [section => the answer of Analytics::build]. */
class AnalyticsDocument
{
    private const WORDS = [
        'steps' => ['joined' => ['Joined KDTC', 'Wamejiunga KDTC'], 'attending' => ['Attend regularly', 'Wanahudhuria mara kwa mara'], 'learning' => ['Began the ten weeks', 'Wameanza wiki kumi'], 'completed' => ['Graduated', 'Wamehitimu'], 'serving' => ['Serve in a department', 'Wanahudumu kwenye idara'], 'discipling' => ['Help others grow', 'Wanawasaidia wengine kukua']],
        'kinds' => ['video' => ['Video', 'Video'], 'audio' => ['Audio', 'Sauti'], 'document' => ['Document', 'Hati'], 'book' => ['Book', 'Kitabu'], 'link' => ['Link', 'Kiungo']],
        'positions' => ['member' => ['Member', 'Mwanachama'], 'assistant' => ['Assistant', 'Msaidizi'], 'leader' => ['Leader', 'Kiongozi']],
        'cards' => ['members' => ['Active members', 'Wanachama hai'], 'engaged' => ['Members taking part', 'Wanachama wanaoshiriki'], 'visits' => ['Attendances', 'Mahudhurio'], 'chapters' => ['Bible chapters read', 'Sura za Biblia zilizosomwa'], 'graduates' => ['Graduates', 'Waliohitimu'], 'testimonies' => ['Testimonies', 'Shuhuda'], 'income' => ['Income, TZS', 'Mapato, TZS'], 'spent' => ['Expenses, TZS', 'Matumizi, TZS']],
    ];

    private const TITLES = ['mine' => ['My own analytics', 'Takwimu zangu'], 'team' => ['My team', 'Timu yangu'], 'overview' => ['Overview', 'Picha kamili'], 'members' => ['Members', 'Wanachama'], 'engagement' => ['Engagement', 'Ushiriki'], 'discipleship' => ['Discipleship', 'Uanafunzi'], 'finance' => ['Finance', 'Fedha'], 'departments' => ['Departments', 'Idara'], 'partners' => ['Partners', 'Washirika'], 'community' => ['Care and testimonies', 'Huduma na shuhuda'], 'salvation' => ['Salvation', 'Wokovu'], 'together' => ['Mentors, groups and serving', 'Ulezi, vikundi na zamu']];

    private const MONTHS = ['sw' => ['Jan', 'Feb', 'Mac', 'Apr', 'Mei', 'Jun', 'Jul', 'Ago', 'Sep', 'Okt', 'Nov', 'Des'], 'en' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']];

    private array $d;

    private function t(string $en, string $sw): string { return app()->isLocale('sw') ? $sw : $en; }

    private function word(string $group, ?string $key): string { return isset(self::WORDS[$group][$key]) ? $this->t(...self::WORDS[$group][$key]) : (string) $key; }

    private function name(array $row, string $field = 'name'): string { return (string) (($row[$field.'_'.app()->getLocale()] ?? null) ?: ($row[$field.'_sw'] ?? '')); }

    private function date(?string $day): string { return $day ? (int) substr($day, 8, 2).' '.self::MONTHS[app()->isLocale('sw') ? 'sw' : 'en'][(int) substr($day, 5, 2) - 1].' '.substr($day, 0, 4) : '–'; }

    private function percent(int|float $a, int|float $b): string { return $b ? round($a / $b * 100).'%' : '–'; }

    /** A measure with its change. */
    private function card(string $en, string $sw, array $s): array { return [$this->t($en, $sw), $s['total'], $s['total_before']]; }

    /** One row for each week or month. $series: [heading => values]. */
    private function movement(string $title, array $series): array
    {
        $rows = [];
        foreach ($this->d['steps'] as $i => [$a, $b]) {
            $when = $this->d['unit'] === 'month' ? substr($this->date($a), strpos($this->date($a), ' ') + 1) : $this->date($a).' – '.$this->date($b);
            $rows[] = [$when, ...array_map(fn ($values) => $values[$i] ?? null, array_values($series))];
        }

        return ['title' => $title, 'head' => [$this->d['unit'] === 'month' ? $this->t('Month', 'Mwezi') : $this->t('Week', 'Wiki'), ...array_keys($series)], 'rows' => $rows];
    }

    private function both(string $title, array $s): array { return $this->movement($title, [$this->t('This period', 'Kipindi hiki') => $s['now'], $this->t('Period before', 'Kipindi kilichopita') => $s['before']]); }

    private function table(string $title, array $head, iterable $rows, int $left = 1, bool $bars = false): array { return ['title' => $title, 'head' => $head, 'rows' => collect($rows)->values()->all(), 'left' => $left, 'bars' => $bars]; }

    /** @return array<int, array{title: string, cards: array, tables: array}> */
    private function sections(array $parts): array
    {
        $out = [];
        foreach ($parts as $key => $d) {
            $this->d = $d;
            [$cards, $tables] = $this->$key($d);
            $title = $this->t(...self::TITLES[$key]).($key === 'team' ? ': '.$this->name($d['department']) : '');
            $out[] = ['title' => $title, 'cards' => $cards, 'tables' => array_values(array_filter($tables, fn ($x) => $x['rows']))];
        }

        return $out;
    }

    /** Figures of App\Services\Together as cards and tables. */
    private function blockCards(array $blocks): array { return collect($blocks)->flatMap(fn ($b) => array_map(fn ($c) => [$this->t($c[0], $c[1]), $c[2], null], $b['cards']))->all(); }

    private function blockTables(array $blocks): array
    {
        $say = fn ($x) => is_array($x) ? $this->t(...$x) : $x;

        return array_map(fn ($b) => $this->table($say($b['title']), array_map($say, $b['head']), array_map(fn ($r) => array_map($say, $r), $b['rows']), is_string($b['rows'][0][1] ?? null) ? 2 : 1), $blocks);
    }

    // ---------- What each section holds ----------

    private function together(array $d): array
    {
        return [$this->blockCards($d['blocks']), [
            $this->movement($this->t('Movement', 'Mwenendo'), [$this->t('Mentor meetings', 'Mikutano ya ulezi') => $d['met']['now'], $this->t('Attendance in home groups', 'Mahudhurio ya vikundi') => $d['came']['now'], $this->t('Duties served', 'Zamu za kuhudumu') => $d['served']['now']]),
            ...$this->blockTables($d['blocks'])]];
    }

    private function mine(array $d): array
    {
        $names = collect($d['areas'])->keyBy('key');
        $last = collect($d['growth'])->last();

        return [
            [$this->card('Times I came', 'Mara nilizohudhuria', $d['visits']), $this->card('Bible chapters I read', 'Sura nilizosoma', $d['chapters']), $this->card('My contributions, TZS', 'Michango yangu, TZS', $d['gifts']), [$this->t('Class weeks taken', 'Wiki za darasa'), $d['weeks']['done'], null]],
            [$this->both($this->t('My Bible reading', 'Usomaji wangu wa Biblia'), $d['chapters']), $this->both($this->t('My attendance', 'Mahudhurio yangu'), $d['visits']),
                $this->table($this->t('My spiritual growth, out of 5', 'Ukuaji wangu wa kiroho, kati ya 5'), [$this->t('Area', 'Eneo'), $this->t('First', 'Kwanza'), $this->t('Latest', 'Sasa')], $last ? collect($last['areas'])->map(fn ($v, $k) => [$this->name($names[$k]), count($d['growth']) > 1 && $d['growth'][0]['areas'][$k] !== null ? (float) $d['growth'][0]['areas'][$k] : null, $v === null ? null : (float) $v]) : []),
                $this->table($this->t('My steps on the journey', 'Hatua zangu za safari'), [$this->t('Step', 'Hatua'), $this->t('Reached', 'Hali')], collect($d['journey'])->map(fn ($s) => [$this->word('steps', $s['key']), $s['done'] ? $this->t('Yes', 'Ndiyo') : $this->t('Not yet', 'Bado')])),
                $this->table($this->t('Where I came', 'Nilikohudhuria'), [$this->t('Session', 'Kipindi'), $this->t('Times', 'Mara'), $this->t('Last', 'Mwisho')], collect($d['attended'])->map(fn ($r) => [$this->name($r, 'title'), $r['times'], $this->date($r['last'])])),
                $this->table($this->t('My contributions by fund, TZS', 'Michango yangu kwa mfuko, TZS'), [$this->t('Fund', 'Mfuko'), $this->t('Amount', 'Kiasi'), $this->t('Gifts', 'Michango')], collect($d['funds'])->map(fn ($f) => [$this->name($f), $f['value'], $f['count']]))],
        ];
    }

    private function team(array $d): array
    {
        return [
            [$this->card('Team members taking part', 'Wanatimu wanaoshiriki', $d['engaged']), $this->card('Tasks finished', 'Kazi zilizokamilika', $d['done']), [$this->t('Tasks still open', 'Kazi zilizobaki'), $d['open'], null], $this->card('Expenses, TZS', 'Matumizi, TZS', $d['spent'])],
            [$this->both($this->t('Team taking part', 'Timu inavyoshiriki'), $d['engaged']), $this->movement($this->t('Tasks', 'Kazi'), [$this->t('Finished', 'Zilizokamilika') => $d['done']['now'], $this->t('Given', 'Zilizotolewa') => $d['made']['now']]),
                $this->table($this->t('Each person in the team', 'Kila mtu kwenye timu'), [$this->t('Name', 'Jina'), $this->t('Place', 'Nafasi'), $this->t('Came', 'Alikuja'), $this->t('Last', 'Mwisho'), $this->t('Finished', 'Kazi'), $this->t('Open', 'Zilizobaki')], collect($d['people'])->map(fn ($p) => [$p['name'], $this->word('positions', $p['position']), $p['times'], $this->date($p['last']), $p['done'], $p['open']]), 2),
                $this->table($this->t('Events of the department', 'Matukio ya idara'), [$this->t('Event', 'Tukio'), $this->t('Day', 'Siku'), $this->t('Signed up', 'Walijisajili'), $this->t('Came', 'Walikuja')], collect($d['events'])->map(fn ($e) => [$this->name($e, 'title'), $this->date($e['starts_on']), $e['going'], $e['attended']]))],
        ];
    }

    private function overview(array $d): array
    {
        $c = collect($d['cards'])->keyBy('key');

        return [
            [...$c->map(fn ($x) => [$this->word('cards', $x['key']), $x['total'], $x['total_before']])->values()->all(), [$this->t('Balance, TZS', 'Salio, TZS'), $d['balance'], null], [$this->t('Not seen for 30 days', 'Hawajaonekana siku 30'), $d['drifting'], null]],
            [$this->both($this->t('Members taking part', 'Wanachama wanaoshiriki'), $c['engaged']), $this->movement($this->t('Income and expenses, TZS', 'Mapato na matumizi, TZS'), [$this->t('Income', 'Mapato') => $c['income']['now'], $this->t('Expenses', 'Matumizi') => $c['spent']['now']])],
        ];
    }

    private function members(array $d): array
    {
        $all = $d['total']['total'];
        $answers = fn (string $key, string $en, string $sw) => $this->table($this->t($en, $sw), [$this->t('Answer', 'Jibu'), $this->t('Members', 'Wanachama'), '%'], collect($d[$key]['rows'])->filter(fn ($r) => $r['value'])->map(fn ($r) => [$this->name($r, 'label'), $r['value'], $this->percent($r['value'], collect($d[$key]['rows'])->sum('value'))]));
        $months = collect($d['cohorts'])->max(fn ($c) => count($c['kept'])) ?? 0;

        return [
            [$this->card('Active members', 'Wanachama hai', $d['total']), $this->card('Joined', 'Waliojiunga', $d['joined']), [$this->t('Waiting for approval', 'Wanaosubiri idhini'), $d['waiting'], null], [$this->t('Suspended', 'Waliosimamishwa'), $d['suspended'], null], [$this->t('Deactivated', 'Akaunti zilizozimwa'), $d['inactive'], null]],
            [$this->movement($this->t('Growth of membership', 'Ukuaji wa wanachama'), [$this->t('Members', 'Wanachama') => $d['total']['now'], $this->t('New', 'Wapya') => $d['joined']['now']]),
                $this->table($this->t('Do new members stay? Percentage taking part in each month after joining', 'Je, wanachama wapya wanabaki? Asilimia walioshiriki kila mwezi baada ya kujiunga'), [$this->t('Joined in', 'Walijiunga'), $this->t('People', 'Watu'), ...array_map('strval', $months ? range(0, $months - 1) : [])], collect($d['cohorts'])->map(fn ($c) => [substr($this->date($c['month'].'-01'), 2), $c['size'], ...array_pad(array_map(fn ($v) => "$v%", $c['kept']), $months, '')])),
                $this->table($this->t('Steps on the journey', 'Hatua za safari'), [$this->t('Step', 'Hatua'), $this->t('Members', 'Wanachama'), '%'], collect($d['journey'])->map(fn ($s) => [$this->word('steps', $s['key']), $s['value'], $this->percent($s['value'], $all)]), 1, true),
                $answers('age', 'Age', 'Umri'), $answers('gender', 'Gender', 'Jinsia'), $answers('work', 'Type of work', 'Aina ya kazi'), $answers('heard', 'How they heard about KDTC', 'Walivyoisikia KDTC'),
                $this->table($this->t('By region', 'Kwa mkoa'), [$this->t('Region', 'Mkoa'), $this->t('Members', 'Wanachama'), '%', $this->t('Joined', 'Wapya'), $this->t('Graduated', 'Wamehitimu')], collect($d['regions'])->map(fn ($r) => [$r['name'] ?: $this->t('Not given', 'Haijajazwa'), $r['members'], $this->percent($r['members'], $all), $r['joined'], $r['graduated']]))],
        ];
    }

    private function engagement(array $d): array
    {
        $often = fn ($r) => $r['from'] === 0 ? $this->t('Not once', 'Hata mara moja') : ($r['to'] === null ? $this->t("{$r['from']} times or more", "Mara {$r['from']} au zaidi") : $this->t("{$r['from']} to {$r['to']} times", "Mara {$r['from']} hadi {$r['to']}"));

        return [
            [$this->card('Members taking part', 'Wanachama wanaoshiriki', $d['engaged']), $this->card('Attendances', 'Mahudhurio', $d['visits']), [$this->t('Not seen for 30 days', 'Hawajaonekana siku 30'), $d['drifting']['count'], null]],
            [$this->both($this->t('Members taking part', 'Wanachama wanaoshiriki'), $d['engaged']), ...($d['sessions'] ? [$this->movement($this->t('Average attendance at weekly sessions', 'Wastani wa mahudhurio ya vipindi vya kila wiki'), collect($d['sessions'])->mapWithKeys(fn ($s) => [$this->name($s, 'title') => $s['now']])->all())] : []),
                $this->table($this->t('How often members come', 'Wanachama wanakuja mara ngapi'), [$this->t('Attendances', 'Mahudhurio'), $this->t('Members', 'Wanachama'), '%'], collect($d['often'])->map(fn ($r) => [$often($r), $r['value'], $this->percent($r['value'], $d['engaged']['of'])]), 1, true),
                $this->table($this->t('Each session and programme', 'Kila kipindi na programu'), [$this->t('Name', 'Jina'), $this->t('Average', 'Wastani'), $this->t('Before', 'Kabla'), $this->t('Highest', 'Juu zaidi'), $this->t('Held', 'Vipindi'), $this->t('Recorded', 'Rekodi')], collect($d['table'])->map(fn ($r) => [$this->name($r, 'title'), $r['average'], $r['before'], $r['best'], $r['held'], $r['recorded']])),
                $this->table($this->t('People to call: not seen for 30 days', 'Watu wa kupigiwa: hawajaonekana siku 30'), [$this->t('Name', 'Jina'), $this->t('Last seen', 'Mara ya mwisho')], collect($d['drifting']['people'] ?? [])->map(fn ($p) => [$p['name'], $this->date($p['last'])]))],
        ];
    }

    private function discipleship(array $d): array
    {
        return [
            [$this->card('Class lessons taken', 'Masomo yaliyohudhuriwa', $d['lessons']), $this->card('Graduates', 'Waliohitimu', $d['graduates']), $this->card('Certificates', 'Vyeti', $d['certificates']), $this->card('Bible readers', 'Wasomaji wa Biblia', $d['readers']), ...$this->blockCards($d['tests'])],
            [...$this->blockTables($d['tests']), $this->both($this->t('Bible chapters read', 'Sura za Biblia zilizosomwa'), $d['chapters']),
                $this->table($this->t('Members who have passed each week', 'Wanachama waliopita kila wiki'), [$this->t('Week', 'Wiki'), $this->t('Members', 'Wanachama')], collect($d['weeks'])->map(fn ($w) => [$this->t('Week ', 'Wiki ya ').$w['week'], $w['value']]), 1, true),
                $this->table($this->t('Attendance in each class, lesson by lesson', 'Mahudhurio ya kila darasa, somo kwa somo'), [$this->t('Class', 'Darasa'), $this->t('All', 'Wote'), ...array_map(fn ($w) => (string) $w, range(1, $most = max(10, min(14, collect($d['classes'])->max(fn ($c) => count($c['weeks'])) ?? 10))))], collect($d['classes'])->map(fn ($c) => [$this->t($c['name_en'] ?: $c['name'], $c['name']), $c['students'], ...array_slice(array_pad(collect($c['weeks'])->all(), $most, null), 0, $most)])),
                $this->table($this->t('Spiritual growth, averages out of 5', 'Ukuaji wa kiroho, wastani kati ya 5'), [$this->t('Area', 'Eneo'), $this->t('First', 'Kwanza'), $this->t('Latest', 'Sasa')], collect($d['growth'])->filter(fn ($g) => $g['now'] !== null)->map(fn ($g) => [$this->name($g), $g['first'] === null ? null : (float) $g['first'], (float) $g['now']]))],
        ];
    }

    private function finance(array $d): array
    {
        return [
            [$this->card('Income, TZS', 'Mapato, TZS', $d['income']), $this->card('Expenses, TZS', 'Matumizi, TZS', $d['spent']), $this->card('Balance, TZS', 'Salio, TZS', $d['balance']), $this->card('Members who gave', 'Wanachama waliochangia', $d['givers']), [$this->t('Average gift, TZS', 'Wastani wa mchango, TZS'), $d['gift']['average'], $d['gift']['average_before']], ...($d['runway'] ? [[$this->t('Months the balance covers', 'Miezi ambayo salio linatosha'), (float) $d['runway'], null]] : [])],
            [$this->movement($this->t('Income, expenses and balance, TZS', 'Mapato, matumizi na salio, TZS'), [$this->t('Income', 'Mapato') => $d['income']['now'], $this->t('Expenses', 'Matumizi') => $d['spent']['now'], $this->t('Balance', 'Salio') => $d['balance']['now'], $this->t('Givers', 'Wachangiaji') => $d['givers']['now']]),
                $this->table($this->t('Each fund, TZS', 'Kila mfuko, TZS'), [$this->t('Fund', 'Mfuko'), $this->t('In', 'Mapato'), $this->t('Before', 'Kabla'), $this->t('Out', 'Matumizi'), $this->t('Balance now', 'Salio sasa')], collect($d['funds'])->map(fn ($f) => [$this->name($f), $f['in'], $f['before'], $f['out'], $f['balance']])),
                $this->table($this->t('Each project, TZS', 'Kila mradi, TZS'), [$this->t('Project', 'Mradi'), $this->t('This period', 'Kipindi hiki'), $this->t('Before', 'Kabla'), $this->t('In total', 'Jumla'), $this->t('Budget', 'Bajeti'), $this->t('Used', 'Imetumika')], collect($d['projects'])->map(fn ($p) => [$this->name($p), $p['spent'], $p['before'], $p['all'], $p['budget'] ?: null, $p['budget'] ? $this->percent($p['all'], $p['budget']) : ''])),
                $this->table($this->t('How people pay, TZS', 'Njia za malipo, TZS'), [$this->t('Method', 'Njia'), $this->t('Amount', 'Kiasi'), $this->t('Gifts', 'Michango')], collect($d['methods'])->map(fn ($m) => [$m['label'], $m['value'], $m['count']])),
                $this->table($this->t('Pledges, TZS', 'Ahadi, TZS'), [$this->t('Pledges', 'Ahadi'), $this->t('Promised', 'Zilizoahidiwa'), $this->t('Paid', 'Zilizolipwa')], $d['pledges']['count'] ? [[(string) $d['pledges']['count'], $d['pledges']['amount'], $d['pledges']['paid']]] : [])],
        ];
    }

    private function departments(array $d): array
    {
        return [
            [$this->card('Tasks finished', 'Kazi zilizokamilika', $d['done']), $this->card('New tasks', 'Kazi mpya', $d['made'])],
            [$this->movement($this->t('Tasks', 'Kazi'), [$this->t('Finished', 'Zilizokamilika') => $d['done']['now'], $this->t('Given', 'Zilizotolewa') => $d['made']['now']]),
                $this->table($this->t('People and work', 'Watu na kazi'), [$this->t('Department', 'Idara'), $this->t('People', 'Watu'), $this->t('Taking part', 'Washiriki'), $this->t('Events', 'Matukio'), $this->t('Finished', 'Kazi'), $this->t('Open', 'Zimebaki'), $this->t('Late', 'Zachelewa')], collect($d['rows'])->map(fn ($r) => [$this->name($r), $r['people'], $r['engaged'], $r['events'], $r['done'], $r['open'], $r['late']])),
                $this->table($this->t("Budget and spending, {$d['year']}, TZS", "Bajeti na matumizi, {$d['year']}, TZS"), [$this->t('Department', 'Idara'), $this->t('Budget', 'Bajeti'), $this->t('Spent', 'Matumizi'), $this->t('Used', 'Imetumika')], collect($d['rows'])->map(fn ($r) => [$this->name($r), $r['budget'] ?: null, $r['spent'], $r['budget'] ? $this->percent($r['spent'], $r['budget']) : '']))],
        ];
    }

    private function partners(array $d): array
    {
        return [
            [$this->card('Partners', 'Washirika', $d['total']), $this->card('Requests for partnership', 'Maombi ya ushirika', $d['requests']), $this->card('Requests for training', 'Maombi ya mafunzo', $d['training']), [$this->t('Requests waiting', 'Maombi yanayosubiri'), $d['status']['pending'], null]],
            [$this->movement($this->t('Growth of partners and requests', 'Ukuaji wa washirika na maombi'), [$this->t('Partners', 'Washirika') => $d['total']['now'], $this->t('Partnership', 'Ushirika') => $d['requests']['now'], $this->t('Training', 'Mafunzo') => $d['training']['now']]),
                $this->table($this->t('Results of each partner', 'Matokeo ya kila mshirika'), [$this->t('Name', 'Jina'), $this->t('Place', 'Mahali'), $this->t('Classes', 'Madarasa'), $this->t('Trained', 'Waliofundishwa'), $this->t('Graduated', 'Waliohitimu')], collect($d['rows'])->map(fn ($r) => [$r['name'], $r['place'], $r['classes'], $r['trained'], $r['graduated']]), 2),
                $this->table($this->t('Training topics asked for', 'Mada za mafunzo zinazoombwa'), [$this->t('Topic', 'Mada'), $this->t('Requests', 'Maombi')], collect($d['topics'])->map(fn ($x) => [$x['label'], $x['value']]))],
        ];
    }

    private function community(array $d): array
    {
        return [
            [$this->card('Testimonies', 'Shuhuda', $d['testimonies']), $this->card('Prayer requests', 'Maombi ya kuombewa', $d['prayers']), [$this->t('Prayers answered', 'Maombi yaliyojibiwa'), $d['answered'], null], $this->card('Follow-ups', 'Ufuatiliaji', $d['care']), ...$this->blockCards($d['reach'])],
            [$this->movement($this->t('Testimonies, prayer and care', 'Shuhuda, maombi na ufuatiliaji'), [$this->t('Testimonies', 'Shuhuda') => $d['testimonies']['now'], $this->t('Prayer requests', 'Maombi') => $d['prayers']['now'], $this->t('Follow-ups', 'Ufuatiliaji') => $d['care']['now']]),
                $this->table($this->t('Testimonies by subject', 'Shuhuda kwa mada'), [$this->t('Subject', 'Mada'), $this->t('Number', 'Idadi')], collect($d['categories'])->map(fn ($c) => [Choices::word('testimonies', $c['key']), $c['value']]), 1, true),
                $this->table($this->t('Why members were followed up', 'Sababu za kufuatiliwa'), [$this->t('Reason', 'Sababu'), $this->t('Opened', 'Zilizofunguliwa'), $this->t('Finished', 'Zilizokamilika')], collect($d['reasons'])->map(fn ($r) => [Choices::word('care', $r['key']), $r['opened'], $r['done']])),
                $this->table($this->t('The library', 'Maktaba'), [$this->t('Kind', 'Aina'), $this->t('Number', 'Idadi')], collect($d['library'])->map(fn ($k) => [$this->word('kinds', $k['key']), $k['value']]))],
        ];
    }

    private function salvation(array $d): array
    {
        [$s, $st] = [$d['sum'], $d['sum']['standing']];

        return [
            [$this->card('To follow up about salvation', 'Wa kufuatiliwa kuhusu wokovu', $d['asked']), $this->card('Finished by KDTC', 'Waliokamilishwa na KDTC', $d['closed']), $this->card('Received Jesus', 'Waliompokea Yesu', $d['received']), $this->card('Already saved, finished the short journey', 'Waliookoka waliomaliza Safari Fupi', $d['journey']['saved'])],
            [$this->table($this->t('Salvation status', 'Hali ya wokovu'), [$this->t('Status', 'Hali'), $this->t('People', 'Watu')], self::status($s, fn ($en, $sw) => $this->t($en, $sw))),
                $this->table($this->t('Results of those finished', 'Matokeo ya waliokamilishwa'), [$this->t('Result', 'Matokeo'), $this->t('People', 'Watu')], self::results($s, fn ($en, $sw) => $this->t($en, $sw)), 1, true),
                $this->table($this->t('What active members say today', 'Wanachama hai wanavyosema leo'), [$this->t('Answer', 'Jibu'), $this->t('Members', 'Wanachama')], self::standing($s, fn ($en, $sw) => $this->t($en, $sw)), 1, true),
                $this->movement($this->t('Movement', 'Mwenendo'), [$this->t('To follow up', 'Wa kufuatiliwa') => $d['asked']['now'], $this->t('Finished', 'Waliokamilishwa') => $d['closed']['now'], $this->t('Received Jesus', 'Waliompokea Yesu') => $d['received']['now'], $this->t('Already saved, finished the short journey', 'Waliookoka waliomaliza Safari Fupi') => $d['journey']['saved']['now']]),
                $this->table($this->t('By region', 'Kwa mkoa'), [$this->t('Region', 'Mkoa'), $this->t('To follow up', 'Wa kufuatiliwa'), $this->t('Received Jesus', 'Waliompokea Yesu')], collect($d['regions'])->map(fn ($r) => [$r['name'] ?: $this->t('Not given', 'Haijajazwa'), $r['asked'], $r['received']])),
                $this->table($this->t('Gender', 'Jinsia'), [$this->t('Gender', 'Jinsia'), $this->t('To follow up', 'Wa kufuatiliwa')], collect($d['gender'])->map(fn ($r) => [$this->name($r, 'label'), $r['value']]), 1, true),
                $this->table($this->t('Age group', 'Umri'), [$this->t('Age group', 'Umri'), $this->t('To follow up', 'Wa kufuatiliwa')], collect($d['age_group'])->map(fn ($r) => [$this->name($r, 'label'), $r['value']]), 1, true)],
        ];
    }

    /** Rows of SalvationReport::build, also used by the KDTC report. $t(English, Swahili) chooses the language. */
    public static function status(array $s, callable $t): array
    {
        return [[$t('To follow up about salvation', 'Wa kufuatiliwa kuhusu wokovu'), $s['asked']], [$t('of these, not members', 'kati yao, wasio wanachama'), $s['visitors']], [$t('Waiting for someone to be chosen', 'Wanasubiri kupewa mtu'), $s['waiting']], [$t('Being followed up', 'Wanafuatiliwa'), $s['progress']],
            [$t('Finished by KDTC', 'Waliokamilishwa na KDTC'), $s['done']], [$t('Members saved in this period', 'Wanachama waliookoka kipindi hiki'), $s['members_saved']], [$t('Already saved, finished the short journey', 'Waliookoka tayari, waliomaliza Safari Fupi'), $s['ends']['saved']], [$t('Not yet saved, finished the short journey', 'Ambao bado hawajaokoka, waliomaliza Safari Fupi'), $s['ends']['others']]];
    }

    public static function results(array $s, callable $t): array { return collect($s['results'])->map(fn ($r) => [$t(...(FollowUp::RESULTS[$r['key']] ?? ['Not recorded', 'Hayakurekodiwa'])), $r['value']])->all(); }

    public static function standing(array $s, callable $t): array
    {
        return collect(['saved' => ['Saved', 'Wameokoka'], 'ready' => ['Ready to be saved', 'Wako tayari kuokoka'], 'talk' => ['Want to talk first', 'Wanataka kuzungumza kwanza'], 'not_yet' => ['Not yet', 'Bado'], 'unknown' => ['Have not answered', 'Hawajajibu']])->map(fn ($w, $k) => [$t(...$w), $s['standing'][$k]])->values()->all();
    }

    // ---------- Files ----------

    private function period(array $parts): string { $d = reset($parts); return $this->date($d['from']).' – '.$this->date($d['to']); }

    private function before(array $parts): string { $d = reset($parts); return $this->t('Compared with ', 'Inalinganishwa na ').$this->date($d['before'][0]).' – '.$this->date($d['before'][1]); }

    public function docx(array $parts, string $path, array $signed = []): void
    {
        $title = $this->t('Analytical report', 'Ripoti ya uchambuzi');
        $d = new DocxWriter("KDTC $title", "KDTC · $title", public_path('logo.png'));
        $d->cover('Kingdom Discipleship Training Centre', $title, $this->period($parts), $this->before($parts));
        $show = fn ($v) => $v === null ? '–' : (is_int($v) ? number_format($v) : (is_float($v) ? number_format($v, 1) : (string) $v));
        foreach ($this->sections($parts) as $i => $s) {
            $d->heading($s['title'], 1, $i > 0);
            $d->table([$this->t('Measure', 'Kipimo'), $this->t('This period', 'Kipindi hiki'), $this->t('Before', 'Kabla'), $this->t('Change', 'Badiliko')], array_map(fn ($c) => [$c[0], $show($c[1]), $show($c[2]), $this->change($c[1], $c[2])], $s['cards']), ['widths' => [46, 20, 18, 16]]);
            foreach ($s['tables'] as $x) {
                $d->heading($x['title'], 2);
                if ($x['bars'] ?? false) {
                    $top = max(1, ...array_map(fn ($r) => (int) $r[1], $x['rows']));
                    $d->bars(array_map(fn ($r) => [$r[0], $show($r[1]).(($r[2] ?? '') !== '' ? " ({$r[2]})" : ''), $r[1] / $top], $x['rows']));

                    continue;
                }
                $many = count($x['head']);
                $first = $many > 5 ? 22 : ($many > 4 ? 28 : 40);
                $d->table($x['head'], array_map(fn ($r) => array_map($show, $r), $x['rows']), ['widths' => [$first, ...array_fill(0, $many - 1, (100 - $first) / max(1, $many - 1))], 'left' => $x['left'] ?? 1]);
            }
        }
        $signed && $d->signed(array_map(fn ($s) => ['image' => base64_decode(substr($s['image'], 22)), 'name' => $s['name'], 'role' => $this->t($s['role_en'], $s['role_sw']), 'day' => $this->date($s['signed'])], $signed));
        $d->save($path);
    }

    public function excel(array $parts, string $path, array $signed = []): void
    {
        $book = new XlsxWriter;
        foreach ($this->sections($parts) as $s) {
            $rows = [['title', ['KDTC · '.$s['title']]], [null, [$this->period($parts)]], [null, [$this->before($parts)]], [null, []],
                ['head', [$this->t('Measure', 'Kipimo'), $this->t('This period', 'Kipindi hiki'), $this->t('Before', 'Kabla'), $this->t('Change', 'Badiliko')]], ...array_map(fn ($c) => [null, [$c[0], $c[1], $c[2], $this->change($c[1], $c[2])]], $s['cards'])];
            foreach ($s['tables'] as $x) {
                $rows = [...$rows, [null, []], ['title', [$x['title']]], ['head', $x['head']], ...array_map(fn ($r) => [null, $r], $x['rows'])];
            }
            $book->sheet($s['title'], $rows);
        }
        $signed && $book->sheet($this->t('Signatures', 'Saini'), array_map(fn ($s) => [null, [$this->t($s['role_en'], $s['role_sw']), $s['name'], $this->date($s['signed'])]], $signed));
        $book->save($path);
    }

    private function change(int|float|null $now, int|float|null $before): string
    {
        return $now === null || $before === null ? '' : ($now == $before ? '0%' : (! $before ? $this->t('new', 'mpya') : sprintf('%+d%%', round(($now - $before) / abs($before) * 100))));
    }
}
