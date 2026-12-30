<?php

namespace App\Documents;

use ZipArchive;

/** A small Word file writer in KDTC's colours: cover, headings, key figures, tables and bars. Needs only PHP's zip extension. */
class DocxWriter
{
    public const TEAL = '1C3D47';

    public const GREEN = '00806A';

    public const AMBER = 'C98000';

    private const GOLD = 'E9B44C';

    private const WIDTH = 9638;   // A4 less two 2 cm margins, in twentieths of a point

    private string $body = '';

    /** @var array<int, string> drawn signatures */
    private array $pictures = [];

    public function __construct(private string $title, private string $footer, private string $logo) {}

    // ---------- Pieces ----------

    public function cover(string $organisation, string $title, string $period, string $note): self
    {
        $line = fn ($text, $size, $color, $after, $bold = false) => '<w:p><w:pPr><w:spacing w:before="0" w:after="'.$after.'"/><w:jc w:val="center"/></w:pPr>'.$this->run($text, ['bold' => $bold, 'color' => $color, 'size' => $size]).'</w:p>';
        $picture = $this->picture(1620000, 360, true);
        $border = '<w:tcBorders><w:bottom w:val="single" w:sz="48" w:space="0" w:color="'.self::GOLD.'"/></w:tcBorders>';
        $this->body .= $this->grid([self::WIDTH]).'<w:tr><w:trPr><w:cantSplit/><w:trHeight w:val="14300" w:hRule="exact"/></w:trPr>'
            .$this->cell($picture.$line($organisation, 30, 'F4F1E6', 480, true).$line($title, 76, 'FFFFFF', 240, true).$line($period, 28, 'F4F1E6', 600).$line($note, 21, 'C9DCD8', 0), self::WIDTH, ['fill' => self::TEAL, 'borders' => $border, 'middle' => true])
            .'</w:tr></w:tbl><w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/>'.$this->section(false).'</w:pPr></w:p>';

        return $this;
    }

    /** The title in the middle of the first page, just under the logo of the header, for short reports without a cover. */
    public function letterhead(string $organisation, string $title, string $period): self
    {
        $this->body .= $this->para($this->run($organisation, ['bold' => true, 'size' => 22]), ['after' => 20, 'centre' => true]).'<w:p><w:pPr><w:pStyle w:val="Title"/><w:jc w:val="center"/></w:pPr>'.$this->run($title).'</w:p>'.$this->para($this->run($period, ['color' => '4B656C']), ['after' => 200, 'centre' => true]);

        return $this;
    }

    public function heading(string $text, int $level = 1, bool $newPage = false): self
    {
        $this->body .= '<w:p><w:pPr><w:pStyle w:val="Heading'.$level.'"/>'.($newPage ? '<w:pageBreakBefore/>' : '').'</w:pPr>'.$this->run($text).'</w:p>';

        return $this;
    }

    /** Lines in the text become separate paragraphs. */
    public function text(?string $text, array $style = []): self
    {
        foreach (preg_split('/\R/u', trim((string) $text)) as $line) {
            if (trim($line) !== '') {
                $this->body .= $this->para($this->run($line, $style), ['keep' => $style['keep'] ?? false]);
            }
        }

        return $this;
    }

    /** @param array<int, string> $items */
    public function bullets(array $items): self
    {
        foreach ($items as $item) {
            $this->body .= '<w:p><w:pPr><w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr><w:spacing w:before="0" w:after="60"/></w:pPr>'.$this->run($item).'</w:p>';
        }

        return $this;
    }

    /** A bold label followed by text. */
    public function labelled(string $label, string $text): self
    {
        $lines = preg_split('/\R/u', trim($text));
        $this->body .= $this->para($this->run($label.' ', ['bold' => true]).$this->run(array_shift($lines)));

        return $lines ? $this->text(implode("\n", $lines)) : $this;
    }

    /** @param array<int, array{0: string, 1: string}> $figures value and label */
    public function figures(array $figures): self
    {
        $widths = $this->share(count($figures));
        $this->body .= $this->grid($widths).'<w:tr><w:trPr><w:cantSplit/></w:trPr>';
        foreach ($figures as $i => [$value, $label]) {
            $this->body .= $this->cell($this->para($this->run($value, ['bold' => true, 'color' => 'FFFFFF', 'size' => mb_strlen($value) > 13 ? 26 : 32]), ['before' => 100, 'after' => 0]).$this->para($this->run($label, ['color' => 'C9DCD8', 'size' => 19]), ['after' => 100]), $widths[$i], ['fill' => self::TEAL, 'pad' => 140]);
        }
        $this->body .= '</w:tr></w:tbl>'.$this->gap();

        return $this;
    }

    /**
     * @param array<int, string> $head
     * @param array<int, array<int, string>> $rows
     * @param array{widths?: array<int, int>, total?: array<int, int>, mark?: array<int, int>, left?: int} $options widths in percent; total and mark are row numbers; left = columns that stay left-aligned
     */
    public function table(array $head, array $rows, array $options = []): self
    {
        $widths = isset($options['widths']) ? array_map(fn ($p) => (int) floor(self::WIDTH * $p / 100), $options['widths']) : $this->share(count($head));
        $left = $options['left'] ?? 1;
        $line = '<w:tcBorders><w:bottom w:val="single" w:sz="4" w:space="0" w:color="D9D8C8"/></w:tcBorders>';
        $strong = '<w:tcBorders><w:top w:val="single" w:sz="12" w:space="0" w:color="'.self::TEAL.'"/><w:bottom w:val="single" w:sz="4" w:space="0" w:color="D9D8C8"/></w:tcBorders>';
        $row = function (array $cells, array $run, array $cell, bool $header = false) use ($widths, $left) {
            $xml = '<w:tr><w:trPr><w:cantSplit/>'.($header ? '<w:tblHeader/>' : '').'</w:trPr>';
            foreach (array_values($cells) as $i => $text) {
                $xml .= $this->cell($this->para($this->run((string) $text, $run), ['before' => 50, 'after' => 50, 'right' => $i >= $left, 'keep' => $header]), $widths[$i], $cell);
            }

            return $xml.'</w:tr>';
        };
        $this->body .= $this->grid($widths).$row($head, ['bold' => true, 'color' => 'FFFFFF', 'size' => 21], ['fill' => self::TEAL], true);
        foreach ($rows as $n => $cells) {
            $total = in_array($n, $options['total'] ?? [], true);
            $mark = in_array($n, $options['mark'] ?? [], true);
            $this->body .= $row($cells, ['bold' => $total || $mark, 'size' => 21], ['borders' => $total ? $strong : $line] + ($mark ? ['fill' => 'FBEAC4'] : []));
        }
        $this->body .= '</w:tbl>'.$this->gap();

        return $this;
    }

    /** @param array<int, array{0: string, 1: string, 2: float, 3?: string}> $bars label, value, part of the full length (0 to 1), colour */
    public function bars(array $bars): self
    {
        $steps = 50;
        $unit = 90;
        $label = 3338;
        $value = self::WIDTH - $label - $steps * $unit;
        $this->body .= $this->grid([$label, ...array_fill(0, $steps, $unit), $value]);
        foreach ($bars as $bar) {
            $n = max(0, min($steps, (int) round($bar[2] * $steps)));
            $n = $bar[2] > 0 ? max(1, $n) : 0;
            $part = fn (int $span, string $fill) => $span ? $this->cell($this->para('', ['before' => 0, 'after' => 0, 'size' => 12]), $span * $unit, ['fill' => $fill, 'span' => $span, 'pad' => 0, 'borders' => '<w:tcBorders><w:top w:val="single" w:sz="24" w:space="0" w:color="FFFFFF"/><w:bottom w:val="single" w:sz="24" w:space="0" w:color="FFFFFF"/></w:tcBorders>']) : '';
            $this->body .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>'.$this->cell($this->para($this->run($bar[0], ['size' => 20]), ['before' => 30, 'after' => 30]), $label, ['middle' => true])
                .$part($n, $bar[3] ?? self::GREEN).$part($steps - $n, 'ECEBDD')
                .$this->cell($this->para($this->run($bar[1], ['bold' => true, 'size' => 20]), ['before' => 30, 'after' => 30, 'right' => true]), $value, ['middle' => true, 'pad' => 60]).'</w:tr>';
        }
        $this->body .= '</w:tbl>'.$this->gap();

        return $this;
    }

    /** Two places to sign. */
    public function signatures(string $first, string $second): self
    {
        $space = 700;
        $width = (int) ((self::WIDTH - $space) / 2);
        $line = '<w:tcBorders><w:top w:val="single" w:sz="8" w:space="0" w:color="'.self::TEAL.'"/></w:tcBorders>';
        $this->body .= $this->para('', ['before' => 900, 'after' => 0, 'keep' => true]).$this->grid([$width, $space, $width]).'<w:tr><w:trPr><w:cantSplit/></w:trPr>'
            .$this->cell($this->para($this->run($first)), $width, ['borders' => $line]).$this->cell($this->para(''), $space).$this->cell($this->para($this->run($second)), $width, ['borders' => $line]).'</w:tr></w:tbl>'.$this->gap(20);

        return $this;
    }

    // ---------- File ----------

    /** Drawn signatures, two in a row: [['image' => PNG bytes or null, 'name', 'role', 'day']]. */
    public function signed(array $people): self
    {
        $space = 700;
        $width = (int) ((self::WIDTH - $space) / 2);
        $line = '<w:tcBorders><w:top w:val="single" w:sz="8" w:space="0" w:color="'.self::TEAL.'"/></w:tcBorders>';
        $this->body .= $this->para('', ['before' => 700, 'after' => 0, 'keep' => true]);
        foreach (array_chunk($people, 2) as $pair) {
            $pair = array_pad($pair, 2, null);
            $drawn = array_map(fn ($p) => $p && $p['image'] ? $this->signature($p['image'], $p['name']) : $this->para('', ['after' => 0, 'keep' => true]), $pair);
            $words = array_map(fn ($p) => $p ? $this->para($this->run($p['name'], ['bold' => true]), ['after' => 0, 'keep' => true]).$this->para($this->run($p['role'].($p['day'] ? ' · '.$p['day'] : ''), ['color' => '4B656C', 'size' => 19])) : $this->para(''), $pair);
            $this->body .= $this->grid([$width, $space, $width]).'<w:tr><w:trPr><w:cantSplit/><w:trHeight w:val="1100" w:hRule="atLeast"/></w:trPr>'.$this->cell($drawn[0], $width).$this->cell($this->para(''), $space).$this->cell($drawn[1], $width).'</w:tr>'
                .'<w:tr><w:trPr><w:cantSplit/></w:trPr>'.$this->cell($words[0], $width, ['borders' => $line]).$this->cell($this->para(''), $space).$this->cell($words[1], $width, $pair[1] ? ['borders' => $line] : []).'</w:tr></w:tbl>'.$this->gap(120);
        }

        return $this;
    }

    private function signature(string $png, string $name): string
    {
        $this->pictures[] = $png;
        $n = count($this->pictures);
        [$w, $h] = getimagesizefromstring($png);
        $scale = min(1900000 / $w, 620000 / $h);
        $drawing = $this->picture(100, 0);

        return str_replace(['cx="100" cy="100"', 'r:embed="rId3"', 'id="1" name="KDTC logo" descr="KDTC logo"', 'id="1" name="logo.png"'], ['cx="'.(int) ($w * $scale).'" cy="'.(int) ($h * $scale).'"', 'r:embed="rId'.(10 + $n).'"', 'id="'.(10 + $n).'" name="signature '.$n.'" descr="'.self::escape($name).'"', 'id="'.(10 + $n).'" name="signature'.$n.'.png"'], $drawing);
    }

    public function save(string $path): void
    {
        $ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"';
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', $xml.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/word/numbering.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml"/><Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/><Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>');
        $zip->addFromString('_rels/.rels', $xml.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="word/document.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>');
        $zip->addFromString('docProps/core.xml', $xml.'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>'.self::escape($this->title).'</dc:title><dc:creator>KDTC</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">'.gmdate('Y-m-d\TH:i:s\Z').'</dcterms:created></cp:coreProperties>');
        $zip->addFromString('word/_rels/document.xml.rels', $xml.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/styles" Target="styles.xml"/><Relationship Id="rId2" Type="'.$rel.'/footer" Target="footer1.xml"/><Relationship Id="rId3" Type="'.$rel.'/image" Target="media/logo.png"/><Relationship Id="rId4" Type="'.$rel.'/numbering" Target="numbering.xml"/><Relationship Id="rId5" Type="'.$rel.'/header" Target="header1.xml"/>'.implode('', array_map(fn ($i) => '<Relationship Id="rId'.(11 + $i).'" Type="'.$rel.'/image" Target="media/signature'.($i + 1).'.png"/>', array_keys($this->pictures))).'</Relationships>');
        foreach ($this->pictures as $i => $png) {
            $zip->addFromString('word/media/signature'.($i + 1).'.png', $png);
        }
        $zip->addFromString('word/numbering.xml', $xml."<w:numbering $ns>".'<w:abstractNum w:abstractNumId="0"><w:multiLevelType w:val="hybridMultilevel"/><w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="bullet"/><w:lvlText w:val="•"/><w:lvlJc w:val="left"/><w:pPr><w:ind w:left="400" w:hanging="260"/></w:pPr><w:rPr><w:color w:val="'.self::GREEN.'"/></w:rPr></w:lvl></w:abstractNum><w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num></w:numbering>');
        $zip->addFromString('word/styles.xml', $xml.$this->styles($ns));
        $page = fn (string $code) => '<w:r><w:rPr><w:color w:val="4B656C"/><w:sz w:val="18"/></w:rPr><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:rPr><w:color w:val="4B656C"/><w:sz w:val="18"/></w:rPr><w:instrText xml:space="preserve"> '.$code.' </w:instrText></w:r><w:r><w:rPr><w:color w:val="4B656C"/><w:sz w:val="18"/></w:rPr><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:rPr><w:color w:val="4B656C"/><w:sz w:val="18"/></w:rPr><w:t>1</w:t></w:r><w:r><w:rPr><w:color w:val="4B656C"/><w:sz w:val="18"/></w:rPr><w:fldChar w:fldCharType="end"/></w:r>';
        $zip->addFromString('word/footer1.xml', $xml."<w:ftr $ns>".'<w:p><w:pPr><w:pBdr><w:top w:val="single" w:sz="8" w:space="6" w:color="'.self::GOLD.'"/></w:pBdr><w:tabs><w:tab w:val="right" w:pos="'.self::WIDTH.'"/></w:tabs><w:spacing w:before="0" w:after="0"/></w:pPr>'.$this->run($this->footer, ['color' => '4B656C', 'size' => 18]).'<w:r><w:tab/></w:r>'.$page('PAGE').'</w:p></w:ftr>');
        $line = '<w:pBdr><w:bottom w:val="single" w:sz="6" w:space="5" w:color="D9D8C8"/></w:pBdr>';
        $zip->addFromString('word/header1.xml', $xml."<w:hdr $ns>".str_replace(['<w:pPr>', 'id="1" name="KDTC logo"'], ['<w:pPr>'.$line, 'id="9" name="KDTC logo"'], $this->picture(500000, 0, true)).'</w:hdr>');
        $zip->addFromString('word/_rels/header1.xml.rels', $xml.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId3" Type="'.$rel.'/image" Target="media/logo.png"/></Relationships>');
        $zip->addFile($this->logo, 'word/media/logo.png');
        $zip->addFromString('word/document.xml', $xml."<w:document $ns><w:body>".$this->body.$this->section(true).'</w:body></w:document>');
        $zip->close();
    }

    // ---------- XML ----------

    private static function escape(string $text): string
    {
        // Characters Word refuses are dropped.
        return htmlspecialchars(preg_replace('/[^\x{9}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '', ENT_XML1 | ENT_QUOTES);
    }

    private function run(string $text, array $s = []): string
    {
        $style = (($s['bold'] ?? false) ? '<w:b/>' : '').(isset($s['color']) ? '<w:color w:val="'.$s['color'].'"/>' : '').(isset($s['size']) ? '<w:sz w:val="'.$s['size'].'"/>' : '');

        return '<w:r>'.($style ? "<w:rPr>$style</w:rPr>" : '').'<w:t xml:space="preserve">'.self::escape($text).'</w:t></w:r>';
    }

    private function para(string $runs, array $s = []): string
    {
        $style = (($s['keep'] ?? false) ? '<w:keepNext/>' : '').(isset($s['before']) || isset($s['after']) ? '<w:spacing w:before="'.($s['before'] ?? 0).'" w:after="'.($s['after'] ?? 0).'"/>' : '').(($s['right'] ?? false) ? '<w:jc w:val="right"/>' : (($s['centre'] ?? false) ? '<w:jc w:val="center"/>' : '')).(isset($s['size']) ? '<w:rPr><w:sz w:val="'.$s['size'].'"/></w:rPr>' : '');

        return '<w:p>'.($style ? "<w:pPr>$style</w:pPr>" : '').$runs.'</w:p>';
    }

    /** The logo; $size in EMU (360,000 to a centimetre). */
    private function picture(int $size, int $after, bool $centre = false): string
    {
        return '<w:p><w:pPr><w:spacing w:before="0" w:after="'.$after.'"/>'.($centre ? '<w:jc w:val="center"/>' : '').'</w:pPr><w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="'.$size.'" cy="'.$size.'"/><wp:docPr id="1" name="KDTC logo" descr="KDTC logo"/><a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:nvPicPr><pic:cNvPr id="1" name="logo.png"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="rId3"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$size.'" cy="'.$size.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
    }

    private function gap(int $height = 200): string { return '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="'.$height.'" w:lineRule="exact"/><w:rPr><w:sz w:val="4"/></w:rPr></w:pPr></w:p>'; }

    private function share(int $columns): array { return array_fill(0, $columns, intdiv(self::WIDTH, $columns)); }

    private function grid(array $widths): string
    {
        return '<w:tbl><w:tblPr><w:tblW w:w="'.array_sum($widths).'" w:type="dxa"/><w:tblLayout w:type="fixed"/><w:tblCellMar><w:left w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>'.implode('', array_map(fn ($w) => '<w:gridCol w:w="'.$w.'"/>', $widths)).'</w:tblGrid>';
    }

    private function cell(string $content, int $width, array $s = []): string
    {
        $pad = $s['pad'] ?? 90;

        return '<w:tc><w:tcPr><w:tcW w:w="'.$width.'" w:type="dxa"/>'.(isset($s['span']) ? '<w:gridSpan w:val="'.$s['span'].'"/>' : '').($s['borders'] ?? '').(isset($s['fill']) ? '<w:shd w:val="clear" w:color="auto" w:fill="'.$s['fill'].'"/>' : '')
            .($pad ? '<w:tcMar><w:left w:w="'.$pad.'" w:type="dxa"/><w:right w:w="'.$pad.'" w:type="dxa"/></w:tcMar>' : '').(($s['middle'] ?? false) ? '<w:vAlign w:val="center"/>' : '').'</w:tcPr>'.$content.'</w:tc>';
    }

    /** $inside: the logo at the head and the page number at the foot of every page. A cover has its own large logo instead. */
    private function section(bool $inside): string
    {
        return '<w:sectPr>'.($inside ? '<w:headerReference w:type="default" r:id="rId5"/><w:footerReference w:type="default" r:id="rId2"/>' : '').'<w:type w:val="nextPage"/><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="'.($inside ? 1660 : 1134).'" w:right="1134" w:bottom="1134" w:left="1134" w:header="'.($inside ? 480 : 567).'" w:footer="567" w:gutter="0"/></w:sectPr>';
    }

    private function styles(string $ns): string
    {
        $font = '<w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/>';
        $heading = fn (string $id, string $name, int $size, int $before, int $after, string $level, string $border = '') => '<w:style w:type="paragraph" w:styleId="'.$id.'"><w:name w:val="'.$name.'"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:keepLines/>'.$border.'<w:spacing w:before="'.$before.'" w:after="'.$after.'" w:line="240" w:lineRule="auto"/>'.$level.'</w:pPr><w:rPr>'.$font.'<w:b/><w:color w:val="'.self::TEAL.'"/><w:sz w:val="'.$size.'"/></w:rPr></w:style>';
        $gold = '<w:pBdr><w:bottom w:val="single" w:sz="18" w:space="4" w:color="'.self::GOLD.'"/></w:pBdr>';

        return "<w:styles $ns><w:docDefaults><w:rPrDefault><w:rPr>$font".'<w:color w:val="142E36"/><w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="'.(app()->isLocale('sw') ? 'sw-TZ' : 'en-GB').'"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="264" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            .$heading('Title', 'Title', 44, 0, 60, '', $gold).$heading('Heading1', 'heading 1', 34, 420, 160, '<w:outlineLvl w:val="0"/>', $gold).$heading('Heading2', 'heading 2', 26, 240, 100, '<w:outlineLvl w:val="1"/>').$heading('Heading3', 'heading 3', 23, 160, 40, '<w:outlineLvl w:val="2"/>').'</w:styles>';
    }
}
