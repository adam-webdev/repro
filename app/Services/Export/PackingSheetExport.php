<?php

namespace App\Services\Export;

use App\Models\PackingCheck;
use App\Models\PackingForm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Isi template kertas PDR/PP/14 (resources/templates/pdr-pp-14.xlsx) dengan data Form Packing / Repair:
 * satu form, atau gabungan semua karu pada satu tanggal + jenis + area.
 * Satu lembar memuat 21 pengecekan (baris 11–52, dua baris per pengecekan); kalau lebih, lembar diduplikasi.
 * Repair memakai template yang sama dengan judul kolom disesuaikan (hasil repair, jenis repair, Tinggi IB "-").
 * Foto tidak ditempel: link fotonya ditulis di kolom keterangan ("Foto: link").
 */
class PackingSheetExport
{
    public const TEMPLATE = 'templates/pdr-pp-14.xlsx';

    public const PER_PAGE = 21;

    private const FIRST_ROW = 11;

    private const TICK = '✓';

    private const RED = 'DC2626';

    private const GREEN = '15803D';

    public function build(PackingForm $form): Spreadsheet
    {
        $form->loadMissing(['user.employee', 'checks.customer', 'checks.packaging', 'checks.repairType', 'checks.options', 'checks.attachments', 'checks.pipePhotos']);
        $karu = $form->user?->name;
        if ($code = $form->user?->employee?->code) {
            $karu .= ' ('.$code.')';
        }
        if ($sub = $form->substituteLabel()) {
            $karu .= ' · '.$sub;
        }

        return $this->fill(
            $form->kind,
            ['date' => $form->form_date, 'shift' => (string) $form->shift, 'karu' => $karu, 'area' => $form->areaLabel()],
            $form->checks->sortBy('seq')->values(),
            false,
        );
    }

    /**
     * Gabungan semua karu pada satu tanggal + jenis (+ area bila dipilih); $checks sudah urut dan memuat relasi form.user.
     * Lebih dari satu area dalam satu lembar: area tiap pengecekan ikut ditulis di kolom keterangan.
     *
     * @param  Collection<int, PackingCheck>  $checks
     */
    public function buildCombined(string $kind, Carbon $date, ?string $area, Collection $checks): Spreadsheet
    {
        $forms = $checks->pluck('form')->unique('id');
        $areas = $forms->map(fn (PackingForm $f) => $f->areaLabel())->unique()->sort()->values();

        return $this->fill(
            $kind,
            [
                'date' => $date,
                'shift' => $forms->pluck('shift')->unique()->sort()->join(', '),
                'karu' => $forms->map(fn ($f) => $f->user ? $f->karuLabel() : null)->filter()->unique()->sort()->join(', '),
                'area' => $area ? (PackingForm::AREAS[$area] ?? $area) : $areas->join(', '),
            ],
            $checks->values(),
            $forms->count() > 1,
            $areas->count() > 1,
        );
    }

    public function filename(PackingForm $form): string
    {
        $karu = preg_replace('/[^A-Za-z0-9]+/', '-', $form->user?->employee?->code ?? $form->user?->name ?? 'karu');

        return sprintf('PDR-PP-14_%s_%s_%s_Shift%d_%s.xlsx', $form->kindLabel(), $form->form_date->format('Y-m-d'), $form->areaLabel(), $form->shift, trim($karu, '-'));
    }

    public function combinedFilename(string $kind, Carbon $date, ?string $area = null): string
    {
        return sprintf('PDR-PP-14_%s_%s_%s.xlsx', PackingForm::KINDS[$kind] ?? $kind, $date->format('Y-m-d'), $area ? (PackingForm::AREAS[$area] ?? $area) : 'Semua-area');
    }

    /**
     * @param  array{date: Carbon, shift: string, karu: ?string, area: string}  $header
     * @param  Collection<int, PackingCheck>  $checks
     */
    private function fill(string $kind, array $header, Collection $checks, bool $withKaru, bool $withArea = false): Spreadsheet
    {
        $book = IOFactory::load(resource_path(self::TEMPLATE));
        $master = $book->getSheet(0);
        if ($kind === 'repair') {
            $this->relabelForRepair($master);
        }

        $chunks = $checks->chunk(self::PER_PAGE);
        if ($chunks->isEmpty()) {
            $chunks = collect([collect()]);
        }
        $pages = $chunks->count();

        // siapkan lembar tambahan dari template yang masih kosong
        $sheets = [$master];
        for ($p = 2; $p <= $pages; $p++) {
            $copy = clone $master;
            $copy->setTitle('Hal '.$p);
            $book->addSheet($copy);
            $sheets[] = $copy;
        }
        $master->setTitle('Hal 1');

        foreach ($chunks->values() as $i => $pageChecks) {
            $this->fillHeader($sheets[$i], $header, $i + 1, $pages);
            foreach ($pageChecks->values() as $slot => $check) {
                $this->fillCheck($sheets[$i], self::FIRST_ROW + $slot * 2, $check, $kind === 'repair', $withKaru, $withArea);
            }
            $sheets[$i]->getPageSetup()->setPrintArea('A1:O53');
        }
        $book->setActiveSheetIndex(0);
        $book->getProperties()
            ->setTitle('PDR/PP/14 '.(PackingForm::KINDS[$kind] ?? $kind).' '.$header['date']->format('d-m-Y').' '.$header['area'])
            ->setCreator(config('app.name'));

        return $book;
    }

    /** Judul kolom lembar repair: hasil repair, jenis repair, kesesuaian proses repair. */
    private function relabelForRepair(Worksheet $ws): void
    {
        $ws->setCellValue('A4', 'DAILY SUPERVISORY CONTROL KEPALA REGU MARKING REPAIR');
        $ws->setCellValue('J6', 'Repair Area');
        $ws->setCellValue('J9', 'Actual Hasil Repair (Pcs)');
        $ws->getStyle('J9')->getFont()->setSize(6.5);
        $ws->setCellValue('K8', 'DEFECT & ALAT BANTU');
        $ws->getStyle('K8')->getFont()->setSize(6.5);
        $ws->setCellValue('L8', 'KESESUAIAN PROSES REPAIR TERHADAP STD');
        // repair tidak mengisi IK / PS: teks bawaan "IK : Sesuai/ TDK Sesuai" dikosongkan
        for ($r = self::FIRST_ROW; $r < self::FIRST_ROW + self::PER_PAGE * 2; $r++) {
            $ws->setCellValue("L{$r}", null);
        }
    }

    /** @param  array{date: Carbon, shift: string, karu: ?string, area: string}  $h */
    private function fillHeader(Worksheet $ws, array $h, int $page, int $pages): void
    {
        $ws->setCellValue('C5', ': '.$h['date']->translatedFormat('d F Y'));
        $ws->setCellValueExplicit('C6', ': '.$h['shift'], 's');
        $this->text($ws, 'L5', ': '.$h['karu']);
        $ws->setCellValue('L6', ': '.$h['area']);
        $ws->setCellValue('O3', ": {$page} dari {$pages}");
    }

    private function fillCheck(Worksheet $ws, int $r, PackingCheck $c, bool $repair, bool $withKaru, bool $withArea): void
    {
        $r2 = $r + 1;
        $num = fn ($v) => $v === null ? null : (float) $v;

        if ($c->check_time) {
            [$h, $m] = array_map('intval', explode(':', $c->check_time));
            $ws->setCellValue("A{$r}", ($h * 60 + $m) / 1440); // jam Excel = pecahan hari
            $ws->getStyle("A{$r}")->getNumberFormat()->setFormatCode('hh:mm');
        }
        $this->text($ws, "B{$r}", implode("\n", $c->manpowerNames()));
        $this->text($ws, "C{$r}", 'Cust : '.($c->customer?->name ?? ''));
        $this->text($ws, "C{$r2}", 'Size : '.($c->dimension ?? ''));

        $ws->setCellValue("D{$r}", $num($c->od_mm));
        $ws->setCellValue("E{$r}", $num($c->thickness_mm));
        // Tinggi IB tidak diisi pada repair / bila kosong: tulis "-"
        $ws->setCellValue("F{$r}", $repair || $c->ib_height_mm === null ? '-' : $num($c->ib_height_mm));
        foreach (['G' => $c->l1, 'H' => $c->l2, 'I' => $c->l3] as $col => $v) {
            $ws->setCellValue("{$col}{$r}", $num($v));
            $ws->getStyle("{$col}{$r}")->getNumberFormat()->setFormatCode('0.00');
        }
        $ws->setCellValue("J{$r}", $c->output_qty);

        if ($repair) {
            $this->text($ws, "K{$r}", implode("\n", array_filter([
                $c->defectText() ? 'Defect: '.$c->defectText() : null,
                $c->toolText() ? 'Alat: '.$c->toolText() : null,
            ])));
        } else {
            // jenis packaging + kondisi (NG merah) + jenis packing
            $rich = new RichText;
            $rich->createText((string) $c->packagingText());
            if ($c->packaging_ok !== null) {
                $rich->createText("\nKondisi : ");
                $cond = $rich->createTextRun($c->packaging_ok ? 'OK '.self::TICK : 'NG ✗');
                // font baru (bukan clone) supaya warna tidak ikut mengubah gaya sel lain
                $base = $ws->getStyle("K{$r}")->getFont();
                $cond->getFont()->setName($base->getName())->setSize($base->getSize())->setBold(true)
                    ->getColor()->setRGB($c->packaging_ok ? self::GREEN : self::RED);
            }
            if ($types = $c->packingTypeText()) {
                $rich->createText("\n".$types);
            }
            $ws->setCellValue("K{$r}", $rich);
        }

        // Kesesuaian proses terhadap IK / PS (hanya packing): Sesuai = hijau, TDK Sesuai = merah; repair tidak mengisi → "-"
        if ($repair) {
            $ws->setCellValue("L{$r}", '-');
            $ws->getStyle("L{$r}")->getAlignment()->setHorizontal('center')->setVertical('center');
        }
        foreach (["L{$r}" => ['IK', $c->ik_ok], "L{$r2}" => ['PS', $c->ps_ok]] as $cell => [$label, $ok]) {
            if ($ok === null) {
                continue;
            }
            $ws->setCellValue($cell, $label.' : '.($ok ? 'Sesuai '.self::TICK : 'TDK Sesuai ✗'));
            $ws->getStyle($cell)->getFont()->setBold(true)->getColor()->setRGB($ok ? self::GREEN : self::RED);
        }

        $compliance = $c->complianceText();
        $this->text($ws, "M{$r}", $compliance ? self::TICK.' '.$compliance : null);

        $notes = [];
        if ($withArea) {
            $notes[] = 'Area: '.$c->form?->areaLabel();
        }
        if ($withKaru) {
            $notes[] = 'Karu: '.($c->form?->karuLabel() ?? '-').' · Shift '.$c->form?->shift;
        }
        $notes[] = implode(' · ', array_filter([$c->order_no ? 'No. PRO: '.$c->order_no : null, $c->ncr_no ? 'No. NCR: '.$c->ncr_no : null])) ?: 'No. PRO: -';
        if ($repair && ($dept = $c->departmentText())) {
            $notes[] = 'Req. dept: '.$dept;
        }
        if ($c->problem) {
            $notes[] = $c->problem;
        }
        foreach ($c->photoLinks() as $url) {
            $notes[] = 'Foto: '.$url;
        }
        foreach ($c->pipePhotoLinks() as $url) {
            $notes[] = 'Foto visual pipa: '.$url;
        }
        $this->text($ws, "O{$r}", implode("\n", $notes));

        foreach (["B{$r}", "C{$r}", "C{$r2}", "K{$r}", "M{$r}", "O{$r}"] as $cell) {
            $ws->getStyle($cell)->getAlignment()->setWrapText(true)->setVertical('center');
        }
        foreach (['A', 'B', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K'] as $col) {
            $ws->getStyle("{$col}{$r}")->getAlignment()->setHorizontal('center')->setVertical('center');
        }

        // isi harus muat di kotak template: font dikecilkan dulu, baris ditinggikan hanya bila tetap tidak muat
        foreach ([["B{$r}", ['B'], 2], ["C{$r}", ['C'], 1], ["C{$r2}", ['C'], 1], ["K{$r}", ['K'], 2], ["M{$r}", ['M', 'N'], 2], ["O{$r}", ['O'], 2]] as [$cell, $cols, $rows]) {
            $this->fitText($ws, $cell, $cols, $rows);
        }
    }

    /**
     * Kecilkan font sel (8 → min. 6 pt) sampai teksnya muat di lebar kolom & tinggi baris template.
     * Bila di 6 pt masih tidak muat, baris pengecekan itu ditinggikan supaya isi tidak terpotong saat dicetak.
     *
     * @param  list<string>  $cols  kolom yang digabung untuk sel ini
     */
    private function fitText(Worksheet $ws, string $cell, array $cols, int $rows): void
    {
        $value = $ws->getCell($cell)->getValue();
        $text = $value instanceof RichText ? $value->getPlainText() : (string) $value;
        if ($text === '') {
            return;
        }
        $row = (int) preg_replace('/\D/', '', $cell);
        $width = array_sum(array_map(fn ($c) => $ws->getColumnDimension($c)->getWidth(), $cols));
        $height = 0.0;
        for ($i = 0; $i < $rows; $i++) {
            $height += $ws->getRowDimension($row + $i)->getRowHeight();
        }
        // perkiraan jumlah baris dengan pemenggalan per kata (seperti Excel), lebar huruf dihitung sedikit longgar
        $lines = function (float $size) use ($width, $text): int {
            $perLine = max(1, (int) floor($width * 1.1 * 8 / $size));
            $count = 0;
            foreach (explode("\n", $text) as $paragraph) {
                $count++;
                $len = 0;
                foreach (preg_split('/\s+/u', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY) as $word) {
                    $w = mb_strlen($word);
                    if ($len > 0 && $len + 1 + $w > $perLine) {
                        $count++;
                        $len = 0;
                    }
                    // kata yang lebih panjang dari satu baris dipotong ke baris berikutnya
                    while ($w > $perLine) {
                        $count++;
                        $w -= $perLine;
                    }
                    $len += ($len > 0 ? 1 : 0) + $w;
                }
            }

            return $count;
        };

        foreach ([8, 7.5, 7, 6.5, 6] as $size) {
            $need = $lines($size) * $size * 1.3 + 2;
            if ($need <= $height || $size === 6) {
                break;
            }
        }
        $ws->getStyle($cell)->getFont()->setSize($size);
        if ($value instanceof RichText) {
            foreach ($value->getRichTextElements() as $el) {
                $el->getFont()?->setSize($size);
            }
        }
        if ($need > $height) {
            for ($i = 0; $i < $rows; $i++) {
                $dim = $ws->getRowDimension($row + $i);
                $dim->setRowHeight($dim->getRowHeight() + ($need - $height) / $rows);
            }
        }
    }

    /**
     * Teks isian karu selalu ditulis sebagai teks biasa, supaya isian yang diawali "=" tidak dijalankan Excel sebagai rumus.
     */
    private function text(Worksheet $ws, string $cell, ?string $value): void
    {
        if ($value === null || $value === '') {
            $ws->setCellValue($cell, null);

            return;
        }
        $ws->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
    }
}
