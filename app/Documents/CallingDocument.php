<?php

namespace App\Documents;

use App\Support\Choices;

/** Word reports of the calling discovery: one person, and the overview for leaders. */
class CallingDocument
{
    private const MONTHS = ['sw' => ['Januari', 'Februari', 'Machi', 'Aprili', 'Mei', 'Juni', 'Julai', 'Agosti', 'Septemba', 'Oktoba', 'Novemba', 'Desemba'], 'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']];

    private function t(string $en, string $sw): string { return app()->isLocale('sw') ? $sw : $en; }

    private function date(string $day): string { return (int) substr($day, 8, 2).' '.self::MONTHS[app()->getLocale() === 'sw' ? 'sw' : 'en'][(int) substr($day, 5, 2) - 1].' '.substr($day, 0, 4); }

    private function word(string $path): string|array { return config("calling.$path.".(app()->isLocale('sw') ? 'sw' : 'en')); }

    private function names(string $group, array $keys): string { return implode(', ', array_map(fn ($k) => Choices::word($group, $k), $keys)); }

    private function open(string $title, string $line, bool $sample): DocxWriter
    {
        $d = new DocxWriter("KDTC $title", "KDTC · $title", public_path('logo.png'));
        $d->letterhead('Kingdom Discipleship Training Centre', $title, $line);

        return $sample ? $d->text($this->t('Example only. No real people.', 'Mfano tu. Si watu halisi.'), ['bold' => true]) : $d;
    }

    /** @param array $signed from App\Services\Papers */
    private function drawn(array $signed): array { return array_map(fn ($s) => ['image' => base64_decode(substr($s['image'], 22)), 'name' => $s['name'], 'role' => $this->t($s['role_en'], $s['role_sw']), 'day' => $this->date($s['signed'])], $signed); }

    public function person(string $name, array $r, string $path, bool $sample = false, array $signed = []): void
    {
        $d = $this->open($this->t('Biblical calling report', 'Ripoti ya wito wa kibiblia'), $name.' · '.$this->date($r['date']), $sample);
        $percent = array_column($r['scores'], 'percent', 'key');
        $d->heading($this->t('All seven areas', 'Maeneo yote saba'))
            ->bars(array_map(fn ($s) => [$this->word("categories.{$s['key']}.title"), $s['percent'].'%', $s['percent'] / 100, in_array($s['key'], [$r['primary'], $r['secondary']], true) ? DocxWriter::GREEN : '8FB5AF'], $r['scores']));
        foreach ([[$r['primary'], $this->t('First focus', 'Mkazo wa kwanza')], [$r['secondary'], $this->t('Second focus', 'Mkazo wa pili')]] as [$k, $label]) {
            $d->heading($label.': '.$this->word("categories.$k.title").' ('.$percent[$k].'%)')
                ->text($this->word("categories.$k.instinct").'. '.$this->word("categories.$k.verse").'.')
                ->heading($this->t('Where to focus', 'Mahali pa kuweka nguvu'), 2)->bullets($this->word("categories.$k.focus"))
                ->heading($this->t('What to watch for', 'Mambo ya kuangalia'), 2)->bullets($this->word("categories.$k.watch"));
        }
        $tags = array_filter(['heart' => $r['heart'], 'abilities' => $r['abilities'], 'experiences' => $r['experiences'] ?? []]);
        if ($tags) {
            $labels = ['heart' => $this->t('Heart', 'Moyo na mzigo'), 'abilities' => $this->t('Abilities', 'Ujuzi'), 'experiences' => $this->t('Experiences', 'Uliyopitia')];
            $d->heading($this->t('Heart, abilities and experiences', 'Moyo, ujuzi na uliyopitia'))
                ->table([$this->t('Part', 'Sehemu'), $this->t('Chosen', 'Alichochagua')], array_map(fn ($g) => [$labels[$g], $this->names($g, $tags[$g])], array_keys($tags)), ['widths' => [30, 70], 'left' => 2]);
        }
        $d->heading($this->t('30 days to confirm', 'Siku 30 za kuthibitisha'))
            ->text($this->t('Until ', 'Hadi ').$this->date(date('Y-m-d', strtotime($r['date'].' +30 days'))).'. '.$this->word("categories.{$r['primary']}.confirm"))
            ->text($this->t('Calling is confirmed in community, with prayer and Scripture. This is a starting point, not the final word.', 'Wito huthibitishwa kwenye ushirika, kwa maombi na Maandiko. Huu ni mwanzo, si uamuzi wa mwisho.'));
        // Whoever has not signed on the screen has a line to sign on paper.
        $lines = array_diff_key(['member' => $this->t('Member', 'Mwanachama'), 'mentor' => $this->t('Leader or mentor', 'Kiongozi au mshauri')], array_flip(array_column($signed, 'place')));
        $signed ? $d->signed([...$this->drawn($signed), ...array_map(fn ($name) => ['image' => null, 'name' => $name, 'role' => '', 'day' => null], array_values($lines))]) : $d->signatures(...array_values($lines));
        $d->save($path);
    }

    /** @param array $rows members with department (name) and result */
    public function overview(array $rows, int $members, string $scope, string $path, bool $sample = false, array $signed = []): void
    {
        $d = $this->open($this->t('Members’ giftings', 'Vipawa vya wanachama'), $scope.' · '.$this->date(now()->toDateString()), $sample);
        $first = array_count_values(array_map(fn ($m) => $m['result']['primary'], $rows));
        $second = array_count_values(array_map(fn ($m) => $m['result']['secondary'], $rows));
        arsort($first);
        $d->figures([[(string) count($rows), $this->t('Finished', 'Waliomaliza')], [(string) $members, $this->t('Members', 'Wanachama')], [$members ? round(count($rows) / $members * 100).'%' : '–', $this->t('Took part', 'Walioshiriki')]]);
        if ($rows) {
            $count = fn (array $by, string $k) => (string) ($by[$k] ?? 0);
            $keys = array_keys($first + array_flip(array_keys(config('calling.categories'))));
            $d->heading($this->t('Gifts among the members', 'Vipawa kati ya wanachama'))
                ->bars(array_map(fn ($k) => [$this->word("categories.$k.title"), $count($first + [], $k), ($first[$k] ?? 0) / max($first)], $keys))
                ->table([$this->t('Gift', 'Kipawa'), $this->t('First', 'Ya kwanza'), $this->t('Second', 'Ya pili')], array_map(fn ($k) => [$this->word("categories.$k.title"), $count($first, $k), $count($second, $k)], $keys), ['widths' => [60, 20, 20]]);
            $hearts = array_count_values(array_merge(...array_map(fn ($m) => $m['result']['heart'], $rows)));
            arsort($hearts);
            if ($hearts) {
                $d->heading($this->t('What members care about', 'Mizigo ya wanachama'))->bars(array_map(fn ($k) => [Choices::word('heart', $k), (string) $hearts[$k], $hearts[$k] / max($hearts), DocxWriter::AMBER], array_keys($hearts)));
            }
            $d->heading($this->t('Member by member', 'Mwanachama mmoja mmoja'))
                ->table([$this->t('Name', 'Jina'), $this->t('Department', 'Idara'), $this->t('First gift', 'Kipawa cha kwanza'), $this->t('Second gift', 'Kipawa cha pili'), $this->t('Heart', 'Moyo na mzigo')],
                    array_map(fn ($m) => [$m['name'], $m['department'] ?? '–', $this->word("categories.{$m['result']['primary']}.title"), $this->word("categories.{$m['result']['secondary']}.title"), $this->names('heart', $m['result']['heart'])], $rows), ['widths' => [21, 17, 19, 19, 24], 'left' => 5]);
        }
        $d->text($this->t('For placing people in teams and mentorship. Talk with each person before deciding, and keep this private.', 'Ni kwa ajili ya kuwapanga watu kwenye timu na ulezi. Zungumza na kila mtu kabla ya kuamua, na itunze kwa siri.'), ['color' => '4B656C', 'size' => 20]);
        $signed && $d->signed($this->drawn($signed));
        $d->save($path);
    }
}
