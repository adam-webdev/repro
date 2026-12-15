<?php

namespace App\Services\Export;

use App\Models\EvaluationCheck;
use App\Services\CsMtmSheet;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use RuntimeException;
use ZipArchive;

/**
 * Export check sheet CS MTM: satu pengecekan mesin EXSW = satu lembar salinan "CONTOH CHECK SHEET (6)"
 * dari resources/templates/cs-mtm.xlsx, diisi hasil ukur (kolom P = "1"; Q–T kosong karena cukup satu ukuran) + judge (U) dan tanggal.
 *
 * Template diolah langsung di tingkat XML (bukan dibaca ulang PhpSpreadsheet) supaya lembarnya tetap sama persis:
 * gambar skema, kotak "t : 5,3 mm", simbol special characteristic (objek OLE), ukuran kolom & area cetak tidak hilang.
 * Lembar tersembunyi "t6,3 (rev)" tidak ikut.
 */
class CsMtmSheetExport
{
    public const TEMPLATE = 'templates/cs-mtm.xlsx';

    /** Lembar template yang dipakai (sheet1.xml = "CONTOH CHECK SHEET (6)"). */
    private const SOURCE = 'xl/worksheets/sheet1.xml';

    private const SAMPLE_COLS = ['P', 'Q', 'R', 'S', 'T'];

    private const JUDGE_COL = 'U';

    private const MAX_SHEETS = 200;

    /** Id shape objek OLE (VML) di template; tiap lembar salinan memakai blok id sendiri (1024 × nomor lembar + 1). */
    private const OLE_SHAPE_ID = 1025;

    /**
     * Tulis workbook ke file sementara dan kembalikan path-nya.
     *
     * @param  Collection<int, EvaluationCheck>  $checks  pengecekan CS MTM yang sudah memuat relasi form.user & machine
     */
    public function build(Collection $checks): string
    {
        $checks = $checks->filter->usesCsMtm()->values()->take(self::MAX_SHEETS);
        if ($checks->isEmpty()) {
            throw new RuntimeException('Tidak ada check sheet CS MTM untuk diexport.');
        }

        $src = new ZipArchive;
        if ($src->open(resource_path(self::TEMPLATE)) !== true) {
            throw new RuntimeException('Template CS MTM tidak bisa dibuka.');
        }
        $parts = [];
        for ($i = 0; $i < $src->numFiles; $i++) {
            $parts[$src->getNameIndex($i)] = $src->getFromIndex($i);
        }
        $src->close();

        $sheetXml = $parts[self::SOURCE];
        $sheetRels = $parts['xl/worksheets/_rels/sheet1.xml.rels'];
        $drawing = $parts['xl/drawings/drawing1.xml'];
        $drawingRels = $parts['xl/drawings/_rels/drawing1.xml.rels'];
        $vml = $parts['xl/drawings/vmlDrawing1.vml'];
        $vmlRels = $parts['xl/drawings/_rels/vmlDrawing1.vml.rels'];
        $ole = $parts['xl/embeddings/oleObject1.bin'];
        $printer = $parts['xl/printerSettings/printerSettings1.bin'];

        // buang lembar template (beserta gambar / objek lembar kedua) dan calcChain; lembar baru ditulis ulang di bawah
        $drop = fn (string $name) => preg_match('#^xl/(worksheets/|drawings/|embeddings/|printerSettings/)|^xl/calcChain\.xml$#', $name)
            || ($name === 'xl/media/'.basename($name) && ! str_contains($sheetRels.$drawingRels.$vmlRels, '../media/'.basename($name)));
        $out = array_filter($parts, fn ($name) => ! $drop($name), ARRAY_FILTER_USE_KEY);

        $sheets = [];
        $titles = [];
        foreach ($checks as $i => $check) {
            $k = $i + 1;
            $title = $this->uniqueTitle($this->title($check), $titles);
            $titles[] = $title;
            $shapeId = 1024 * $k + 1;

            $xml = $this->fill($sheetXml, $check);
            $xml = str_replace('shapeId="'.self::OLE_SHAPE_ID.'"', 'shapeId="'.$shapeId.'"', $xml);
            if ($k > 1) {
                $xml = str_replace(' tabSelected="1"', '', $xml);
            }
            $xml = preg_replace('/ xr:uid="\{[^}]+\}"/', '', $xml, 1);

            $out["xl/worksheets/sheet$k.xml"] = $xml;
            $out["xl/worksheets/_rels/sheet$k.xml.rels"] = str_replace(
                ['../drawings/vmlDrawing1.vml', '../drawings/drawing1.xml', '../printerSettings/printerSettings1.bin', '../embeddings/oleObject1.bin'],
                ["../drawings/vmlDrawing$k.vml", "../drawings/drawing$k.xml", "../printerSettings/printerSettings$k.bin", "../embeddings/oleObject$k.bin"],
                $sheetRels,
            );
            $out["xl/drawings/drawing$k.xml"] = str_replace(
                ['_x0000_s'.self::OLE_SHAPE_ID, 'id="'.self::OLE_SHAPE_ID.'"'],
                ['_x0000_s'.$shapeId, 'id="'.$shapeId.'"'],
                $drawing,
            );
            $out["xl/drawings/_rels/drawing$k.xml.rels"] = $drawingRels;
            $out["xl/drawings/vmlDrawing$k.vml"] = str_replace(
                ['<o:idmap v:ext="edit" data="1"/>', '_x0000_s'.self::OLE_SHAPE_ID],
                ['<o:idmap v:ext="edit" data="'.$k.'"/>', '_x0000_s'.$shapeId],
                $vml,
            );
            $out["xl/drawings/_rels/vmlDrawing$k.vml.rels"] = $vmlRels;
            $out["xl/embeddings/oleObject$k.bin"] = $ole;
            $out["xl/printerSettings/printerSettings$k.bin"] = $printer;
            $sheets[$k] = $title;
        }

        $out['xl/workbook.xml'] = $this->workbook($parts['xl/workbook.xml'], $sheets);
        $out['xl/_rels/workbook.xml.rels'] = $this->workbookRels($parts['xl/_rels/workbook.xml.rels'], count($sheets));
        $out['[Content_Types].xml'] = $this->contentTypes($parts['[Content_Types].xml'], count($sheets));
        $out['docProps/app.xml'] = $this->appProps($parts['docProps/app.xml'], $sheets);

        $path = tempnam(sys_get_temp_dir(), 'csmtm');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('File export tidak bisa dibuat.');
        }
        // [Content_Types].xml harus menjadi entri pertama
        $zip->addFromString('[Content_Types].xml', $out['[Content_Types].xml']);
        foreach ($out as $name => $content) {
            if ($name !== '[Content_Types].xml') {
                $zip->addFromString($name, $content);
            }
        }
        $zip->close();

        return $path;
    }

    public function filename(Carbon $date, string $label): string
    {
        return sprintf('CS-MTM_%s_%s.xlsx', $date->format('Y-m-d'), trim(preg_replace('/[^A-Za-z0-9]+/', '-', $label), '-') ?: 'export');
    }

    /** Isi sel lembar: tanggal, hasil ukur, judge, judge appearance, dan catatan mesin / jam / karu. */
    private function fill(string $xml, EvaluationCheck $check): string
    {
        $sheet = $check->check_sheet ?? [];
        $form = $check->form;
        $values = ['P4' => 'Date: '.$form?->form_date?->format('d/m/Y')];
        foreach (CsMtmSheet::rows() as $row) {
            $entry = $sheet['dimension'][$row['key']] ?? [];
            foreach (self::SAMPLE_COLS as $n => $col) {
                $v = $entry['values'][$n] ?? null;
                $values[$col.$row['row']] = $v === null ? null : (float) $v;
            }
            $values[self::JUDGE_COL.$row['row']] = $entry['judge'] ?? null;
        }
        foreach (CsMtmSheet::appearance() as $a) {
            $values[self::JUDGE_COL.$a['row']] = $sheet['appearance'][$a['no']] ?? null;
        }
        $note = collect([
            $check->machine?->code,
            $check->check_time ? 'jam '.substr($check->check_time, 0, 5) : null,
            $form ? 'Shift '.$form->shift : null,
            $form?->user ? 'Karu: '.$form->karuLabel() : null,
            $form?->operator_name ? 'Operator: '.$form->operator_name : null,
            $check->customer?->name,
            $check->dimension,
        ])->filter()->implode(' · ');
        $values['J41'] = 'Note: '.$note;

        foreach ($values as $ref => $value) {
            $xml = $this->setCell($xml, $ref, $value);
        }

        return $xml;
    }

    /**
     * Tulis satu sel dengan tetap memakai style template (atribut s). Angka sebagai angka, teks sebagai inline string
     * (isian berawalan "=" tetap teks, tidak menjadi rumus).
     */
    private function setCell(string $xml, string $ref, string|float|null $value): string
    {
        if ($value === null || $value === '') {
            return $xml;
        }
        $body = is_float($value)
            ? '><v>'.rtrim(rtrim(sprintf('%.4F', $value), '0'), '.').'</v></c>'
            : ' t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
        $pattern = '#<c r="'.$ref.'"((?: s="\d+")?)(?: t="\w+")?\s*(?:/>|>.*?</c>)#s';
        if (preg_match($pattern, $xml)) {
            return preg_replace_callback($pattern, fn ($m) => '<c r="'.$ref.'"'.$m[1].$body, $xml, 1);
        }

        throw new RuntimeException("Sel $ref tidak ada di template CS MTM.");
    }

    private function title(EvaluationCheck $check): string
    {
        $date = $check->form?->form_date?->format('d-m');
        $time = $check->check_time ? str_replace(':', '.', substr($check->check_time, 0, 5)) : '';

        return trim(implode(' ', array_filter([$check->machine?->code, $date, $time])));
    }

    /** Nama lembar: maks. 31 karakter, tanpa karakter terlarang, unik dalam satu file. */
    private function uniqueTitle(string $title, array $taken): string
    {
        $base = mb_substr(trim(preg_replace('#[:\\\\/?*\[\]\']+#', ' ', $title)) ?: 'CS MTM', 0, 26);
        $title = $base;
        for ($n = 2; in_array(mb_strtolower($title), array_map('mb_strtolower', $taken), true); $n++) {
            $title = $base.' ('.$n.')';
        }

        return $title;
    }

    /** @param  array<int, string>  $sheets */
    private function workbook(string $xml, array $sheets): string
    {
        $list = '';
        $names = '';
        foreach ($sheets as $k => $title) {
            $list .= '<sheet name="'.htmlspecialchars($title, ENT_XML1 | ENT_QUOTES, 'UTF-8').'" sheetId="'.$k.'" r:id="rIdS'.$k.'"/>';
            $names .= '<definedName name="_xlnm.Print_Area" localSheetId="'.($k - 1).'">\''.htmlspecialchars(str_replace("'", "''", $title), ENT_XML1, 'UTF-8').'\'!$B$1:$Z$47</definedName>';
        }
        $xml = $this->replaceBlock($xml, 'sheets', $list);
        $xml = $this->replaceBlock($xml, 'definedNames', $names);

        return $this->replaceBlock($xml, 'bookViews', '<workbookView xWindow="-120" yWindow="-120" windowWidth="29040" windowHeight="15720"/>');
    }

    private function workbookRels(string $xml, int $count): string
    {
        $xml = preg_replace('#<Relationship [^>]*/(worksheet|calcChain)"[^>]*/>#', '', $xml);
        $add = '';
        for ($k = 1; $k <= $count; $k++) {
            $add .= '<Relationship Id="rIdS'.$k.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$k.'.xml"/>';
        }

        return str_replace('</Relationships>', $add.'</Relationships>', $xml);
    }

    private function contentTypes(string $xml, int $count): string
    {
        $xml = preg_replace('#<Override PartName="/xl/(worksheets/sheet\d+\.xml|drawings/drawing\d+\.xml|embeddings/oleObject\d+\.bin|calcChain\.xml)"[^>]*/>#', '', $xml);
        $add = '';
        for ($k = 1; $k <= $count; $k++) {
            $add .= '<Override PartName="/xl/worksheets/sheet'.$k.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/drawings/drawing'.$k.'.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>'
                .'<Override PartName="/xl/embeddings/oleObject'.$k.'.bin" ContentType="application/vnd.openxmlformats-officedocument.oleObject"/>';
        }

        return str_replace('</Types>', $add.'</Types>', $xml);
    }

    /** @param  array<int, string>  $sheets */
    private function appProps(string $xml, array $sheets): string
    {
        $esc = fn (string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $titles = implode('', array_map(fn ($t) => '<vt:lpstr>'.$esc($t).'</vt:lpstr>', $sheets));
        $xml = $this->replaceBlock($xml, 'HeadingPairs', '<vt:vector size="2" baseType="variant"><vt:variant><vt:lpstr>Worksheets</vt:lpstr></vt:variant><vt:variant><vt:i4>'.count($sheets).'</vt:i4></vt:variant></vt:vector>');

        return $this->replaceBlock($xml, 'TitlesOfParts', '<vt:vector size="'.count($sheets).'" baseType="lpstr">'.$titles.'</vt:vector>');
    }

    /** Ganti isi elemen <$tag>…</$tag> apa adanya (tanpa backreference regex: "$1" di area cetak tidak ikut terbaca). */
    private function replaceBlock(string $xml, string $tag, string $inner): string
    {
        return preg_replace_callback('#<'.$tag.'>.*?</'.$tag.'>#s', fn () => '<'.$tag.'>'.$inner.'</'.$tag.'>', $xml, 1);
    }
}
