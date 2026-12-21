<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Machine;
use App\Models\ProductionSchedule;
use App\Models\ScheduleProStatus;
use App\Models\User;
use App\Services\Import\ExcelValue;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Schedule produksi: baca file Excel schedule (sheet DATA template PPIC, atau sheet SCHEDULE per tanggal), simpan per tanggal, hitung progres PRO dari Form Rekapan,
 * dan cari PRO untuk diisi otomatis di form karu.
 */
class ScheduleService
{
    private const HEADER_SCAN_ROWS = 40;

    /** Berhenti membaca sheet setelah sekian baris kosong berturut-turut (sisa format / rumus di bawah tabel). */
    private const BLANK_RUN_STOP = 500;

    /**
     * Kolom template schedule (header dinormalisasi ExcelValue::header), sheet DATA kolom B–U template PPIC terbaru
     * ("tamplate schedule sesuai pro"): … L, PLANNING PCS, QTY PLANNING HARI (dibaca dari judul kolom, posisinya bebas), PLANNING KG, Bahan LT, SET UP, JAM KERJA, REMARKS, TOTAL JAM, PCS / JAM.
     * Nama lama (PLANNING, STD PC/JAM, Start, Finish) tetap dibaca untuk file template lama. Kolom aktual (TOTAL STD, OK, NC, JK, ...) diabaikan.
     *
     * Template per tanggal (sheet SCHEDULE "SCHEDULE HAVEN DES"): tanpa kolom TANGGAL; judul kolom berikutnya berupa tanggal dan isinya
     * qty planning hari itu. Satu PRO = blok baris PLAN / ACT / NG (kolom DATA), yang dibaca hanya baris PLAN. PCS = total PRO,
     * KG, LOG TUBE, Jam Kerja = tanggal & jam mulai PRO (jadi Start), Pcs/ Jam. Alias dicoba berurutan: WORK CENTER didahulukan dari MESIN.
     */
    private const COLUMNS = [
        'date' => ['tanggal'],
        'customer' => ['customer'],
        'machine' => ['work center', 'kode mesin', 'mesin'],
        'order_no' => ['no pro', 'pro', 'no order'],
        'material_code' => ['kode material'],
        'ps' => ['ps'],
        'spec' => ['spec'],
        'diameter_mm' => ['d'],
        'thickness_mm' => ['t'],
        'length_mm' => ['l'],
        'start_at' => ['start'],
        'finish_at' => ['finish'],
        'std_per_hour' => ['pcs jam', 'pc jam', 'std pc jam'],
        'material_lt' => ['bahan lt', 'log tube', 'long tube'],
        'planned_qty' => ['planning pcs', 'planning', 'pcs'],
        'daily_planned_qty' => ['qty planning hari', 'qty planing hari', 'qty plan hari', 'planning hari', 'planing hari', 'qty planning per hari', 'planning per hari'],
        'planned_kg' => ['planning kg', 'kg'],
        'setup_time' => ['set up', 'setup'],
        'work_time' => ['jam kerja'],
        'remarks' => ['remarks', 'remark'],
        'total_hours' => ['total jam'],
        // kolom tambahan file PPIC sheet SCHEDULE
        'ppic_status' => ['status'],
        'size_code' => ['ukuran'],
        'running_hours' => ['running jam', 'running'],
        'stop_hour' => ['stop'],
        'row_kind' => ['data'],
    ];

    /** Wajib ada di judul kolom, ditambah TANGGAL atau kolom-kolom tanggal (template per tanggal). */
    private const REQUIRED = ['machine', 'order_no'];

    /** Schedule (import & tambah manual) paling jauh sekian hari ke depan; menangkap salah ketik tahun / bulan. */
    public const MAX_DAYS_AHEAD = 60;

    /** Satu file schedule maksimal sekian baris (± 70 baris per hari). */
    private const MAX_ROWS = 5000;

    /** Batas angka per kolom (sama dengan input manual) agar muat di kolom database. */
    private const NUMBERS = [
        'thickness_mm' => ['T', 1000],
        'length_mm' => ['L', 100000],
        'std_per_hour' => ['PCS / JAM', 1000000],
        'planned_qty' => ['PLANNING PCS', 10000000],
        'daily_planned_qty' => ['QTY PLANNING HARI', 10000000],
        'planned_kg' => ['PLANNING KG', 9999999999],
        'setup_time' => ['SET UP', 99999999],
        'work_time' => ['JAM KERJA', 99999999],
        'total_hours' => ['TOTAL JAM', 99999999],
        'running_hours' => ['RUNNING (JAM)', 99999999],
        'start_hour' => ['START', 99999999],
        'stop_hour' => ['STOP', 99999999],
    ];

    /** Panjang maksimal teks per kolom (sama dengan input manual). */
    private const TEXTS = ['material_code' => ['KODE MATERIAL', 60], 'ps' => ['PS', 30], 'spec' => ['SPEC', 60], 'material_lt' => ['BAHAN LT', 60], 'remarks' => ['REMARKS', 191],
        'ppic_status' => ['STATUS', 10], 'size_code' => ['UKURAN', 30]];

    private const CUSTOMER_MAX = 150;

    /**
     * Baca file schedule. Baris tanpa tanggal & PRO (baris total / kosong) dilewati.
     *
     * @return array{rows: list<array<string, mixed>>, errors: list<string>, warnings: list<string>, dates: list<string>}
     */
    public function parse(string $path): array
    {
        // baris kosong ikut dihitung supaya nomor baris di pesan sama dengan nomor baris Excel (template punya baris kosong di atas header)
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));
        $sheet = null;
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $s) {
                $found = $this->readSheet($s);
                if ($found !== null && ($sheet === null || in_array(strtoupper($s->getName()), ['DATA', 'SCHEDULE'], true))) {
                    $sheet = $found;
                }
            }
        } catch (OpenSpoutException) {
            return ['rows' => [], 'errors' => ['File tidak bisa dibaca sebagai Excel. Simpan ulang file dari Excel sebagai .xlsx / .xlsm lalu import lagi.'], 'warnings' => [], 'dates' => []];
        } finally {
            $reader->close();
        }

        if ($sheet === null) {
            return ['rows' => [], 'errors' => ['Kolom TANGGAL (atau kolom-kolom tanggal), WORK CENTER dan NO PRO tidak ditemukan. Pakai file schedule dengan sheet DATA / SCHEDULE seperti template.'], 'warnings' => [], 'dates' => []];
        }

        return $this->normalize($sheet['rows'], $sheet['name']);
    }

    /**
     * Baris mentah satu sheet beserta nomor barisnya, mulai setelah header; null bila sheet bukan sheet schedule.
     * Template per tanggal: isi kolom tanggal dikumpulkan di '__daily' (tanggal => qty), baris ACT / NG langsung dilewati.
     *
     * @return array{name: string, rows: list<array{0: int, 1: array<string, mixed>}>}|null
     */
    private function readSheet(object $sheet): ?array
    {
        $header = null;
        $rows = [];
        $n = 0;
        $blankRun = 0;
        foreach ($sheet->getRowIterator() as $row) {
            $n++;
            $cells = ExcelValue::rowValues($row);
            if ($header === null) {
                if ($n > self::HEADER_SCAN_ROWS) {
                    return null;
                }
                $header = $this->headerMap($cells);

                continue;
            }
            ['map' => $map, 'dates' => $dateCols] = $header;
            $values = [];
            foreach ($map as $field => $index) {
                $values[$field] = $cells[$index] ?? null;
            }
            if ($dateCols) {
                if (isset($map['row_kind']) && strtoupper(trim((string) ExcelValue::str($values['row_kind']))) !== 'PLAN') {
                    continue;
                }
                $values['__daily'] = [];
                foreach ($dateCols as $index => $date) {
                    $values['__daily'][$date] = $cells[$index] ?? null;
                }
            }
            // baris kosong tidak disimpan; template berformat sampai ±1 juta baris, jadi berhenti setelah banyak baris kosong berturut-turut
            if (collect($values)->flatten()->every(fn ($v) => $v === null || $v === '')) {
                if (++$blankRun >= self::BLANK_RUN_STOP) {
                    break;
                }

                continue;
            }
            $blankRun = 0;
            $rows[] = [$n, $values];
            if (count($rows) > self::MAX_ROWS + 50) {
                break;
            }
        }

        return $header === null ? null : ['name' => $sheet->getName(), 'rows' => $rows];
    }

    /**
     * Posisi kolom schedule di baris header; null bila baris ini bukan header (WORK CENTER & NO PRO wajib ada, ditambah TANGGAL
     * atau kolom-kolom tanggal). Alias tiap kolom dicoba berurutan, kolom pertama yang cocok yang dipakai.
     * Template per tanggal (tanpa TANGGAL): judul kolom berupa tanggal = qty planning hari itu.
     *
     * @param  array<int, mixed>  $cells
     * @return array{map: array<string, int>, dates: array<int, string>}|null
     */
    private function headerMap(array $cells): ?array
    {
        $headers = [];
        $dates = [];
        foreach ($cells as $i => $cell) {
            if (is_string($cell)) {
                $headers[$i] = ExcelValue::header($cell);
            } elseif (($cell instanceof DateTimeInterface || is_int($cell) || is_float($cell)) && ($date = ExcelValue::date($cell)) !== null && $this->inRange($date)) {
                $dates[$i] = $date;
            }
        }
        $map = [];
        foreach (self::COLUMNS as $field => $names) {
            foreach ($names as $name) {
                if (($i = array_search($name, $headers, true)) !== false) {
                    $map[$field] = $i;
                    break;
                }
            }
        }
        if (array_diff(self::REQUIRED, array_keys($map))) {
            return null;
        }
        if (isset($map['date'])) {
            return ['map' => $map, 'dates' => []];
        }

        return $dates ? ['map' => $map, 'dates' => $dates] : null;
    }

    /**
     * Template per tanggal → satu baris mentah per tanggal yang ada qty-nya (seperti template DATA). Qty planning hari dibulatkan
     * kumulatif supaya jumlahnya tetap sama dengan PCS. PLANNING PCS = total PRO di file (PRO bisa dipecah ke beberapa blok);
     * blok dobel (PRO, mesin & tanggal sama) qty harinya dijumlah. Jam Kerja (tanggal & jam mulai) jadi Start di tanggal mulainya.
     * Tanggal lalu & lebih dari MAX_DAYS_AHEAD hari ke depan dilewati: file ini berisi sebulan penuh.
     *
     * @param  list<array{0: int, 1: array<string, mixed>}>  $raw
     * @return array{0: list<array{0: int, 1: array<string, mixed>}>, 1: list<string>, 2: int}
     */
    private function expandDaily(array $raw, string $firstDay, string $lastDay): array
    {
        $proTotal = [];
        foreach ($raw as [, $v]) {
            $order = $this->orderNo($v['order_no'] ?? null);
            $pcs = ExcelValue::num($v['planned_qty'] ?? null);
            if ($order !== null && $pcs !== null && $pcs > 0) {
                $proTotal[$order] = ($proTotal[$order] ?? 0) + $pcs;
            }
        }
        $out = [];
        $index = [];
        $past = 0;
        $far = [];
        foreach ($raw as [$line, $v]) {
            $daily = [];
            $cumulative = 0.0;
            $rounded = 0;
            $values = array_filter($v['__daily'], fn ($q) => (is_int($q) || is_float($q)) && $q > 0);
            ksort($values);
            foreach ($values as $date => $qty) {
                $cumulative += $qty;
                $part = (int) round($cumulative) - $rounded;
                $rounded += $part;
                if ($part > 0) {
                    $daily[$date] = $part;
                }
            }
            $order = $this->orderNo($v['order_no'] ?? null);
            $code = strtoupper(trim((string) ExcelValue::str($v['machine'] ?? null)));
            // baris total / kosong (tanpa PRO, mesin & customer) dilewati
            if (! $daily || ($order === null && $code === '' && $this->blank($v['customer'] ?? null))) {
                continue;
            }
            $start = $v['work_time'] ?? null;
            $startDate = $start instanceof DateTimeInterface || ((is_int($start) || is_float($start)) && $start > 20000) ? ExcelValue::date($start) : null;
            foreach ($daily as $date => $qty) {
                if ($date < $firstDay) {
                    $past++;

                    continue;
                }
                if ($date > $lastDay) {
                    $far[$date] = true;

                    continue;
                }
                $key = $order !== null ? "$date|$order|$code" : null;
                if ($key !== null && isset($index[$key])) {
                    $out[$index[$key]][1]['daily_planned_qty'] += $qty;

                    continue;
                }
                $row = array_diff_key($v, ['__daily' => true, 'row_kind' => true]);
                $row['date'] = $date;
                $row['daily_planned_qty'] = $qty;
                $row['planned_qty'] = $order !== null && isset($proTotal[$order]) ? $proTotal[$order] : ($v['planned_qty'] ?? null);
                // kolom Start file PPIC = jam ke- (sejak awal antrian mesin), bukan tanggal; tanggal & jam mulai dari kolom Jam Kerja
                $hour = $v['start_at'] ?? null;
                $row['start_hour'] = (is_int($hour) || is_float($hour)) && $hour < 20000 ? $hour : null;
                $row['start_at'] = $startDate === $date ? $start : null;
                $row['finish_at'] = null;
                $row['work_time'] = $startDate !== null ? null : ($v['work_time'] ?? null);
                $out[] = [$line, $row];
                if ($key !== null) {
                    $index[$key] = count($out) - 1;
                }
            }
        }
        $warnings = [];
        if ($past) {
            $warnings[] = "$past qty planning hari sebelum ".Carbon::parse($firstDay)->format('d/m/Y').' (tanggal lalu) dilewati: schedule tanggal lalu tidak diubah lewat import.';
        }
        if ($far) {
            $warnings[] = 'Qty planning hari tanggal '.collect(array_keys($far))->sort()->map(fn ($d) => Carbon::parse($d)->format('d/m/Y'))->join(', ')
                .' dilewati: lebih dari '.self::MAX_DAYS_AHEAD.' hari ke depan.';
        }

        return [$out, $warnings, $past];
    }

    /**
     * @param  list<array{0: int, 1: array<string, mixed>}>  $raw
     * @return array{rows: list<array<string, mixed>>, errors: list<string>, warnings: list<string>, dates: list<string>}
     */
    private function normalize(array $raw, string $sheetName): array
    {
        $machines = Machine::get(['id', 'code', 'type', 'area_id'])->keyBy(fn ($m) => strtoupper($m->code));
        [$firstDay, $lastDay] = $this->dateWindow();
        $closedPros = ScheduleProStatus::pluck('status', 'order_no');
        $rows = [];
        $lines = [];
        $errors = [];
        $warnings = [];
        $past = 0;
        if (isset($raw[0][1]['__daily'])) {
            [$raw, $warnings, $past] = $this->expandDaily($raw, $firstDay, $lastDay);
        }
        foreach ($raw as [$line, $v]) {
            // baris tanpa tanggal, PRO, mesin, customer, kode material & spec dianggap baris kosong (mis. sisa rumus di bawah tabel)
            if (collect(['date', 'order_no', 'machine', 'customer', 'material_code', 'spec'])->every(fn ($k) => $this->blank($v[$k] ?? null))) {
                continue;
            }
            $date = ExcelValue::date($v['date']);
            // No. PRO & mesin boleh kosong (PPIC kadang belum mengisi), dilengkapi belakangan lewat Edit
            $orderRaw = ExcelValue::str($v['order_no'] ?? null);
            $orderBlank = $orderRaw === null || preg_match('/^[\s\-–—.]*$/u', $orderRaw);
            $order = $orderBlank ? null : $this->orderNo($v['order_no']);
            $code = strtoupper(trim((string) ExcelValue::str($v['machine'] ?? null)));
            $codeBlank = $code === '' || preg_match('/^[\s\-–—.]*$/u', $code);
            $at = "Baris $line";
            $rowErrors = [];
            if ($date === null || ! $this->inRange($date)) {
                $rowErrors[] = "$at: TANGGAL kosong / tidak valid.";
            } elseif ($date < $firstDay) {
                // tanggal lalu tidak boleh diimport: import mengganti seluruh schedule tanggal itu
                $rowErrors[] = "$at: TANGGAL ".Carbon::parse($date)->format('d/m/Y').' sudah lewat. Schedule hanya bisa diimport untuk hari ini dan ke depan; perubahan tanggal lalu lewat tombol Edit.';
            } elseif ($date > $lastDay) {
                $rowErrors[] = "$at: TANGGAL ".Carbon::parse($date)->format('d/m/Y').' lebih dari '.self::MAX_DAYS_AHEAD.' hari ke depan. Periksa tahun / bulannya.';
            }
            // Selain TANGGAL, isian yang tidak sesuai tidak menolak file: nilainya dikosongkan (atau dipotong) dengan peringatan,
            // lalu dilengkapi admin lewat Edit.
            $skipped = [];
            if (! $orderBlank && $order === null) {
                $skipped[] = 'NO PRO "'.mb_substr($orderRaw, 0, 20).'" bukan angka, dikosongkan';
            }
            $machine = $codeBlank ? null : ($machines[$code] ?? null);
            if (! $codeBlank && ! $machine) {
                $skipped[] = 'mesin "'.mb_substr($code, 0, 30).'" tidak ada di master mesin, dikosongkan';
            }
            $customer = Customer::normalizeName(ExcelValue::str($v['customer'] ?? null));
            if ($customer !== null && mb_strlen($customer) > self::CUSTOMER_MAX) {
                $customer = mb_substr($customer, 0, self::CUSTOMER_MAX);
                $skipped[] = 'CUSTOMER dipotong jadi '.self::CUSTOMER_MAX.' karakter';
            }
            $num = [];
            foreach (self::NUMBERS as $field => [$label, $max]) {
                $raw = $v[$field] ?? null;
                $num[$field] = $this->blank($raw) ? null : ExcelValue::num($raw);
                if (! $this->blank($raw) && (ExcelValue::isInvalidNumber($raw) || $num[$field] === null || $num[$field] < 0
                    || ! is_finite($num[$field]) || $num[$field] > $max)) {
                    $num[$field] = null;
                    $skipped[] = "$label \"".mb_substr((string) ExcelValue::str($raw), 0, 20).'" bukan angka yang valid, dikosongkan';
                }
            }
            // D: angka (22,2) atau ukuran pipa kotak (32/32)
            $diameter = ProductionSchedule::normalizeDiameter($v['diameter_mm'] ?? null);
            if ($diameter === false) {
                $diameter = null;
                $skipped[] = 'D "'.mb_substr((string) ExcelValue::str($v['diameter_mm'] ?? null), 0, 20).'" bukan angka / ukuran kotak (mis. 22,2 atau 32/32), dikosongkan';
            }
            $text = [];
            foreach (self::TEXTS as $field => [$label, $max]) {
                $text[$field] = $this->text($v[$field] ?? null);
                if ($text[$field] !== null && mb_strlen($text[$field]) > $max) {
                    $text[$field] = mb_substr($text[$field], 0, $max);
                    $skipped[] = "$label dipotong jadi $max karakter";
                }
            }
            $times = [];
            foreach (['start_at' => 'START', 'finish_at' => 'FINISH'] as $field => $label) {
                $raw = $v[$field] ?? null;
                $times[$field] = $date === null ? null : $this->dateTime($raw, $date);
                if (($times[$field] === null && ExcelValue::str($raw) !== null && $raw !== 0 && $raw !== 0.0)
                    || ($times[$field] !== null && ! $this->inRange($times[$field]))) {
                    $times[$field] = null;
                    $skipped[] = "$label bukan tanggal / jam yang valid, dikosongkan";
                }
            }
            ['start_at' => $start, 'finish_at' => $finish] = $times;
            if ($skipped && ! $rowErrors) {
                $warnings[] = "$at: ".implode('; ', $skipped).' (baris tetap disimpan, perbaiki lewat Edit).';
            }
            if ($start && $finish && $finish < $start) {
                // Finish berupa jam saja (tanpa tanggal) & lebih awal dari Start = lewat tengah malam
                $finish = $this->isTimeOnly($v['finish_at'] ?? null) ? Carbon::parse($finish)->addDay()->toDateTimeString() : $finish;
                if ($finish < $start) {
                    $warnings[] = "$at".($order ? " (PRO $order)" : '').': Finish lebih awal dari Start, tetap disimpan apa adanya.';
                }
            }
            if ($rowErrors) {
                array_push($errors, ...$rowErrors);

                continue;
            }
            // PRO yang sudah Selesai / Cancel tidak diubah lewat import: baris lamanya tetap, baris di file diabaikan
            if ($order !== null && isset($closedPros[$order])) {
                $warnings[] = "$at: PRO $order sudah ".ucfirst($closedPros[$order]).', baris ini diabaikan (schedule lamanya tidak diubah). Buka lagi status PRO bila memang perlu diubah.';

                continue;
            }
            $lines[] = $line;
            $rows[] = [
                'schedule_date' => $date,
                'machine_id' => $machine?->id,
                'area_id' => $machine?->area_id,
                'customer' => $customer,
                'order_no' => $order,
                'material_code' => $text['material_code'],
                'ps' => $text['ps'],
                'spec' => $text['spec'],
                'diameter_mm' => $diameter,
                'thickness_mm' => $num['thickness_mm'] !== null ? round($num['thickness_mm'], 2) : null,
                'length_mm' => $num['length_mm'] !== null ? round($num['length_mm'], 2) : null,
                'start_at' => $start,
                'finish_at' => $finish,
                'std_per_hour' => $num['std_per_hour'] !== null ? (int) round($num['std_per_hour']) : null,
                'material_lt' => $text['material_lt'],
                'planned_qty' => $num['planned_qty'] !== null ? (int) round($num['planned_qty']) : null,
                'daily_planned_qty' => $num['daily_planned_qty'] !== null ? (int) round($num['daily_planned_qty']) : null,
                'planned_kg' => $num['planned_kg'] !== null ? round($num['planned_kg'], 2) : null,
                'setup_time' => $num['setup_time'] !== null ? round($num['setup_time'], 2) : null,
                'work_time' => $num['work_time'] !== null ? round($num['work_time'], 2) : null,
                'remarks' => $text['remarks'],
                'total_hours' => $num['total_hours'] !== null ? round($num['total_hours'], 2) : null,
                'ppic_status' => $text['ppic_status'] !== null ? mb_strtoupper($text['ppic_status']) : null,
                'size_code' => $text['size_code'],
                'running_hours' => $num['running_hours'] !== null ? round($num['running_hours'], 2) : null,
                'start_hour' => $num['start_hour'] !== null ? round($num['start_hour'], 2) : null,
                'stop_hour' => $num['stop_hour'] !== null ? round($num['stop_hour'], 2) : null,
            ];
        }
        [$rows, $proErrors, $proWarnings] = $this->onePerMachine($rows, $lines, $machines);
        array_push($errors, ...$proErrors);
        array_push($warnings, ...$proWarnings);
        if (count($rows) > self::MAX_ROWS) {
            $errors[] = 'Maksimal '.self::MAX_ROWS.' baris per file. Pecah file per minggu.';
        }
        if (! $rows && ! $errors) {
            $errors[] = $past ? "Sheet $sheetName tidak berisi qty planning hari untuk hari ini dan ke depan (semua tanggalnya sudah lewat)."
                : "Sheet $sheetName tidak berisi baris schedule.";
        }
        // template per tanggal: peringatan satu baris Excel bisa berulang untuk tiap tanggalnya
        $warnings = array_values(array_unique($warnings));
        $noPro = collect($rows)->whereNull('order_no')->count();
        $noMachine = collect($rows)->whereNull('machine_id')->count();
        if ($noPro || $noMachine) {
            array_unshift($warnings, implode(' & ', array_filter([$noPro ? "$noPro baris belum ada No. PRO" : null, $noMachine ? "$noMachine baris belum ada mesin" : null]))
                .': tetap disimpan dan bisa dicari lewat customer / kode material. Lengkapi lewat tombol Edit bila sudah ada.');
        }
        $dates = collect($rows)->pluck('schedule_date')->unique()->sort()->values()->all();

        return ['rows' => $rows, 'errors' => array_slice($errors, 0, 100), 'warnings' => array_slice($warnings, 0, 50), 'dates' => $dates];
    }

    /**
     * 1 PRO hanya di 1 mesin per hari. PRO yang sama di beberapa mesin pada tanggal yang sama menolak file, kecuali
     * mesinnya boleh berbagi PRO (Machine::canShareOrder, mis. CUTC-522 & CUTC-525 atau 2 mesin Swaging);
     * baris dobel (PRO, mesin & tanggal sama) dipakai sekali saja (baris pertama) dengan peringatan.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<int>  $lines  nomor baris Excel tiap baris di $rows
     * @param  Collection<string, Machine>  $machines
     * @return array{0: list<array<string, mixed>>, 1: list<string>, 2: list<string>}
     */
    private function onePerMachine(array $rows, array $lines, Collection $machines): array
    {
        $codes = $machines->mapWithKeys(fn ($m) => [$m->id => $m->code]);
        $byId = $machines->keyBy('id');
        $groups = [];
        foreach ($rows as $k => $r) {
            if ($r['order_no'] !== null) {
                $groups[$r['schedule_date'].'|'.$r['order_no']][] = $k;
            }
        }
        $errors = [];
        $warnings = [];
        $drop = [];
        foreach ($groups as $keys) {
            if (count($keys) < 2) {
                continue;
            }
            $first = $rows[$keys[0]];
            $day = Carbon::parse($first['schedule_date'])->format('d/m/Y');
            $byMachine = collect($keys)->filter(fn ($k) => $rows[$k]['machine_id'] !== null)->groupBy(fn ($k) => $rows[$k]['machine_id']);
            if ($byMachine->count() > 1 && ! Machine::canShareOrder($byMachine->keys()->map(fn ($id) => $byId[$id]))) {
                $list = $byMachine->map(fn ($ks, $id) => $codes[$id].' (baris '.collect($ks)->map(fn ($k) => $lines[$k])->join(', ').')')->join(', ');
                $errors[] = "PRO {$first['order_no']} tanggal $day ada di {$byMachine->count()} mesin: $list. 1 PRO hanya boleh di 1 mesin per hari (".config('production.shared_pro_machines.note').'). Perbaiki di Excel, lalu import lagi.';

                continue;
            }
            // per mesin: pakai baris pertama yang sudah ada mesinnya, baris lain dianggap dobel
            $keeps = $byMachine->map(fn ($ks) => $ks->first());
            if ($keeps->isEmpty()) {
                $keeps = collect([$keys[0]]);
            }
            foreach ($keys as $k) {
                if (! $keeps->contains($k)) {
                    $keep = $rows[$k]['machine_id'] !== null ? $keeps[$rows[$k]['machine_id']] : $keeps->first();
                    $drop[$k] = true;
                    $machine = $rows[$keep]['machine_id'] ? ', mesin '.$codes[$rows[$keep]['machine_id']] : '';
                    $warnings[] = "Baris {$lines[$k]} dobel dengan baris {$lines[$keep]} (PRO {$first['order_no']}$machine, $day): dipakai sekali saja, baris {$lines[$k]} diabaikan.";
                }
            }
        }

        return [array_values(array_diff_key($rows, $drop)), $errors, $warnings];
    }

    /**
     * Simpan hasil parse. Schedule tanggal yang ada di file untuk jenis mesin yang ada di file diganti seluruhnya
     * (termasuk baris tambahan / editan manual tanggal itu).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{inserted: int, replaced: int}
     */
    public function import(array $rows, User $user, string $fileName): array
    {
        // pengaman terakhir (parse() sudah menolak): tidak pernah mengganti schedule tanggal lalu / di luar batas
        [$firstDay, $lastDay] = $this->dateWindow();
        $outside = collect($rows)->pluck('schedule_date')->first(fn ($d) => $d < $firstDay || $d > $lastDay);
        if ($outside !== null) {
            throw ValidationException::withMessages(['file' => 'Schedule tanggal '.Carbon::parse($outside)->format('d/m/Y').' tidak bisa diimport (hanya hari ini sampai '.self::MAX_DAYS_AHEAD.' hari ke depan).']);
        }
        $closed = ScheduleProStatus::pluck('order_no')->flip();
        $rows = array_values(array_filter($rows, fn ($r) => $r['order_no'] === null || ! $closed->has($r['order_no'])));

        return DB::transaction(function () use ($rows, $user, $fileName, $firstDay) {
            $dates = collect($rows)->pluck('schedule_date')->unique()->values();
            $customers = [];
            foreach (collect($rows)->pluck('customer')->filter()->unique() as $name) {
                $customers[$name] = Customer::firstOrCreate(['name' => $name])->id;
            }
            // yang diganti hanya schedule tanggal di file (hari ini ke depan), jenis mesin yang ada di file (file per proses, mis. SCHEDULE HAVEN,
            // tidak menghapus schedule Circle / Swaging), & bukan PRO Selesai / Cancel. Baris tanpa mesin ikut diganti bila file juga berisi baris tanpa mesin.
            $types = Machine::whereIn('id', collect($rows)->pluck('machine_id')->filter()->unique())->distinct()->pluck('type');
            $withoutMachine = collect($rows)->contains(fn ($r) => $r['machine_id'] === null);
            $replaced = ProductionSchedule::whereIn('schedule_date', $dates)->where('schedule_date', '>=', $firstDay)
                ->where(fn ($w) => $w->whereNull('order_no')->orWhereNotIn('order_no', ScheduleProStatus::select('order_no')))
                ->where(fn ($w) => $w->whereIn('machine_id', Machine::whereIn('type', $types)->select('id'))->when($withoutMachine, fn ($x) => $x->orWhereNull('machine_id')))
                ->delete();
            $now = now();
            foreach (array_chunk($rows, 500) as $chunk) {
                ProductionSchedule::insert(array_map(fn ($r) => collect($r)->except('customer')->merge([
                    'customer_id' => $r['customer'] ? $customers[$r['customer']] : null,
                    'source' => 'import', 'created_by' => $user->id, 'updated_by' => $user->id, 'created_at' => $now, 'updated_at' => $now,
                ])->all(), $chunk));
            }
            $span = $dates->sort()->map(fn ($d) => Carbon::parse($d)->format('d/m/Y'));
            ActivityLog::record('create', ['production_schedule', null, 'Import schedule '.$span->first().($span->count() > 1 ? ' – '.$span->last() : ''), $dates->sort()->first()],
                ActivityLog::summaryPairs(['File' => $fileName, 'Tanggal' => $span->join(', '), 'Baris baru' => count($rows), 'Baris lama diganti' => $replaced]), $user);

            return ['inserted' => count($rows), 'replaced' => $replaced];
        });
    }

    /**
     * Rincian qty planning hari satu PRO di mesin yang sama (semua tanggalnya), untuk baris schedule yang punya qty planning hari.
     * Hanya PRO yang berjalan lebih dari satu tanggal.
     *
     * @param  Collection<int, ProductionSchedule>  $schedules
     * @return array<int, list<array{date: string, qty: int}>> id schedule => [tanggal, qty] urut tanggal
     */
    public function dailyPlans(Collection $schedules): array
    {
        $rows = $schedules->filter(fn ($s) => $s->order_no !== null && $s->daily_planned_qty !== null);
        if ($rows->isEmpty()) {
            return [];
        }
        $plans = ProductionSchedule::whereIn('order_no', $rows->pluck('order_no')->unique()->values())->whereNotNull('daily_planned_qty')
            ->orderBy('schedule_date')->get(['order_no', 'machine_id', 'schedule_date', 'daily_planned_qty'])
            ->groupBy(fn ($s) => $s->order_no.'|'.$s->machine_id);

        return $rows->mapWithKeys(function ($s) use ($plans) {
            $days = $plans->get($s->order_no.'|'.$s->machine_id, collect());

            return [$s->id => $days->count() > 1
                ? $days->map(fn ($d) => ['date' => $d->schedule_date->toDateString(), 'qty' => (int) $d->daily_planned_qty])->values()->all()
                : []];
        })->filter()->all();
    }

    /**
     * Progres & status tiap baris schedule (status berlaku per No. PRO). Hasil OK diambil dari okRows(): laporan produksi hasil import
     * admin, atau Form Rekapan karu untuk tanggal + shift yang belum diimport.
     *  - actual_ok: hasil OK PRO itu di mesin itu pada tanggal schedule (semua shift);
     *  - pro_ok / pro_used / pro_plan / remaining: total hasil OK PRO, total terpakai (OK + Reject + NC), total planning PRO
     *    (PLANNING PCS sekali bila PRO punya QTY PLANNING HARI, selain itu jumlah PLANNING PCS semua baris), dan sisanya (planning − terpakai);
     *  - provisional_ok: bagian pro_ok yang masih dari Form Rekapan (sementara, menunggu import);
     *  - status: selesai / cancel bila ditutup supervisor, selain itu proses (sudah ada hasil OK / Reject / NC) atau open (belum dikerjakan);
     *  - closed: PRO selesai / cancel (tidak ditawarkan lagi di form karu).
     *
     * @param  Collection<int, ProductionSchedule>  $schedules
     * @return array<int, array{actual_ok: int, has_output: bool, pro_ok: int, pro_used: int, provisional_ok: int, pro_plan: int, remaining: ?int, status: string, closed: bool, status_note: ?string, status_by: ?string, status_at: ?string}>
     */
    public function progress(Collection $schedules): array
    {
        if ($schedules->isEmpty()) {
            return [];
        }
        $orders = $schedules->pluck('order_no')->filter()->unique()->values();
        $items = $this->okRows($orders)->get();
        $byDay = $items->groupBy(fn ($r) => $r->order_no.'|'.$r->machine_id.'|'.Carbon::parse($r->day)->toDateString())->map(fn ($g) => (int) $g->sum('ok'));
        $proOk = $items->groupBy('order_no')->map(fn ($g) => (int) $g->sum('ok'));
        $proUsed = $items->groupBy('order_no')->map(fn ($g) => (int) $g->sum('ok') + (int) $g->sum('waste'));
        $provisional = $items->where('source', 'rekapan')->groupBy('order_no')->map(fn ($g) => (int) $g->sum('ok'));
        // PRO yang punya QTY PLANNING HARI: PLANNING PCS = total PRO (bisa diulang tiap hari / mesin), jadi diambil sekali (MAX).
        // File lama tanpa kolom itu: PLANNING PCS = jatah per baris, dijumlah.
        $proPlan = ProductionSchedule::whereIn('order_no', $orders)->groupBy('order_no')
            ->selectRaw('order_no, CASE WHEN COUNT(daily_planned_qty) > 0 THEN MAX(planned_qty) ELSE SUM(planned_qty) END plan')->pluck('plan', 'order_no');
        $closed = ScheduleProStatus::with('user:id,name')->whereIn('order_no', $orders)->get()->keyBy('order_no');

        return $schedules->mapWithKeys(function ($s) use ($byDay, $proOk, $proUsed, $provisional, $proPlan, $closed) {
            // baris tanpa No. PRO: belum bisa dikaitkan ke hasil produksi, status open
            if ($s->order_no === null) {
                return [$s->id => ['actual_ok' => 0, 'has_output' => false, 'pro_ok' => 0, 'pro_used' => 0, 'provisional_ok' => 0, 'pro_plan' => (int) $s->planned_qty,
                    'remaining' => $s->planned_qty ? (int) $s->planned_qty : null, 'status' => 'open', 'closed' => false,
                    'status_note' => null, 'status_by' => null, 'status_at' => null]];
            }
            $plan = (int) ($proPlan[$s->order_no] ?? 0);
            $ok = (int) ($proOk[$s->order_no] ?? 0);
            $used = (int) ($proUsed[$s->order_no] ?? 0);
            $close = $closed[$s->order_no] ?? null;

            return [$s->id => [
                'actual_ok' => $byDay[$s->order_no.'|'.$s->machine_id.'|'.$s->schedule_date->toDateString()] ?? 0,
                'has_output' => isset($byDay[$s->order_no.'|'.$s->machine_id.'|'.$s->schedule_date->toDateString()]),
                'pro_ok' => $ok,
                'pro_used' => $used,
                'provisional_ok' => $provisional[$s->order_no] ?? 0,
                'pro_plan' => $plan,
                'remaining' => $plan > 0 ? max(0, $plan - $used) : null,
                'status' => $close?->status ?? ($used > 0 ? 'proses' : 'open'),
                'closed' => $close !== null,
                'status_note' => $close?->note,
                'status_by' => $close?->user?->name,
                'status_at' => $close?->updated_at?->format('d/m/Y H:i'),
            ]];
        })->all();
    }

    /**
     * Saring schedule per status PRO di database (sama dengan aturan progress()): selesai / cancel = ditutup supervisor,
     * proses = belum ditutup & sudah ada hasil OK di Form Rekapan, open = belum ditutup & belum ada hasil OK.
     *
     * @param  Builder<ProductionSchedule>  $query
     * @return Builder<ProductionSchedule>
     */
    public function whereStatus(Builder $query, string $status): Builder
    {
        $closed = fn (?string $only = null) => ScheduleProStatus::when($only, fn ($w) => $w->where('status', $only))->select('order_no');
        if (isset(ScheduleProStatus::CLOSED[$status])) {
            return $query->whereIn('production_schedules.order_no', $closed($status));
        }
        $running = DB::query()->fromSub($this->okRows(ProductionSchedule::query()->select('order_no')->distinct()->toBase()), 'ok_rows')->groupBy('order_no')->havingRaw('SUM(ok + waste) > 0')->select('order_no');

        if ($status === 'proses') {
            return $query->whereNotIn('production_schedules.order_no', $closed())->whereIn('production_schedules.order_no', $running);
        }

        // open: termasuk baris yang belum punya No. PRO (NULL tidak lolos NOT IN, jadi diperiksa terpisah)
        return $query->where(fn ($w) => $w->whereNull('production_schedules.order_no')
            ->orWhere(fn ($x) => $x->whereNotIn('production_schedules.order_no', $closed())->whereNotIn('production_schedules.order_no', $running)));
    }

    /**
     * Hasil OK serta Reject + NC (waste) per PRO, mesin & tanggal. Laporan produksi hasil import admin adalah angka resmi; import bisa terlambat (seminggu s.d. sebulan),
     * jadi tanggal + shift yang belum diimport memakai hasil OK Form Rekapan karu (source = rekapan). Begitu tanggal + shift itu diimport,
     * angka Rekapan-nya tidak dihitung lagi sehingga tidak ada hasil yang terhitung dua kali.
     *
     * @param  Collection<int, string>|QueryBuilder|null  $orders  batasi ke No. PRO ini (daftar atau subquery; null = semua)
     */
    private function okRows(Collection|QueryBuilder|null $orders = null): QueryBuilder
    {
        $import = DB::table('production_reports')->whereNull('deleted_at')->whereNotNull('order_no')
            ->when($orders, fn ($w) => $w->whereIn('order_no', $orders))
            ->groupBy('order_no', 'machine_id', 'production_date')
            ->selectRaw("order_no, machine_id, production_date as day, SUM(ok_qty) as ok, SUM(COALESCE(reject_qty, 0) + COALESCE(nc_qty, 0)) as waste, 'import' as source");
        $rekapan = DB::table('production_form_items as i')->join('production_forms as f', 'f.id', '=', 'i.production_form_id')
            ->whereNull('f.deleted_at')->whereNotNull('i.order_no')
            ->when($orders, fn ($w) => $w->whereIn('i.order_no', $orders))
            ->whereNotExists(fn ($w) => $w->from('production_reports as r')->whereColumn('r.production_date', 'f.form_date')
                ->whereColumn('r.shift', 'f.shift')->whereNull('r.deleted_at'))
            ->groupBy('i.order_no', 'i.machine_id', 'f.form_date')
            ->selectRaw("i.order_no, i.machine_id, f.form_date as day, SUM(i.ok_qty) as ok, SUM(COALESCE(i.second_grade_qty, 0) + COALESCE(i.nc_qty, 0)) as waste, 'rekapan' as source");

        return $import->unionAll($rekapan);
    }

    /**
     * Supervisor menutup PRO (selesai / cancel) atau membukanya lagi (open). Tercatat di log aktivitas.
     */
    public function setStatus(string $orderNo, string $status, ?string $note, User $user): void
    {
        $old = ScheduleProStatus::where('order_no', $orderNo)->first();
        if ($status === 'open') {
            $old?->delete();
        } else {
            ScheduleProStatus::updateOrCreate(['order_no' => $orderNo], ['status' => $status, 'note' => $note, 'user_id' => $user->id]);
        }
        $label = fn (?string $s) => ScheduleProStatus::CLOSED[$s] ?? 'Open / Proses';
        ActivityLog::record('update', ['production_schedule', null, 'Status PRO '.$orderNo, null],
            ['old' => ['status' => $label($old?->status)], 'new' => ['status' => $label($status === 'open' ? null : $status), 'note' => $note]], $user);
    }

    /**
     * Cari PRO di schedule untuk form karu (No. PRO atau nama customer) di semua tanggal schedule.
     * Tanpa kata kunci: PRO sekitar tanggal form (3 hari sebelum s.d. 1 hari sesudah).
     * $withClosed false (Rekapan, Daily): PRO yang ditutup supervisor (selesai / cancel) tidak ditawarkan; true (Packing, Repair): semua PRO.
     * Urutan: PRO yang sedang proses di atas, lalu tanggal schedule terdekat dengan tanggal form.
     * fill_qty = qty planning untuk form: QTY PLANNING HARI bila diisi PPIC; bila kosong, sisa planning PRO bila sudah ada hasil
     * di shift / hari sebelumnya, selain itu PLANNING PCS.
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $q, string $date, bool $withClosed = false, int $limit = 30): array
    {
        $q = trim($q);
        $day = Carbon::parse($date);
        $rows = ProductionSchedule::with(['machine:id,code,type', 'customer:id,name', 'area:id,name'])
            ->when($q === '', fn ($w) => $w->whereBetween('schedule_date', [$day->copy()->subDays(3)->toDateString(), $day->copy()->addDay()->toDateString()]))
            // baris tanpa No. PRO tetap ditawarkan (NULL tidak lolos NOT IN)
            ->when(! $withClosed, fn ($w) => $w->where(fn ($x) => $x->whereNull('order_no')->orWhereNotIn('order_no', ScheduleProStatus::select('order_no'))))
            ->when($q !== '', fn ($w) => $this->whereMatches($w, $q))
            ->orderByDesc('schedule_date')->orderBy('start_at')->limit(300)->get();
        $progress = $this->progress($rows);

        return $rows->map(fn ($s) => [
            'id' => $s->id,
            'date' => $s->schedule_date->toDateString(),
            'machine_id' => $s->machine_id,
            'machine' => $s->machine?->code,
            'area' => $s->area?->name,
            'process' => ProductionSchedule::processName($s->machine?->type),
            'order_no' => $s->order_no,
            'customer' => $s->customer?->name,
            'material_code' => $s->material_code,
            'spec' => $s->spec,
            'dimension' => $s->dimensionText(),
            'diameter_mm' => $s->diameter_mm,
            'thickness_mm' => $s->thickness_mm,
            'length_mm' => $s->length_mm,
            'start' => $s->start_at?->format('H:i'),
            'finish' => $s->finish_at?->format('d/m H:i'),
            'planned_qty' => $s->planned_qty,
            'daily_planned_qty' => $s->daily_planned_qty,
            'fill_qty' => $s->daily_planned_qty ?? ($progress[$s->id]['pro_used'] > 0 && $progress[$s->id]['remaining'] !== null ? $progress[$s->id]['remaining'] : $s->planned_qty),
            'std_per_hour' => $s->std_per_hour,
        ] + $progress[$s->id])
            ->sortBy(fn ($r) => [$r['status'] === 'proses' ? 0 : 1, abs($day->diffInDays(Carbon::parse($r['date']), false)), $r['date'], $r['start'] ?? '99'])
            ->take($limit)->values()
            ->pipe(function ($found) {
                $last = $this->lastEntries($found->pluck('order_no')->filter()->unique()->values());

                return $found->map(fn ($r) => $r + ['last' => $r['order_no'] ? ($last[$r['order_no']] ?? null) : null]);
            })->all();
    }

    /**
     * Cari teks (semua kata harus cocok) di No. PRO, customer, kode material, spec, PS, bahan LT, atau kode mesin.
     *
     * @param  Builder<ProductionSchedule>  $query
     * @return Builder<ProductionSchedule>
     */
    public function whereMatches(Builder $query, string $q): Builder
    {
        foreach (preg_split('/\s+/', trim($q), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $word).'%';
            $query->where(fn ($x) => $x->where('production_schedules.order_no', 'like', $like)
                ->orWhere('production_schedules.material_code', 'like', $like)
                ->orWhere('production_schedules.spec', 'like', $like)
                ->orWhere('production_schedules.ps', 'like', $like)
                ->orWhere('production_schedules.material_lt', 'like', $like)
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like))
                ->orWhereHas('machine', fn ($m) => $m->where('code', 'like', $like)));
        }

        return $query;
    }

    /**
     * Total hasil OK pada baris schedule ini: PRO yang sama, di mesin & tanggal schedule-nya (sumber okRows()).
     *
     * @param  Builder<ProductionSchedule>  $schedules
     */
    public function actualOk(Builder $schedules): int
    {
        $keys = (clone $schedules)->toBase()->distinct()->get(['order_no', 'machine_id', 'schedule_date'])
            ->map(fn ($s) => $s->order_no.'|'.$s->machine_id.'|'.Carbon::parse($s->schedule_date)->toDateString())->flip();
        if ($keys->isEmpty()) {
            return 0;
        }

        return (int) $this->okRows((clone $schedules)->toBase()->select('order_no')->distinct())->get()
            ->filter(fn ($r) => $keys->has($r->order_no.'|'.$r->machine_id.'|'.Carbon::parse($r->day)->toDateString()))->sum('ok');
    }

    /**
     * Isian hasil OK terakhir tiap PRO (tanggal + shift paling akhir) supaya karu berikutnya tahu siapa yang mengisi sebelumnya,
     * mis. "Kurniawan · 1 Des shift 2 · 2.000 pcs". Sumbernya sama dengan okRows(): import admin, atau Form Rekapan bila belum diimport.
     *
     * @param  Collection<int, string>  $orders
     * @return array<string, array{by: string, date: string, shift: int, ok: int, source: string}>
     */
    private function lastEntries(Collection $orders): array
    {
        $import = DB::table('production_reports')->whereNull('deleted_at')->whereIn('order_no', $orders)
            ->groupBy('order_no', 'production_date', 'shift')
            ->selectRaw("order_no, production_date as day, shift, SUM(ok_qty) as ok, 'Import admin' as by_name, 'import' as source")->get();
        $rekapan = DB::table('production_form_items as i')->join('production_forms as f', 'f.id', '=', 'i.production_form_id')
            ->join('users as u', 'u.id', '=', 'f.user_id')
            ->whereNull('f.deleted_at')->whereIn('i.order_no', $orders)
            ->whereNotExists(fn ($w) => $w->from('production_reports as r')->whereColumn('r.production_date', 'f.form_date')
                ->whereColumn('r.shift', 'f.shift')->whereNull('r.deleted_at'))
            ->groupBy('i.order_no', 'f.form_date', 'f.shift', 'u.name')
            ->selectRaw("i.order_no, f.form_date as day, f.shift, SUM(i.ok_qty) as ok, u.name as by_name, 'rekapan' as source")->get();

        return $import->concat($rekapan)
            ->sortByDesc(fn ($r) => Carbon::parse($r->day)->toDateString().'|'.$r->shift)
            ->unique('order_no')
            ->mapWithKeys(fn ($r) => [$r->order_no => ['by' => $r->by_name, 'date' => Carbon::parse($r->day)->toDateString(), 'shift' => (int) $r->shift, 'ok' => (int) $r->ok, 'source' => $r->source]])
            ->all();
    }

    private function orderNo(mixed $v): ?string
    {
        $s = ExcelValue::str($v);
        if ($s !== null && preg_match('/^\d+\.0+$/', $s)) {
            $s = strtok($s, '.');
        }

        return $s !== null && preg_match('/^\d{1,20}$/', $s) ? $s : null;
    }

    private function blank(mixed $v): bool
    {
        return $v === null || (is_string($v) && in_array(trim($v), ['', '-'], true));
    }

    /** Teks bebas; "0" / "#N/A" / rumus dianggap kosong. */
    private function text(mixed $v): ?string
    {
        $s = ExcelValue::str($v);
        $s = $s === null ? null : trim(strip_tags($s));

        return $s === null || $s === '' || $s === '0' ? null : $s;
    }

    /**
     * Rentang tanggal schedule yang boleh diimport / ditambah: hari ini (WIB) sampai MAX_DAYS_AHEAD hari ke depan.
     *
     * @return array{0: string, 1: string}
     */
    public function dateWindow(): array
    {
        return [now()->toDateString(), now()->addDays(self::MAX_DAYS_AHEAD)->toDateString()];
    }

    /** Baris schedule tanggal lalu: tidak bisa dihapus / diganti import, Edit hanya mengisi kolom yang masih kosong. */
    public function isPast(ProductionSchedule $schedule): bool
    {
        return $schedule->schedule_date->toDateString() < now()->toDateString();
    }

    /**
     * Baris schedule sudah punya hasil produksi (laporan import atau Form Rekapan karu) untuk PRO, mesin & tanggal yang sama.
     * Baris tanggal lalu tanpa hasil (mis. salah input PPIC) masih boleh dihapus.
     */
    public function hasOutput(ProductionSchedule $schedule): bool
    {
        if ($schedule->order_no === null) {
            return false;
        }
        $day = $schedule->schedule_date->toDateString();

        return DB::table('production_reports')->whereNull('deleted_at')->where('order_no', $schedule->order_no)
            ->where('machine_id', $schedule->machine_id)->where('production_date', $day)->exists()
            || DB::table('production_form_items as i')->join('production_forms as f', 'f.id', '=', 'i.production_form_id')
                ->whereNull('f.deleted_at')->where('i.order_no', $schedule->order_no)
                ->where('i.machine_id', $schedule->machine_id)->where('f.form_date', $day)->exists();
    }

    /** Alasan baris tidak bisa diedit / dihapus sama sekali (PRO sudah Selesai / Cancel), atau null. */
    public function lockReason(ProductionSchedule $schedule): ?string
    {
        $status = $schedule->order_no ? ScheduleProStatus::where('order_no', $schedule->order_no)->value('status') : null;

        return $status ? 'PRO '.$schedule->order_no.' sudah '.ucfirst($status).', schedule-nya tidak bisa diubah / dihapus. Buka lagi status PRO bila memang perlu.' : null;
    }

    /** Tanggal / jam schedule masuk akal (tahun 2000-2099); menolak mis. jam tanpa tanggal di kolom TANGGAL (tahun 1899). */
    private function inRange(string $date): bool
    {
        return $date >= '2000-01-01' && $date < '2100-01-01';
    }

    /** Sel berisi jam saja (tanpa tanggal): pecahan hari Excel, tanggal 1899, atau teks "07:30". */
    private function isTimeOnly(mixed $v): bool
    {
        return match (true) {
            $v instanceof DateTimeInterface => $v->format('Y') < 2000,
            is_int($v) || is_float($v) => $v >= 0 && $v < 1.0001,
            default => is_string($v) && preg_match('/^\d{1,2}[:.]\d{2}/', trim($v)) === 1,
        };
    }

    /** Start / Finish: tanggal + jam Excel; jam saja ditempel ke tanggal schedule. */
    private function dateTime(mixed $v, ?string $date): ?string
    {
        if ($v instanceof DateTimeInterface) {
            return $v->format('Y') < 2000 && $date ? $date.' '.$v->format('H:i:s') : $v->format('Y-m-d H:i:s');
        }
        if (is_int($v) || is_float($v)) {
            if ($v > 20000 && $v < 80000) {
                $sec = (int) round(($v - floor($v)) * 86400);

                return (new DateTimeImmutable('1899-12-30'))->modify('+'.(int) floor($v).' days')->modify("+$sec seconds")->format('Y-m-d H:i:s');
            }

            return $date && ($t = ExcelValue::time($v)) ? "$date $t" : null;
        }
        $s = ExcelValue::str($v);
        if ($s === null) {
            return null;
        }
        foreach (['d/m/Y H:i', 'd/m/Y H:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $f) {
            $d = DateTimeImmutable::createFromFormat('!'.$f, $s);
            if ($d && $d->format($f) === $s) {
                return $d->format('Y-m-d H:i:s');
            }
        }

        return $date && ($t = ExcelValue::time($s)) ? "$date $t" : null;
    }
}
