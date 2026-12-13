<?php

namespace App\Services\Export;

use App\Models\RepairReport;
use App\Models\RepairReportItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Laporan Hasil Sortir / Rework / Repair dalam tata letak lembar kertas QCC/QM/29 (.xlsx).
 * Satu laporan = satu lembar; export satu tanggal berisi satu lembar per laporan.
 * Kolom tanda tangan (Diterima / Diketahui / QC / Dibuat oleh) sengaja dikosongkan untuk ditandatangani manual setelah dicetak.
 */
class RepairReportExport
{
    public const LOGO = 'templates/spindo-logo.png';

    /** Baris data minimal di lembar (seperti kertas); lebih dari ini baris ikut bertambah. */
    private const MIN_ROWS = 12;

    private const FIRST_ROW = 15;

    private const ON = '☑';

    private const OFF = '☐';

    private const ROMAN = [1 => 'I', 2 => 'II', 3 => 'III'];

    /** Satu laporan. */
    public function build(RepairReport $report): Spreadsheet
    {
        return $this->buildMany(collect([$report]));
    }

    /**
     * Beberapa laporan (mis. semua laporan satu tanggal), satu lembar per laporan.
     *
     * @param  Collection<int, RepairReport>  $reports
     */
    public function buildMany(Collection $reports): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);
        $book->removeSheetByIndex(0);
        foreach ($reports->values() as $i => $report) {
            $report->loadMissing(['user.employee', 'items.customer', 'ncrs']);
            // nama lembar: karakter yang dilarang Excel (: \ / ? * [ ]) dibuang, mis. "Lain-lain: Buffing" → "Lain-lain Buffing"
            $title = preg_replace('#[:\\\\/?*\[\]]+#', ' ', sprintf('%d. Shift %d %s', $i + 1, $report->shift, $report->jobTypeText()));
            $ws = new Worksheet($book, mb_substr(trim(preg_replace('/\s+/', ' ', $title)), 0, 31));
            $book->addSheet($ws);
            $this->fill($ws, $report);
        }
        $book->setActiveSheetIndex(0);

        return $book;
    }

    public function filename(RepairReport $report): string
    {
        return sprintf('laporan-repair_%s_shift%d_%d.xlsx', $report->form_date->format('Y-m-d'), $report->shift, $report->id);
    }

    public function dayFilename(Carbon $date): string
    {
        return 'laporan-repair_'.$date->format('Y-m-d').'.xlsx';
    }

    private function fill(Worksheet $ws, RepairReport $r): void
    {
        foreach (['A' => 5, 'B' => 24, 'C' => 12, 'D' => 12, 'E' => 18, 'F' => 15, 'G' => 9, 'H' => 9, 'I' => 10, 'J' => 9, 'K' => 9, 'L' => 30] as $col => $w) {
            $ws->getColumnDimension($col)->setWidth($w);
        }
        $thin = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]];
        $outline = ['borders' => ['outline' => ['borderStyle' => Border::BORDER_THIN]]];
        $center = ['alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true]];

        // ---- kepala: logo, nama perusahaan & judul, kotak nomor form
        if (is_file($logo = resource_path(self::LOGO))) {
            $d = new Drawing;
            $d->setPath($logo)->setHeight(48)->setCoordinates('A1')->setOffsetX(8)->setOffsetY(4)->setWorksheet($ws);
        }
        $ws->getStyle('A1:B3')->applyFromArray($outline);
        $ws->mergeCells('C1:J1')->mergeCells('C2:J2')->mergeCells('C3:J3');
        $this->text($ws, 'C1', 'PT STEEL PIPE INDUSTRY OF INDONESIA Tbk');
        $this->text($ws, 'C2', '(SPINDO)');
        $this->text($ws, 'C3', 'LAPORAN HASIL SORTIR / REWORK / REPAIR');
        $ws->getStyle('C1:J3')->applyFromArray($center);
        $ws->getStyle('C1:C2')->getFont()->setBold(true)->setSize(10);
        $ws->getStyle('C3')->getFont()->setBold(true)->setSize(13);
        $ws->getStyle('C1:J3')->applyFromArray($outline);
        foreach ([1 => 'No Form : QCC/QM/29', 2 => 'Revisi    : 3', 3 => 'Halaman : 1 dari 1'] as $row => $label) {
            $ws->mergeCells("K{$row}:L{$row}");
            $this->text($ws, "K{$row}", $label);
        }
        $ws->getStyle('K1:L3')->applyFromArray($thin);
        foreach ([1, 2, 3] as $row) {
            $ws->getRowDimension($row)->setRowHeight(20);
        }

        // ---- identitas laporan (kiri) dan No. NCR / uraian / asal barang (kanan)
        $label = fn (int $row, string $text, string $value) => [$this->text($ws, "A{$row}", $text), $this->text($ws, "C{$row}", ': '.$value)];
        $ws->mergeCells('A5:B5')->mergeCells('A6:B6')->mergeCells('A7:B7')->mergeCells('A8:B8');
        $label(5, 'TANGGAL', $r->form_date->format('d-m-Y'));
        // shift seperti di kertas "I / II / III": yang dipilih tebal + garis bawah (pengganti lingkaran)
        $this->text($ws, 'A6', 'SHIFT');
        $shift = new RichText;
        $shift->createText(': ');
        foreach (self::ROMAN as $no => $roman) {
            $run = $shift->createTextRun($roman);
            $run->getFont()->setName('Arial')->setSize(9)->setBold($no === (int) $r->shift)->setUnderline($no === (int) $r->shift ? 'single' : 'none');
            if ($no < 3) {
                $shift->createText(' / ');
            }
        }
        $ws->getCell('C6')->setValue($shift);
        // beberapa NCR: waktu kerja masing-masing dipisah koma, urutan sama dengan No. NCR
        $label(7, 'WAKTU KERJA', $r->ncrs->map->workTimeText(' s/d ')->join(', '));
        $this->text($ws, 'A8', 'JENIS PEKERJAAN');
        $row = 8;
        foreach (RepairReport::JOB_TYPES as $key => $text) {
            $on = in_array($key, $r->jobTypes(), true);
            $this->text($ws, "C{$row}", ($row === 8 ? ': ' : '  ').($on ? self::ON : self::OFF).' '.mb_strtoupper($text).($key === 'lain' && $on && $r->job_type_other ? ' : '.$r->job_type_other : ''));
            $row++;
        }

        $this->text($ws, 'E5', 'No NCR :');
        $ws->mergeCells('F5:J5');
        $this->text($ws, 'F5', $r->ncrText());
        $ws->mergeCells('E6:J7');
        $descriptions = $r->ncrs->pluck('description')->filter();
        $this->text($ws, 'E6', $descriptions->isNotEmpty() ? '( '.$descriptions->join('; ').' )' : '');
        $ws->getStyle('E6')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $this->text($ws, 'K5', 'DARI');
        $row = 6;
        foreach (RepairReport::SOURCES as $key => $text) {
            $on = $r->source === $key;
            $name = $key === 'lain' ? ($on && $r->source_other ? $r->source_other : '……………') : mb_strtoupper($text);
            $this->text($ws, "K{$row}", ($on ? self::ON : self::OFF).' '.$name);
            $row++;
        }
        $ws->getStyle('A5:L11')->getFont()->setSize(9);
        $ws->getStyle('A5:A8')->getFont()->setBold(true);
        $ws->getStyle('E5')->getFont()->setBold(true);
        $ws->getStyle('K5')->getFont()->setBold(true);
        $ws->getStyle('A4:L12')->applyFromArray($outline);

        // ---- tabel isi, kolom sama dengan kertas
        $ws->mergeCells('A13:A14')->mergeCells('B13:B14')->mergeCells('C13:C14')->mergeCells('D13:D14')->mergeCells('E13:E14')->mergeCells('F13:F14')
            ->mergeCells('G13:I13')->mergeCells('J13:K13')->mergeCells('L13:L14');
        foreach ([
            'A13' => 'No', 'B13' => 'CUSTOMER', 'C13' => 'NO. ORDER', 'D13' => 'SPEC.', 'E13' => 'KODE MATERIAL', 'F13' => 'NO. BATCH',
            'G13' => 'UKURAN', 'G14' => "DIA\n(Inch/mm)", 'H14' => "TEBAL\n(mm)", 'I14' => "PANJANG\n(mm)",
            'J13' => 'JUMLAH', 'J14' => "OK\n(btg)", 'K14' => "NG\n(btg)", 'L13' => 'KETERANGAN',
        ] as $cell => $text) {
            $this->text($ws, $cell, $text);
        }
        $ws->getStyle('A13:L14')->applyFromArray($thin + $center);
        $ws->getStyle('A13:L14')->getFont()->setBold(true);
        $ws->getRowDimension(14)->setRowHeight(26);

        $items = $r->items->sortBy('seq')->values();
        $rows = max(self::MIN_ROWS, $items->count());
        $last = self::FIRST_ROW + $rows - 1;
        $items->each(function (RepairReportItem $it, int $i) use ($ws) {
            $row = self::FIRST_ROW + $i;
            $ws->setCellValue("A{$row}", $i + 1);
            $this->text($ws, "B{$row}", $it->customer?->name ?? '');
            $this->text($ws, "C{$row}", $it->order_no ?? '');
            $this->text($ws, "D{$row}", $it->spec ?? '');
            $this->text($ws, "E{$row}", $it->material_code ?? '');
            $this->text($ws, "F{$row}", $it->batch_no ?? '');
            $ws->setCellValue("G{$row}", (float) $it->dia);
            $ws->setCellValue("H{$row}", (float) $it->thickness_mm);
            $ws->setCellValue("I{$row}", (float) $it->length_mm);
            $ws->setCellValue("J{$row}", (int) $it->ok_qty);
            $ws->setCellValue("K{$row}", $it->ng_qty ? (int) $it->ng_qty : null);
            $this->text($ws, "L{$row}", $it->note ?? '');
        });
        $ws->getStyle('A'.self::FIRST_ROW.":L{$last}")->applyFromArray($thin);
        $ws->getStyle('A'.self::FIRST_ROW.":L{$last}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $ws->getStyle('A'.self::FIRST_ROW.":A{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $ws->getStyle('G'.self::FIRST_ROW.":K{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $ws->getStyle('G'.self::FIRST_ROW.":I{$last}")->getNumberFormat()->setFormatCode('0.##');
        for ($row = self::FIRST_ROW; $row <= $last; $row++) {
            $ws->getRowDimension($row)->setRowHeight(20);
        }

        // ---- tanda tangan: dibiarkan kosong untuk ditandatangani manual setelah dicetak
        $sign = $last + 2;
        foreach ([['A', 'C', 'DITERIMA OLEH', '(GIGR)'], ['D', 'F', 'DIKETAHUI OLEH', ''], ['G', 'I', 'QC', ''], ['J', 'L', 'DIBUAT OLEH', '']] as [$from, $to, $title, $role]) {
            $ws->mergeCells("{$from}{$sign}:{$to}{$sign}");
            $this->text($ws, "{$from}{$sign}", $title);
            $ws->mergeCells($from.($sign + 1).":{$to}".($sign + 3));
            $ws->mergeCells($from.($sign + 4).":{$to}".($sign + 4));
            $this->text($ws, $from.($sign + 4), '( ……………………………… )'.($role ? '  '.$role : ''));
            $ws->getStyle("{$from}{$sign}:{$to}".($sign + 4))->applyFromArray($outline + $center);
        }
        $ws->getStyle("A{$sign}:L{$sign}")->getFont()->setBold(true);
        $karu = trim(($r->user?->name ?? '').($r->operator_name ? ' · Operator: '.$r->operator_name : ''));
        $this->text($ws, 'A'.($sign + 6), '*Input by : '.$karu);
        $this->text($ws, 'A'.($sign + 7), 'Distribusi :   PUTIH : QA/QC (GIGR/RUD)        MERAH : WAREHOUSE        KUNING : DEPT. TERKAIT');
        $ws->getStyle('A'.($sign + 6).':A'.($sign + 7))->getFont()->setSize(8)->setItalic(true);

        // ---- cetak: A4 mendatar, muat satu halaman lebar
        $ws->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)->setFitToHeight(0)->setPrintArea('A1:L'.($sign + 7));
        $ws->getPageMargins()->setTop(0.4)->setBottom(0.4)->setLeft(0.3)->setRight(0.3);
    }

    /** Isian karu selalu ditulis sebagai teks (isian berawalan "=" tidak menjadi rumus). */
    private function text(Worksheet $ws, string $cell, string $value): void
    {
        $ws->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
    }
}
