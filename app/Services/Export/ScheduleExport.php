<?php

namespace App\Services\Export;

use App\Models\ProductionSchedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export schedule produksi + actual isian karu, tata letak mengikuti sheet DATA template schedule (docs "tamplate schedule").
 *  - DATA        : satu baris = satu baris schedule. Kolom B–V dari schedule (template PPIC "tamplate schedule sesuai pro" + QTY PLANNING HARI di O), kolom actual
 *                  (OK, NC, NG, JK, CT, SU, DT) dari Form Rekapan karu dengan tanggal, mesin & No. PRO yang sama; TOTAL STD, ACT/JAM, ACT/PLAN,
 *                  ACT/STD% & CT% rumus seperti template (TOTAL STD = PCS / JAM ÷ 60 × CT).
 *  - INPUT KARU  : semua isian Form Rekapan pada rentang tanggal & filter area / mesin / proses yang sama, termasuk PRO di luar schedule.
 * NG = Reject (second_grade_qty); SU = Set Up + Bongkar; CT = Jam kerja − (SU + DT), sama dengan Monitoring Karu.
 */
class ScheduleExport
{
    /** Rentang tanggal maksimal satu export (selisih hari). */
    public const MAX_DAYS = 92;

    private const HEADER_ROW = 6;

    private const FIRST_ROW = 7;

    private const HEAD_FILL = 'FFD9E1F2';

    private const ACTUAL_FILL = 'FFE2EFDA';

    /**
     * @param  Collection<int, ProductionSchedule>  $schedules  sudah urut, memuat machine, area & customer
     * @param  array{area_id: ?int, machine_id: ?int, types: array<int, string>}  $filter
     */
    public function build(Collection $schedules, string $from, string $to, array $filter): Spreadsheet
    {
        $inputs = $this->karuInputs($from, $to, $filter);
        $book = new Spreadsheet;
        $book->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);

        $data = $book->getActiveSheet()->setTitle('DATA');
        $matched = $this->fillData($data, $schedules, $inputs, $from, $to);

        $karu = new Worksheet($book, 'INPUT KARU');
        $book->addSheet($karu);
        $this->fillInputs($karu, $inputs, $matched, $schedules, $from, $to);

        $book->setActiveSheetIndex(0);

        return $book;
    }

    public function filename(string $from, string $to): string
    {
        return 'schedule-actual_'.$from.($to !== $from ? '_sd_'.$to : '').'.xlsx';
    }

    /**
     * Isian Form Rekapan karu (form tidak terhapus), satu baris per mesin / PRO per form, dengan menit SU & DT.
     *
     * @return Collection<int, object>
     */
    private function karuInputs(string $from, string $to, array $filter): Collection
    {
        $problems = DB::table('production_form_problems')->groupBy('production_form_item_id')
            ->selectRaw("production_form_item_id, SUM(CASE WHEN kind IN ('setup', 'bongkar') THEN COALESCE(minutes, 0) ELSE 0 END) as su, SUM(CASE WHEN kind = 'dt' THEN COALESCE(minutes, 0) ELSE 0 END) as dt");

        return DB::table('production_form_items as i')
            ->join('production_forms as f', 'f.id', '=', 'i.production_form_id')
            ->leftJoin('machines as m', 'm.id', '=', 'i.machine_id')
            ->leftJoin('areas as a', 'a.id', '=', 'm.area_id')
            ->leftJoin('users as u', 'u.id', '=', 'f.user_id')
            ->leftJoinSub($problems, 'p', 'p.production_form_item_id', '=', 'i.id')
            ->whereNull('f.deleted_at')
            ->whereBetween('f.form_date', [$from, $to])
            ->when($filter['area_id'], fn ($q, $id) => $q->where('m.area_id', $id))
            ->when($filter['machine_id'], fn ($q, $id) => $q->where('i.machine_id', $id))
            ->when($filter['types'], fn ($q, $types) => $q->whereIn('m.type', $types))
            ->orderBy('f.form_date')->orderBy('f.shift')->orderBy('m.code')->orderBy('i.id')
            ->get([
                'i.id', 'f.form_date', 'f.shift', 'u.name as karu', 'i.machine_id', 'm.code as machine', 'm.type as machine_type', 'a.name as area',
                'i.order_no', 'i.std_output', 'i.act_output', 'i.planned_qty', 'i.ok_qty', 'i.nc_qty', 'i.second_grade_qty', 'i.working_minutes',
                DB::raw('COALESCE(p.su, 0) as su'), DB::raw('COALESCE(p.dt, 0) as dt'),
            ])
            ->map(function ($r) {
                $r->form_date = Carbon::parse($r->form_date)->toDateString();
                $r->key = $r->form_date.'|'.$r->machine_id.'|'.$r->order_no;

                return $r;
            });
    }

    /**
     * @return array<string, true> kunci isian karu (tanggal|mesin|PRO) yang sudah tercatat di baris schedule
     */
    private function fillData(Worksheet $ws, Collection $schedules, Collection $inputs, string $from, string $to): array
    {
        $headers = [
            'B' => 'TANGGAL', 'C' => 'AREA', 'D' => 'CUSTOMER', 'E' => 'PROSES', 'F' => 'WORK CENTER', 'G' => 'NO PRO', 'H' => 'KODE MATERIAL',
            'I' => 'PS', 'J' => 'SPEC', 'K' => 'D', 'L' => 'T', 'M' => 'L', 'N' => 'PLANNING PCS', 'O' => 'PLANNING KG', 'P' => 'Bahan LT',
            'Q' => 'SET UP', 'R' => 'JAM KERJA', 'S' => 'REMARKS', 'T' => 'TOTAL JAM', 'U' => 'PCS / JAM',
            'V' => 'TOTAL STD', 'W' => 'ACT/JAM (CT)', 'X' => 'ACT/PLAN', 'Y' => 'ACT/STD%', 'Z' => 'CT%',
            'AA' => 'OK', 'AB' => 'NC', 'AC' => 'NG', 'AD' => 'TOTAL PC', 'AE' => 'JK', 'AF' => 'CT', 'AG' => 'SU & DT', 'AH' => 'SU', 'AI' => 'DT',
            'AJ' => 'INPUT KARU',
        ];
        $this->title($ws, 'SCHEDULE PRODUKSI & ACTUAL INPUT KARU', $from, $to);
        $this->header($ws, $headers);

        // isian karu dijumlah per tanggal + mesin + PRO; satu kelompok hanya ditulis di baris schedule pertama yang cocok
        $groups = $inputs->filter(fn ($r) => $r->order_no)->groupBy('key');
        $byPro = $groups->keys()->groupBy(fn (string $key) => explode('|', $key)[0].'|'.explode('|', $key)[2]);
        $used = [];
        $daily = [];

        $row = self::FIRST_ROW;
        foreach ($schedules as $s) {
            $daily[$row] = $s->daily_planned_qty;
            $date = $s->schedule_date->toDateString();
            $keys = [];
            if ($s->order_no) {
                // schedule tanpa mesin: semua isian PRO itu pada tanggal yang sama
                $keys = $s->machine_id ? [$date.'|'.$s->machine_id.'|'.$s->order_no] : ($byPro[$date.'|'.$s->order_no] ?? collect())->all();
                $keys = array_values(array_filter($keys, fn ($k) => isset($groups[$k]) && ! isset($used[$k])));
            }
            $actual = collect($keys)->flatMap(fn ($k) => $groups[$k]);
            foreach ($keys as $k) {
                $used[$k] = true;
            }

            $ws->setCellValue("B{$row}", ExcelDate::PHPToExcel($s->schedule_date->copy()->startOfDay()));
            $this->text($ws, "C{$row}", $s->area?->name);
            $this->text($ws, "D{$row}", $s->customer?->name);
            $this->text($ws, "E{$row}", ProductionSchedule::processName($s->machine?->type));
            $this->text($ws, "F{$row}", $s->machine?->code);
            $this->text($ws, "G{$row}", $s->order_no);
            $this->text($ws, "H{$row}", $s->material_code);
            $this->text($ws, "I{$row}", $s->ps);
            $this->text($ws, "J{$row}", $s->spec);
            // D: angka (22.2) sebagai angka, pipa kotak (32/32) sebagai teks
            is_numeric($s->diameter_mm) ? $ws->setCellValue("K{$row}", (float) $s->diameter_mm) : $this->text($ws, "K{$row}", $s->diameter_mm);
            $ws->setCellValue("L{$row}", $s->thickness_mm);
            $ws->setCellValue("M{$row}", $s->length_mm);
            $ws->setCellValue("N{$row}", $s->planned_qty);
            $ws->setCellValue("O{$row}", $s->planned_kg);
            $this->text($ws, "P{$row}", $s->material_lt);
            $ws->setCellValue("Q{$row}", $s->setup_time);
            $ws->setCellValue("R{$row}", $s->work_time);
            $this->text($ws, "S{$row}", $s->remarks);
            $ws->setCellValue("T{$row}", $s->total_hours);
            $ws->setCellValue("U{$row}", $s->std_per_hour);

            $this->formula($ws, "V{$row}", "=IF(OR(U{$row}=\"\",AF{$row}=\"\"),\"\",U{$row}/60*AF{$row})");
            $this->formula($ws, "W{$row}", "=IFERROR(AD{$row}/AF{$row}*60,\"\")");
            $this->formula($ws, "X{$row}", "=IFERROR(AD{$row}/N{$row},\"\")");
            $this->formula($ws, "Y{$row}", "=IFERROR(AD{$row}/V{$row},\"\")");
            $this->formula($ws, "Z{$row}", "=IFERROR(AF{$row}/AE{$row},\"\")");
            if ($actual->isNotEmpty()) {
                $this->actualCells($ws, $row, $actual);
                $this->text($ws, "AJ{$row}", $actual->map(fn ($r) => 'S'.$r->shift.' '.$r->karu)->unique()->join(', '));
            }
            $this->formula($ws, "AD{$row}", "=IF(COUNT(AA{$row}:AC{$row})=0,\"\",SUM(AA{$row}:AC{$row}))");
            $this->formula($ws, "AG{$row}", "=IF(COUNT(AH{$row}:AI{$row})=0,\"\",AH{$row}+AI{$row})");
            $row++;
        }
        $this->finish($ws, $row - 1, 'AJ', [
            'B' => 'dd/mm/yyyy', 'K' => '0.##', 'L' => '0.##', 'M' => '0.##',
            'N' => '#,##0', 'O' => '#,##0.##', 'Q' => '#,##0.##', 'R' => '#,##0.##', 'T' => '#,##0.##', 'U' => '#,##0',
            'V' => '#,##0', 'W' => '#,##0', 'X' => '0%', 'Y' => '0%', 'Z' => '0%',
            'AA' => '#,##0', 'AB' => '#,##0', 'AC' => '#,##0', 'AD' => '#,##0', 'AE' => '#,##0', 'AF' => '#,##0', 'AG' => '#,##0', 'AH' => '#,##0', 'AI' => '#,##0',
        ], ['V', 'AI']);

        // baris 4: total yang mengikuti filter Excel (SUBTOTAL), rasio dari totalnya, seperti template
        $last = max(self::FIRST_ROW, $row - 1);
        foreach (['N', 'O', 'V', 'AA', 'AB', 'AC', 'AD', 'AE', 'AF', 'AG', 'AH', 'AI'] as $col) {
            $this->formula($ws, "{$col}4", "=SUBTOTAL(9,{$col}".self::FIRST_ROW.":{$col}{$last})");
        }
        $this->formula($ws, 'W4', '=IFERROR(AD4/AF4*60,"")');
        $this->formula($ws, 'X4', '=IFERROR(AD4/N4,"")');
        $this->formula($ws, 'Y4', '=IFERROR(AD4/V4,"")');
        $this->formula($ws, 'Z4', '=IFERROR(AF4/AE4,"")');
        $this->text($ws, 'M4', 'TOTAL');
        $ws->getStyle('M4:AI4')->getFont()->setBold(true);
        $ws->getStyle('N4')->getNumberFormat()->setFormatCode('#,##0');
        $ws->getStyle('O4')->getNumberFormat()->setFormatCode('#,##0.##');
        $ws->getStyle('V4:W4')->getNumberFormat()->setFormatCode('#,##0');
        $ws->getStyle('X4:Z4')->getNumberFormat()->setFormatCode('0%');
        $ws->getStyle('AA4:AI4')->getNumberFormat()->setFormatCode('#,##0');

        foreach (['B' => 11, 'C' => 9, 'D' => 28, 'E' => 10, 'F' => 11, 'G' => 14, 'H' => 22, 'I' => 7, 'J' => 12, 'K' => 7, 'L' => 6, 'M' => 8,
            'N' => 10, 'O' => 10, 'P' => 10, 'Q' => 8, 'R' => 9, 'S' => 20, 'T' => 9, 'U' => 9, 'AJ' => 30] as $col => $w) {
            $ws->getColumnDimension($col)->setWidth($w);
        }
        foreach (['V', 'W', 'X', 'Y', 'Z', 'AA', 'AB', 'AC', 'AD', 'AE', 'AF', 'AG', 'AH', 'AI'] as $col) {
            $ws->getColumnDimension($col)->setWidth(9);
        }
        $ws->getColumnDimension('A')->setWidth(2);

        // QTY PLANNING HARI disisipkan setelah PLANNING PCS; rumus, filter & format kolom sesudahnya ikut bergeser.
        // Saat menggeser, PhpSpreadsheet menulis ulang rumus lewat setValue: pakai binder bawaan supaya tetap rumus (teks isian ditulis eksplisit, tidak ikut).
        $binder = Cell::getValueBinder();
        Cell::setValueBinder(new DefaultValueBinder);
        try {
            $ws->insertNewColumnBefore('O');
        } finally {
            Cell::setValueBinder($binder);
        }
        $this->text($ws, 'O'.self::HEADER_ROW, 'QTY PLANNING HARI');
        foreach ($daily as $r => $qty) {
            $ws->setCellValue("O{$r}", $qty);
        }
        $this->formula($ws, 'O4', '=SUBTOTAL(9,O'.self::FIRST_ROW.':O'.$last.')');
        // ACT/PLAN dibanding QTY PLANNING HARI bila ada (PLANNING PCS bisa berupa total PRO), selain itu PLANNING PCS
        foreach (array_keys($daily) as $r) {
            $this->formula($ws, "Y{$r}", "=IFERROR(AE{$r}/IF(O{$r}=\"\",N{$r},O{$r}),\"\")");
        }
        $this->formula($ws, 'Y4', '=IFERROR(AE4/IF(O4>0,O4,N4),"")');
        $ws->getColumnDimension('O')->setWidth(10);

        return $used;
    }

    /**
     * @param  Collection<int, ProductionSchedule>  $schedules
     */
    private function fillInputs(Worksheet $ws, Collection $inputs, array $matched, Collection $schedules, string $from, string $to): void
    {
        $headers = [
            'B' => 'TANGGAL', 'C' => 'SHIFT', 'D' => 'AREA', 'E' => 'PROSES', 'F' => 'WORK CENTER', 'G' => 'NO PRO', 'H' => 'CUSTOMER', 'I' => 'KARU',
            'J' => 'STD PC/JAM', 'K' => 'ACT PC/JAM', 'L' => 'PLANNING', 'M' => 'OK', 'N' => 'NC', 'O' => 'NG', 'P' => 'TOTAL PC',
            'Q' => 'JK', 'R' => 'CT', 'S' => 'SU', 'T' => 'DT', 'U' => 'CT%', 'V' => 'DI SCHEDULE',
        ];
        $this->title($ws, 'INPUT ACTUAL KARU (FORM REKAPAN)', $from, $to);
        $this->header($ws, $headers);

        // customer dari schedule (Form Rekapan tidak menyimpan customer)
        $customers = $schedules->filter(fn ($s) => $s->order_no && $s->customer)->mapWithKeys(fn ($s) => [$s->order_no => $s->customer->name]);
        $missing = $inputs->pluck('order_no')->filter()->unique()->diff($customers->keys())->values();
        if ($missing->isNotEmpty()) {
            $customers = $customers->union(ProductionSchedule::whereIn('order_no', $missing)->whereNotNull('customer_id')->with('customer:id,name')
                ->orderByDesc('schedule_date')->get(['order_no', 'customer_id'])->unique('order_no')->mapWithKeys(fn ($s) => [$s->order_no => $s->customer?->name]));
        }

        $row = self::FIRST_ROW;
        foreach ($inputs as $r) {
            $ws->setCellValue("B{$row}", ExcelDate::PHPToExcel(Carbon::parse($r->form_date)->startOfDay()));
            $ws->setCellValue("C{$row}", (int) $r->shift);
            $this->text($ws, "D{$row}", $r->area);
            $this->text($ws, "E{$row}", ProductionSchedule::processName($r->machine_type));
            $this->text($ws, "F{$row}", $r->machine);
            $this->text($ws, "G{$row}", $r->order_no);
            $this->text($ws, "H{$row}", $r->order_no ? ($customers[$r->order_no] ?? null) : null);
            $this->text($ws, "I{$row}", $r->karu);
            $ws->setCellValue("J{$row}", $r->std_output === null ? null : (float) $r->std_output);
            $ws->setCellValue("K{$row}", $r->act_output === null ? null : (float) $r->act_output);
            $ws->setCellValue("L{$row}", $r->planned_qty);
            $ws->setCellValue("M{$row}", (int) $r->ok_qty);
            $ws->setCellValue("N{$row}", (int) $r->nc_qty);
            $ws->setCellValue("O{$row}", (int) $r->second_grade_qty);
            $this->formula($ws, "P{$row}", "=SUM(M{$row}:O{$row})");
            $ws->setCellValue("Q{$row}", (int) $r->working_minutes);
            $ws->setCellValue("R{$row}", max(0, (int) $r->working_minutes - (int) $r->su - (int) $r->dt));
            $ws->setCellValue("S{$row}", (int) $r->su);
            $ws->setCellValue("T{$row}", (int) $r->dt);
            $this->formula($ws, "U{$row}", "=IFERROR(R{$row}/Q{$row},\"\")");
            $this->text($ws, "V{$row}", isset($matched[$r->key]) ? 'Ya' : 'Tidak');
            $row++;
        }
        $this->finish($ws, $row - 1, 'V', [
            'B' => 'dd/mm/yyyy', 'J' => '#,##0', 'K' => '#,##0', 'L' => '#,##0', 'M' => '#,##0', 'N' => '#,##0', 'O' => '#,##0', 'P' => '#,##0',
            'Q' => '#,##0', 'R' => '#,##0', 'S' => '#,##0', 'T' => '#,##0', 'U' => '0%',
        ], ['M', 'T']);

        $last = max(self::FIRST_ROW, $row - 1);
        foreach (['L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T'] as $col) {
            $this->formula($ws, "{$col}4", "=SUBTOTAL(9,{$col}".self::FIRST_ROW.":{$col}{$last})");
        }
        $this->formula($ws, 'U4', '=IFERROR(R4/Q4,"")');
        $this->text($ws, 'K4', 'TOTAL');
        $ws->getStyle('K4:U4')->getFont()->setBold(true);
        $ws->getStyle('L4:T4')->getNumberFormat()->setFormatCode('#,##0');
        $ws->getStyle('U4')->getNumberFormat()->setFormatCode('0%');

        foreach (['A' => 2, 'B' => 11, 'C' => 6, 'D' => 9, 'E' => 10, 'F' => 11, 'G' => 14, 'H' => 28, 'I' => 16, 'V' => 12] as $col => $w) {
            $ws->getColumnDimension($col)->setWidth($w);
        }
        foreach (['J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U'] as $col) {
            $ws->getColumnDimension($col)->setWidth(9);
        }
    }

    /** Kolom actual baris schedule (jumlah semua isian karu yang cocok). */
    private function actualCells(Worksheet $ws, int $row, Collection $actual): void
    {
        $sum = fn (string $f) => (int) $actual->sum(fn ($r) => (int) $r->{$f});
        $work = $sum('working_minutes');
        $su = $sum('su');
        $dt = $sum('dt');
        $ws->setCellValue("AA{$row}", $sum('ok_qty'));
        $ws->setCellValue("AB{$row}", $sum('nc_qty'));
        $ws->setCellValue("AC{$row}", $sum('second_grade_qty'));
        $ws->setCellValue("AE{$row}", $work);
        $ws->setCellValue("AF{$row}", (int) $actual->sum(fn ($r) => max(0, (int) $r->working_minutes - (int) $r->su - (int) $r->dt)));
        $ws->setCellValue("AH{$row}", $su);
        $ws->setCellValue("AI{$row}", $dt);
    }

    private function title(Worksheet $ws, string $title, string $from, string $to): void
    {
        $this->text($ws, 'B1', $title);
        $period = Carbon::parse($from)->format('d/m/Y').($to !== $from ? ' s/d '.Carbon::parse($to)->format('d/m/Y') : '');
        $this->text($ws, 'B2', 'Periode: '.$period.' · diekspor '.now()->format('d/m/Y H:i'));
        $ws->getStyle('B1')->getFont()->setBold(true)->setSize(13);
        $ws->getStyle('B2')->getFont()->setItalic(true)->setSize(8);
    }

    /** @param  array<string, string>  $headers */
    private function header(Worksheet $ws, array $headers): void
    {
        foreach ($headers as $col => $text) {
            $this->text($ws, $col.self::HEADER_ROW, $text);
        }
        $first = array_key_first($headers);
        $last = array_key_last($headers);
        $range = $first.self::HEADER_ROW.':'.$last.self::HEADER_ROW;
        $ws->getStyle($range)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::HEAD_FILL]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
        $ws->getRowDimension(self::HEADER_ROW)->setRowHeight(28);
    }

    /**
     * Garis tabel, format angka, kolom actual diwarnai, filter & beku judul.
     *
     * @param  array<string, string>  $formats
     * @param  array{0: string, 1: string}  $actualCols  rentang kolom hasil / actual (diwarnai hijau muda di judul)
     */
    private function finish(Worksheet $ws, int $last, string $lastCol, array $formats, array $actualCols): void
    {
        $ws->getStyle($actualCols[0].self::HEADER_ROW.':'.$actualCols[1].self::HEADER_ROW)->getFill()->getStartColor()->setARGB(self::ACTUAL_FILL);
        if ($last >= self::FIRST_ROW) {
            $ws->getStyle('B'.self::FIRST_ROW.":{$lastCol}{$last}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            foreach ($formats as $col => $format) {
                $ws->getStyle($col.self::FIRST_ROW.":{$col}{$last}")->getNumberFormat()->setFormatCode($format);
            }
        }
        $ws->setAutoFilter('B'.self::HEADER_ROW.":{$lastCol}".max(self::FIRST_ROW, $last));
        $ws->freezePane('C'.self::FIRST_ROW);
    }

    /** Rumus ditulis eksplisit: value binder aplikasi menyimpan teks berawalan "=" sebagai teks (pengaman isian karu). */
    private function formula(Worksheet $ws, string $cell, string $formula): void
    {
        $ws->setCellValueExplicit($cell, $formula, DataType::TYPE_FORMULA);
    }

    /** Teks isian ditulis apa adanya (isian berawalan "=" tidak menjadi rumus). */
    private function text(Worksheet $ws, string $cell, ?string $value): void
    {
        if ($value !== null && $value !== '') {
            $ws->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
        }
    }
}
