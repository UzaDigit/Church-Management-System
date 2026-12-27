<?php

namespace App\Documents;

use ZipArchive;

/** Writes an Excel workbook with PHP's zip extension only. A sheet is a list of rows; a row is [style, cells], style: title, head, total or null. */
class XlsxWriter
{
    /** @var array<int, array{0: string, 1: array}> */
    private array $sheets = [];

    private const STYLES = ['title' => 1, 'head' => 2, 'total' => 3];

    public function sheet(string $name, array $rows): self
    {
        // Excel: no more than 31 letters, some signs are not allowed, and no two names the same.
        $name = mb_substr(trim(preg_replace('~[\\\\/?*\[\]:\']~u', ' ', $name)), 0, 28) ?: 'KDTC';
        $taken = array_map(fn ($s) => mb_strtolower($s[0]), $this->sheets);
        $try = $name;
        for ($i = 2; in_array(mb_strtolower($try), $taken, true); $i++) {
            $try = "$name $i";
        }
        $this->sheets[] = [$try, $rows];

        return $this;
    }

    public function save(string $path): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $pack = 'http://schemas.openxmlformats.org/package/2006';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
        $each = fn (callable $f) => implode('', array_map($f, array_keys($this->sheets)));
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', $xml."<Types xmlns=\"$pack/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"$type.sheet.main+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"$type.styles+xml\"/>".$each(fn ($i) => '<Override PartName="/xl/worksheets/sheet'.($i + 1).".xml\" ContentType=\"$type.worksheet+xml\"/>").'</Types>');
        $zip->addFromString('_rels/.rels', $xml."<Relationships xmlns=\"$pack/relationships\"><Relationship Id=\"rId1\" Type=\"$rel/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
        $zip->addFromString('xl/workbook.xml', $xml."<workbook xmlns=\"$main\" xmlns:r=\"$rel\"><sheets>".$each(fn ($i) => '<sheet name="'.self::escape($this->sheets[$i][0]).'" sheetId="'.($i + 1).'" r:id="rId'.($i + 1).'"/>').'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $xml."<Relationships xmlns=\"$pack/relationships\">".$each(fn ($i) => '<Relationship Id="rId'.($i + 1)."\" Type=\"$rel/worksheet\" Target=\"worksheets/sheet".($i + 1).'.xml"/>').'<Relationship Id="rId'.(count($this->sheets) + 1)."\" Type=\"$rel/styles\" Target=\"styles.xml\"/></Relationships>");
        $zip->addFromString('xl/styles.xml', $xml."<styleSheet xmlns=\"$main\"><numFmts count=\"1\"><numFmt numFmtId=\"164\" formatCode=\"0.0\"/></numFmts><fonts count=\"4\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"14\"/><color rgb=\"FF1C3D47\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><color rgb=\"FFFFFFFF\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts><fills count=\"3\"><fill><patternFill patternType=\"none\"/></fill><fill><patternFill patternType=\"gray125\"/></fill><fill><patternFill patternType=\"solid\"><fgColor rgb=\"FF1C3D47\"/></patternFill></fill></fills><borders count=\"1\"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count=\"1\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\"/></cellStyleXfs><cellXfs count=\"5\"><xf numFmtId=\"3\" applyNumberFormat=\"1\"/><xf fontId=\"1\" applyFont=\"1\"/><xf fontId=\"2\" fillId=\"2\" applyFont=\"1\" applyFill=\"1\"/><xf numFmtId=\"3\" fontId=\"3\" applyFont=\"1\" applyNumberFormat=\"1\"/><xf numFmtId=\"164\" applyNumberFormat=\"1\"/></cellXfs><cellStyles count=\"1\"><cellStyle name=\"Normal\" xfId=\"0\" builtinId=\"0\"/></cellStyles></styleSheet>");
        foreach ($this->sheets as $i => [, $rows]) {
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', $xml."<worksheet xmlns=\"$main\">".$this->widths($rows).'<sheetData>'.$this->rows($rows).'</sheetData></worksheet>');
        }
        $zip->close();
    }

    private function widths(array $rows): string
    {
        $wide = [];
        foreach ($rows as [$style, $cells]) {
            foreach ($style === 'title' ? [] : array_values($cells) as $i => $v) {
                $wide[$i] = max($wide[$i] ?? 10, min(60, mb_strlen((string) $v) + 3));
            }
        }

        return $wide ? '<cols>'.implode('', array_map(fn ($i) => '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$wide[$i].'" customWidth="1"/>', array_keys($wide))).'</cols>' : '';
    }

    private function rows(array $rows): string
    {
        $xml = '';
        foreach ($rows as $r => [$style, $cells]) {
            $s = self::STYLES[$style] ?? 0;
            $xml .= '<row r="'.($r + 1).'">';
            foreach (array_values($cells) as $c => $v) {
                if ($v === null || $v === '') {
                    continue;
                }
                $at = $this->column($c).($r + 1);
                // Words are written as words, so a name that begins with = is never a formula.
                $xml .= is_int($v) ? "<c r=\"$at\" s=\"$s\"><v>$v</v></c>" : (is_float($v) ? "<c r=\"$at\" s=\"4\"><v>$v</v></c>" : "<c r=\"$at\" s=\"$s\" t=\"inlineStr\"><is><t xml:space=\"preserve\">".self::escape((string) $v).'</t></is></c>');
            }
            $xml .= '</row>';
        }

        return $xml;
    }

    private function column(int $i): string
    {
        $name = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $name = chr(65 + ($i - 1) % 26).$name;
        }

        return $name;
    }

    private static function escape(string $text): string { return htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text), ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
}
