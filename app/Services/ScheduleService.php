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
 * Schedule produksi: baca file Excel schedule (sheet DATA template PPIC), simpan per tanggal, hitung progres PRO dari Form Rekapan,
 * dan cari PRO untuk diisi otomatis di form karu.
 */
class ScheduleService
{
    private const HEADER_SCAN_ROWS = 15;

    /** Berhenti membaca sheet setelah sekian baris kosong berturut-turut (sisa format / rumus di bawah tabel). */
    private const BLANK_RUN_STOP = 500;

    /**
     * Kolom template schedule (header dinormalisasi ExcelValue::header), sheet DATA kolom B–U template PPIC terbaru
     * ("tamplate schedule sesuai pro"): … L, PLANNING PCS, PLANNING KG, Bahan LT, SET UP, JAM KERJA, REMARKS, TOTAL JAM, PCS / JAM.
     * Nama lama (PLANNING, STD PC/JAM, Start, Finish) tetap dibaca untuk file template lama. Kolom aktual (TOTAL STD, OK, NC, JK, ...) diabaikan.
     */
    private const COLUMNS = [
        'date' => ['tanggal'],
        'customer' => ['customer'],
        'machine' => ['work center', 'mesin', 'kode mesin'],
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
        'material_lt' => ['bahan lt'],
        'planned_qty' => ['planning pcs', 'planning'],
        'planned_kg' => ['planning kg'],
        'setup_time' => ['set up', 'setup'],
        'work_time' => ['jam kerja'],
        'remarks' => ['remarks', 'remark'],
        'total_hours' => ['total jam'],
    ];

    private const REQUIRED = ['date', 'machine', 'order_no'];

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
        'planned_kg' => ['PLANNING KG', 9999999999],
        'setup_time' => ['SET UP', 99999999],
        'work_time' => ['JAM KERJA', 99999999],
        'total_hours' => ['TOTAL JAM', 99999999],
    ];

    /** Panjang maksimal teks per kolom (sama dengan input manual). */
    private const TEXTS = ['material_code' => ['KODE MATERIAL', 60], 'ps' => ['PS', 30], 'spec' => ['SPEC', 60], 'material_lt' => ['BAHAN LT', 60], 'remarks' => ['REMARKS', 191]];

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
                if ($found !== null && ($sheet === null || strtoupper($s->getName()) === 'DATA')) {
                    $sheet = $found;
                }
            }
        } catch (OpenSpoutException) {
            return ['rows' => [], 'errors' => ['File tidak bisa dibaca sebagai Excel. Simpan ulang file dari Excel sebagai .xlsx / .xlsm lalu import lagi.'], 'warnings' => [], 'dates' => []];
        } finally {
            $reader->close();
        }

        if ($sheet === null) {
            return ['rows' => [], 'errors' => ['Kolom TANGGAL, WORK CENTER dan NO PRO tidak ditemukan. Pakai file schedule dengan sheet DATA seperti template.'], 'warnings' => [], 'dates' => []];
        }

        return $this->normalize($sheet['rows'], $sheet['name']);
    }

    /**
     * Baris mentah satu sheet beserta nomor barisnya, mulai setelah header; null bila sheet bukan sheet schedule.
     *
     * @return array{name: string, rows: list<array{0: int, 1: array<string, mixed>}>}|null
     */
    private function readSheet(object $sheet): ?array
    {
        $map = null;
        $rows = [];
        $n = 0;
        $blankRun = 0;
        foreach ($sheet->getRowIterator() as $row) {
            $n++;
            $cells = $row->toArray();
            if ($map === null) {
                if ($n > self::HEADER_SCAN_ROWS) {
                    return null;
                }
                $map = $this->headerMap($cells);

                continue;
            }
            $values = [];
            foreach ($map as $field => $index) {
                $values[$field] = $cells[$index] ?? null;
            }
            // baris kosong tidak disimpan; template berformat sampai ±1 juta baris, jadi berhenti setelah banyak baris kosong berturut-turut
            if (collect($values)->every(fn ($v) => $v === null || $v === '')) {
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

        return $map === null ? null : ['name' => $sheet->getName(), 'rows' => $rows];
    }

    /**
     * Posisi kolom schedule di baris header; null bila baris ini bukan header (TANGGAL, WORK CENTER & NO PRO wajib ada).
     *
     * @param  array<int, mixed>  $cells
     * @return array<string, int>|null
     */
    private function headerMap(array $cells): ?array
    {
        $map = [];
        foreach ($cells as $i => $cell) {
            if (! is_string($cell)) {
                continue;
            }
            $h = ExcelValue::header($cell);
            foreach (self::COLUMNS as $field => $names) {
                if (! isset($map[$field]) && in_array($h, $names, true)) {
                    $map[$field] = $i;
                }
            }
        }

        return array_diff(self::REQUIRED, array_keys($map)) ? null : $map;
    }

    /**
     * @param  list<array{0: int, 1: array<string, mixed>}>  $raw
     * @return array{rows: list<array<string, mixed>>, errors: list<string>, warnings: list<string>, dates: list<string>}
     */
    private function normalize(array $raw, string $sheetName): array
    {
        $machines = Machine::get(['id', 'code', 'area_id'])->keyBy(fn ($m) => strtoupper($m->code));
        [$firstDay, $lastDay] = $this->dateWindow();
        $closedPros = ScheduleProStatus::pluck('status', 'order_no');
        $rows = [];
        $errors = [];
        $warnings = [];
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
                'planned_kg' => $num['planned_kg'] !== null ? round($num['planned_kg'], 2) : null,
                'setup_time' => $num['setup_time'] !== null ? round($num['setup_time'], 2) : null,
                'work_time' => $num['work_time'] !== null ? round($num['work_time'], 2) : null,
                'remarks' => $text['remarks'],
                'total_hours' => $num['total_hours'] !== null ? round($num['total_hours'], 2) : null,
            ];
        }
        if (count($rows) > self::MAX_ROWS) {
            $errors[] = 'Maksimal '.self::MAX_ROWS.' baris per file. Pecah file per minggu.';
        }
        if (! $rows && ! $errors) {
            $errors[] = "Sheet $sheetName tidak berisi baris schedule.";
        }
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
     * Simpan hasil parse. Schedule tanggal yang ada di file diganti seluruhnya (termasuk baris tambahan / editan manual tanggal itu).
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
            // yang diganti hanya schedule tanggal di file (hari ini ke depan) & bukan PRO Selesai / Cancel
            $replaced = ProductionSchedule::whereIn('schedule_date', $dates)->where('schedule_date', '>=', $firstDay)
                ->where(fn ($w) => $w->whereNull('order_no')->orWhereNotIn('order_no', ScheduleProStatus::select('order_no')))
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
     * Progres & status tiap baris schedule (status berlaku per No. PRO). Hasil OK diambil dari okRows(): laporan produksi hasil import
     * admin, atau Form Rekapan karu untuk tanggal + shift yang belum diimport.
     *  - actual_ok: hasil OK PRO itu di mesin itu pada tanggal schedule (semua shift);
     *  - pro_ok / pro_plan / remaining: total hasil OK PRO, total planning PRO di semua schedule, dan sisanya;
     *  - provisional_ok: bagian pro_ok yang masih dari Form Rekapan (sementara, menunggu import);
     *  - status: selesai / cancel bila ditutup supervisor, selain itu proses (sudah ada hasil OK) atau open (belum dikerjakan);
     *  - closed: PRO selesai / cancel (tidak ditawarkan lagi di form karu).
     *
     * @param  Collection<int, ProductionSchedule>  $schedules
     * @return array<int, array{actual_ok: int, pro_ok: int, provisional_ok: int, pro_plan: int, remaining: ?int, status: string, closed: bool, status_note: ?string, status_by: ?string, status_at: ?string}>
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
        $provisional = $items->where('source', 'rekapan')->groupBy('order_no')->map(fn ($g) => (int) $g->sum('ok'));
        $proPlan = ProductionSchedule::whereIn('order_no', $orders)->groupBy('order_no')->selectRaw('order_no, SUM(planned_qty) plan')->pluck('plan', 'order_no');
        $closed = ScheduleProStatus::with('user:id,name')->whereIn('order_no', $orders)->get()->keyBy('order_no');

        return $schedules->mapWithKeys(function ($s) use ($byDay, $proOk, $provisional, $proPlan, $closed) {
            // baris tanpa No. PRO: belum bisa dikaitkan ke hasil produksi, status open
            if ($s->order_no === null) {
                return [$s->id => ['actual_ok' => 0, 'pro_ok' => 0, 'provisional_ok' => 0, 'pro_plan' => (int) $s->planned_qty,
                    'remaining' => $s->planned_qty ? (int) $s->planned_qty : null, 'status' => 'open', 'closed' => false,
                    'status_note' => null, 'status_by' => null, 'status_at' => null]];
            }
            $plan = (int) ($proPlan[$s->order_no] ?? 0);
            $ok = (int) ($proOk[$s->order_no] ?? 0);
            $close = $closed[$s->order_no] ?? null;

            return [$s->id => [
                'actual_ok' => $byDay[$s->order_no.'|'.$s->machine_id.'|'.$s->schedule_date->toDateString()] ?? 0,
                'pro_ok' => $ok,
                'provisional_ok' => $provisional[$s->order_no] ?? 0,
                'pro_plan' => $plan,
                'remaining' => $plan > 0 ? max(0, $plan - $ok) : null,
                'status' => $close?->status ?? ($ok > 0 ? 'proses' : 'open'),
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
        $running = DB::query()->fromSub($this->okRows(ProductionSchedule::query()->select('order_no')->distinct()->toBase()), 'ok_rows')->groupBy('order_no')->havingRaw('SUM(ok) > 0')->select('order_no');

        if ($status === 'proses') {
            return $query->whereNotIn('production_schedules.order_no', $closed())->whereIn('production_schedules.order_no', $running);
        }

        // open: termasuk baris yang belum punya No. PRO (NULL tidak lolos NOT IN, jadi diperiksa terpisah)
        return $query->where(fn ($w) => $w->whereNull('production_schedules.order_no')
            ->orWhere(fn ($x) => $x->whereNotIn('production_schedules.order_no', $closed())->whereNotIn('production_schedules.order_no', $running)));
    }

    /**
     * Hasil OK per PRO, mesin & tanggal. Laporan produksi hasil import admin adalah angka resmi; import bisa terlambat (seminggu s.d. sebulan),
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
            ->selectRaw("order_no, machine_id, production_date as day, SUM(ok_qty) as ok, 'import' as source");
        $rekapan = DB::table('production_form_items as i')->join('production_forms as f', 'f.id', '=', 'i.production_form_id')
            ->whereNull('f.deleted_at')->whereNotNull('i.order_no')
            ->when($orders, fn ($w) => $w->whereIn('i.order_no', $orders))
            ->whereNotExists(fn ($w) => $w->from('production_reports as r')->whereColumn('r.production_date', 'f.form_date')
                ->whereColumn('r.shift', 'f.shift')->whereNull('r.deleted_at'))
            ->groupBy('i.order_no', 'i.machine_id', 'f.form_date')
            ->selectRaw("i.order_no, i.machine_id, f.form_date as day, SUM(i.ok_qty) as ok, 'rekapan' as source");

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
     * fill_qty = qty planning untuk form: sisa planning PRO bila sudah ada hasil di shift / hari sebelumnya.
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
            'fill_qty' => $progress[$s->id]['pro_ok'] > 0 && $progress[$s->id]['remaining'] !== null ? $progress[$s->id]['remaining'] : $s->planned_qty,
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
