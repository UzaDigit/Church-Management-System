<?php

namespace App\Documents;

use App\Models\Certificate;

/**
 * Draws the KDTC certificate as a PDF: the printed design as a picture, with the name, number and day in real text on top.
 * Other classes than the journey have the same design in another colour (config/certificates.php), with their name written here. Needs no package. Positions are in pixels of the picture (2290 x 1624), the same as in resources/js/components/CertificateCard.vue.
 */
class CertificatePdf
{
    private const PIXELS = [2290, 1624];

    private const PAGE = [841.89, 595.28];   // A4, landscape

    private const TITLE = ['size' => 78, 'gap' => 4.5, 'width' => 1700];

    private array $deep;

    private array $fonts;

    private string $text = '';

    /** The design with the signatures, when this server has the key to it; otherwise the design with empty signature lines. */
    public static function design(string $key = 'journey'): string
    {
        $name = config("certificates.$key.file") ?? 'other';
        $secret = base64_decode((string) config('kdtc.certificate_key'), true);
        if ($secret && strlen($secret) === 32) {
            $sealed = file_get_contents(resource_path("certificate/$name.signed"));
            $open = openssl_decrypt(substr($sealed, 28), 'aes-256-gcm', $secret, OPENSSL_RAW_DATA, substr($sealed, 0, 12), substr($sealed, 12, 16));
            if ($open !== false) {
                return $open;
            }
        }

        return self::unsigned($key);
    }

    private static function unsigned(string $key): string { return file_get_contents(resource_path('certificate/'.(config("certificates.$key.file") ?? 'other').'.jpg')); }

    /** Colours, and for other classes the words above and in the title: [line, line]. The same for the screen and the PDF. */
    public static function look(Certificate $c): array
    {
        $colours = array_intersect_key(config("certificates.{$c->design}") ?? config('certificates.other'), ['main' => 1, 'deep' => 1]);
        if ($c->design === 'journey') {
            return $colours;
        }
        $widths = json_decode(file_get_contents(resource_path('certificate/fonts.json')), true)['title']['widths'];
        $wide = fn (string $t) => array_sum(array_map(fn ($b) => $widths[ord($b) - 32] ?? 0, str_split(self::latin($t) ?: ' '))) * self::TITLE['size'] / 1000 + strlen(self::latin($t)) * self::TITLE['gap'];
        $title = mb_strtoupper((string) $c->course_en);
        $lines = [$title];
        if ($wide($title) > self::TITLE['width']) {
            // After a colon when both halves fit, otherwise where the two lines are most even.
            $words = explode(' ', $title);
            $cuts = collect(range(1, max(1, count($words) - 1)))->map(fn ($n) => [implode(' ', array_slice($words, 0, $n)), implode(' ', array_slice($words, $n))]);
            $lines = array_values(array_filter($cuts->first(fn ($x) => str_ends_with($x[0], ':') && max($wide($x[0]), $wide($x[1])) <= self::TITLE['width']) ?? $cuts->sortBy(fn ($x) => max($wide($x[0]), $wide($x[1])))->first()));
        }
        $scale = min(1, self::TITLE['width'] / max(1, ...array_map($wide, $lines)));

        return $colours + ['attended' => "has attended {$c->attended} for", 'lines' => $lines, 'size' => round(self::TITLE['size'] * $scale, 1)];
    }

    /** $signed false leaves the signature lines empty, for the example that anyone may open. */
    public function make(Certificate $c, bool $sample = false, bool $signed = true): string
    {
        [$name, $number, $day, $look] = [$c->name, $c->number, (string) $c->awarded_on, self::look($c)];
        [$main, $this->deep] = array_map(fn ($hex) => array_map(fn ($x) => hexdec($x) / 255, str_split(substr($hex, 1), 2)), [$look['main'], $look['deep']]);
        $this->fonts = json_decode(file_get_contents(resource_path('certificate/fonts.json')), true);
        if (! isset($look['lines'])) {
            unset($this->fonts['title']);   // the title of the journey is in the picture
        }
        $this->text = '';
        $this->write('number', $number, 48.4, 2104, 168, $this->deep, 'right');
        $name = self::latin($name);
        // Long names are made smaller so that they stay on the dotted line.
        $this->write('name', $name, min(80.7, 1380 / max(0.1, $this->width('name', $name, 1))), 1116, 662, $main, 'centre', 2.2);
        if (isset($look['lines'])) {
            $this->write('date', $look['attended'], 76, 1130, 864, $this->deep, 'centre');
            foreach ($look['lines'] as $i => $line) {
                $this->write('title', self::latin($line), $look['size'], 1122, (count($look['lines']) === 1 ? 1005 : 970) + $i * 90, $this->deep, 'centre', 0, self::TITLE['gap']);
            }
        }
        [$y, $m, $d] = array_map('intval', explode('-', $day));
        $end = in_array($d % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$d % 10] ?? 'th');
        $month = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'][$m - 1];
        $size = 56.5;
        $parts = [["Awarded on $d", $size, 0], [$end, $size * .6, 21], [" $month $y", $size, 0]];
        $x = 1116 - array_sum(array_map(fn ($p) => $this->width('date', $p[0], $p[1]), $parts)) / 2;
        foreach ($parts as [$words, $s, $up]) {
            $this->write('date', $words, $s, $x, 1166 - $up, $this->deep);
            $x += $this->width('date', $words, $s);
        }
        if ($sample) {
            $this->text .= '/Pale gs 0.79 0.5 0 rg BT /F1 120 Tf 0.819 0.574 -0.574 0.819 290 170 Tm ('.$this->escape('MFANO').") Tj ET\n";
        }

        return $this->build("$number, $name", $signed ? self::design($c->design) : self::unsigned($c->design));
    }

    private static function latin(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', iconv('UTF-8', 'WINDOWS-1252//TRANSLIT//IGNORE', $text) ?: ''));
    }

    private function width(string $font, string $text, float $size): float
    {
        $sum = 0;
        foreach (str_split($text) as $c) {
            $sum += $this->fonts[$font]['widths'][ord($c) - 32] ?? 0;
        }

        return $sum * $size / 1000;
    }

    private function escape(string $text): string { return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text); }

    private function write(string $font, string $text, float $size, float $x, float $y, array $colour, string $align = 'left', float $thicker = 0, float $gap = 0): void
    {
        $x -= ($this->width($font, $text, $size) + $gap * max(0, strlen($text) - 1)) * ['left' => 0, 'centre' => .5, 'right' => 1][$align];
        [$sx, $sy] = [self::PAGE[0] / self::PIXELS[0], self::PAGE[1] / self::PIXELS[1]];
        $id = 'F'.(array_search($font, array_keys($this->fonts), true) + 1);
        $rgb = vsprintf('%.3F %.3F %.3F', $colour);
        $this->text .= sprintf("%s rg %s RG BT /%s %.3F Tf %.3F Tc %s %.3F %.3F Td (%s) Tj ET\n", $rgb, $rgb, $id, $size * $sx, $gap * $sx, $thicker ? sprintf('2 Tr %.3F w', $thicker * $sx) : '0 Tr', $x * $sx, self::PAGE[1] - $y * $sy, $this->escape($text));
    }

    private function build(string $title, string $design): string
    {
        [$w, $h] = getimagesizefromstring($design);
        $stream = fn (string $head, string $data) => "<< $head /Length ".strlen($data)." >>\nstream\n$data\nendstream";
        $page = sprintf("q %.2F 0 0 %.2F 0 0 cm /Im Do Q\n", ...self::PAGE).$this->text;
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R /ViewerPreferences << /DisplayDocTitle true >> >>', 2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            4 => $stream('/Filter /FlateDecode', gzcompress($page)), 5 => $stream("/Type /XObject /Subtype /Image /Width $w /Height $h /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode", $design),
            6 => '<< /Title ('.$this->escape($title).') /Author (Kingdom Discipleship Training Centre) >>',
        ];
        $n = 7;
        $list = '';
        foreach (array_keys($this->fonts) as $i => $font) {
            $f = $this->fonts[$font];
            $file = file_get_contents(resource_path("certificate/$font.ttf"));
            $list .= '/F'.($i + 1)." $n 0 R ";
            $objects[$n] = "<< /Type /Font /Subtype /TrueType /BaseFont /{$f['ps']} /FirstChar 32 /LastChar 255 /Widths [".implode(' ', $f['widths']).'] /Encoding /WinAnsiEncoding /FontDescriptor '.($n + 1).' 0 R >>';
            $objects[$n + 1] = "<< /Type /FontDescriptor /FontName /{$f['ps']} /Flags 32 /FontBBox [".implode(' ', $f['bbox'])."] /ItalicAngle {$f['italic']} /Ascent {$f['ascent']} /Descent {$f['descent']} /CapHeight 700 /StemV 90 /FontFile2 ".($n + 2).' 0 R >>';
            $objects[$n + 2] = $stream('/Filter /FlateDecode /Length1 '.strlen($file), gzcompress($file));
            $n += 3;
        }
        $objects[3] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /XObject << /Im 5 0 R >> /Font << %s>> /ExtGState << /Pale << /ca 0.28 >> >> >> /Contents 4 0 R >>', ...[...self::PAGE, $list]);
        ksort($objects);
        $pdf = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n";
        $at = [];
        foreach ($objects as $id => $body) {
            $at[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $start = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n".implode('', array_map(fn ($o) => sprintf("%010d 00000 n \n", $o), $at));

        return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R /Info 6 0 R >>\nstartxref\n$start\n%%EOF\n";
    }
}
