<?php

namespace App\Services;

use App\Models\Attachment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Monitoring Karu (layout "Monitoring Daily"): murni dari Form Rekapan yang diisi Kepala Regu.
 *
 * Sumber data:
 *  - production_forms (form_date, shift) + production_form_items (mesin, start jam & qty planning, waktu kerja,
 *    std output, OK / Reject (= NG) / NC) — Form Rekapan
 *  - production_form_problems (kind setup|bongkar|dt, menit) — 1 baris = 1 kejadian (FREQ); Bongkar masuk kelompok Set Up
 *  - production_schedules (jadwal PPIC): qty planning hari PRO yang belum punya planning di Form Rekapan, supaya
 *    planning tetap tampil walau karu belum mulai input (hanya tampilan semua shift; jadwal tidak dibagi per shift)
 *
 * Cutting time = waktu kerja − (Downtime + Set Up + Bongkar), dihitung per PRO (bukan isian cutting time karu).
 *  - machines (type = grup mesin dari awalan kode, area, target_efficiency, daily_target_pcs)
 *
 * Filter: grup mesin (boleh lebih dari satu), area mesin, tanggal & shift.
 *
 * Rumus ada di fungsi statis di bawah supaya mudah dicek / diuji.
 */
class MonitoringDailyService
{
    /**
     * groups[] (atau group lama, satu nilai) = grup mesin yang dipilih; area_id = area mesin.
     *
     * @param  array<string, mixed>  $in
     * @return array{groups: list<string>, area_id: ?int, date: string, shift: ?int}
     */
    public function filters(array $in): array
    {
        $valid = $this->groups()->all();
        $asked = $in['groups'] ?? ($in['group'] ?? []);
        $asked = is_array($asked) ? $asked : explode(',', (string) $asked);
        $date = rescue(fn () => ! empty($in['date']) ? Carbon::parse($in['date']) : null, null, false) ?? now();
        $area = (int) ($in['area_id'] ?? 0);

        return [
            'groups' => array_values(array_intersect($valid, array_map('strval', $asked))),
            'area_id' => $area > 0 && DB::table('areas')->where('id', $area)->exists() ? $area : null,
            'date' => $date->toDateString(),
            'shift' => in_array((int) ($in['shift'] ?? 0), [1, 2, 3], true) ? (int) $in['shift'] : null,
        ];
    }

    /** Pilihan Area untuk filter. */
    public function areas(): Collection
    {
        return DB::table('areas')->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Judul grup terpilih dengan nama proses, mis. ["CUTP", "CUTL"] → "Haven & Laser"; kosong = "Semua mesin".
     *
     * @param  list<string>  $groups
     */
    public static function groupLabel(array $groups): string
    {
        if (! $groups) {
            return 'Semua mesin';
        }
        $names = collect($groups)->map(function (string $type) {
            foreach (config('production.processes') as $name => $types) {
                if (in_array($type, $types, true)) {
                    return $name;
                }
            }

            return $type;
        })->unique()->sortBy(function (string $name) {
            $position = array_search($name, array_keys(config('production.processes')), true);

            return $position === false ? PHP_INT_MAX : $position;
        })->values();

        return $names->count() > 1 ? $names->slice(0, -1)->join(', ').' & '.$names->last() : $names->first();
    }

    /** Grup mesin = awalan kode mesin (CUTP, CUTC, CUTL, ...). */
    public function groups(): Collection
    {
        return DB::table('machines')->whereNotNull('type')->distinct()->orderBy('type')->pluck('type');
    }

    /**
     * @param  array{groups: list<string>, area_id: ?int, date: string, shift: ?int}  $f
     * @return array<string, mixed>
     */
    /** @param  bool  $withKaru  false untuk karu: nama karu pengisi tidak dikirim (karu tidak melihat nama karu lain) */
    public function data(array $f, bool $withKaru = true): array
    {
        $date = Carbon::parse($f['date']);
        $monthStart = $date->copy()->startOfMonth();
        $monthEnd = $date->copy()->endOfMonth();
        $prevDate = $date->copy()->subDay();
        $from = $prevDate->lt($monthStart) ? $prevDate : $monthStart;

        $items = $this->items($from->toDateString(), $monthEnd->toDateString(), $f);
        $problems = $this->problems($from->toDateString(), $monthEnd->toDateString(), $f);
        $planning = $this->planning($from->toDateString(), $monthEnd->toDateString(), $f);
        $day = $date->toDateString();
        $prev = $prevDate->toDateString();
        $machines = $this->machineRows($items->where('date', $day), $problems->where('date', $day), $planning->where('date', $day),
            $this->customersByPro($items->where('date', $day)->pluck('order_no')->filter()->unique()->values()));
        if (! $withKaru) {
            $machines = array_map(fn (array $m) => [
                'pros' => array_map(fn (array $p) => array_diff_key($p, ['karus' => true]), $m['pros']),
                'ng_pros' => array_map(fn (array $p) => array_diff_key($p, ['karus' => true]), $m['ng_pros']),
            ] + $m, $machines);
        }

        $kpi = $this->kpi($items->where('date', $day), $planning->where('date', $day));
        $kpiPrev = $this->kpi($items->where('date', $prev), $planning->where('date', $prev));
        $month = $this->monthDays($monthStart, $monthEnd, $items, $problems, $planning);

        return [
            'filters' => $f,
            'group_label' => self::groupLabel($f['groups']),
            'area_label' => $f['area_id'] ? DB::table('areas')->where('id', $f['area_id'])->value('name') : null,
            'kpi' => $kpi,
            'kpi_prev' => $kpiPrev,
            'kpi_change' => [
                'total_pc' => self::change($kpi['total_pc'], $kpiPrev['total_pc']),
                'cutting_pct' => self::change($kpi['cutting_pct'], $kpiPrev['cutting_pct']),
                'pcs_per_hour' => self::change($kpi['pcs_per_hour'], $kpiPrev['pcs_per_hour']),
            ],
            'month' => [
                'label' => $date->copy()->locale('id')->translatedFormat('F Y'),
                'days' => $month,
                'total_pcs' => array_sum(array_column($month, 'pcs')),
            ],
            'machines' => $machines,
            'ng_top' => $this->ngTop($machines),
            'generated_at' => now()->toDateTimeString(),
        ];
    }

    // ---------------------------------------------------------------- rumus

    /** TOTAL PC satu baris form = OK + Reject (kolom second_grade_qty) + NG. */
    public static function totalPcs(?int $ok, ?int $secondGrade, ?int $ng): int
    {
        return (int) $ok + (int) $secondGrade + (int) $ng;
    }

    /** Cutting time (menit) = waktu kerja − (Downtime + Set Up + Bongkar), minimal 0. */
    public static function cuttingMinutes(int $workingMinutes, int $lossMinutes): int
    {
        return max(0, $workingMinutes - $lossMinutes);
    }

    /** Std pcs = Std Output (pcs/jam) × cutting time (jam). Null jika std output / cutting time kosong. */
    public static function stdPcs(?float $stdOutput, ?int $cuttingMinutes): ?float
    {
        return $stdOutput > 0 && $cuttingMinutes > 0 ? $stdOutput * $cuttingMinutes / 60 : null;
    }

    /** EFFICIENCY / Act÷Std (%) = total pcs ÷ std pcs × 100 (hanya baris yang punya std output). */
    public static function efficiency(float $pcsWithStd, float $stdPcs): ?float
    {
        return $stdPcs > 0 ? round($pcsWithStd / $stdPcs * 100, 1) : null;
    }

    /** PRODUCTIVITY (%) = total pcs ÷ qty planning (Form Rekapan, atau jadwal PPIC bila karu belum mengisi) × 100. */
    public static function productivity(float $pcs, float $plannedQty): ?float
    {
        return $plannedQty > 0 ? round($pcs / $plannedQty * 100, 1) : null;
    }

    /** Output per jam kerja (pcs/jam) = total pcs ÷ waktu kerja (jam). */
    public static function pcsPerHour(float $pcs, float $workingMinutes): ?float
    {
        return $workingMinutes > 0 ? round($pcs / ($workingMinutes / 60), 1) : null;
    }

    /**
     * ACTUAL / STANDART (%) = Act output ÷ Std output × 100. Act & Std output (pcs/jam) diambil rata-rata
     * tertimbang waktu kerja dari baris yang punya keduanya; null bila tidak ada.
     */
    public static function actualStandard(float $actTimesWork, float $stdTimesWork): ?float
    {
        return $stdTimesWork > 0 ? round($actTimesWork / $stdTimesWork * 100, 1) : null;
    }

    /** Persen a ÷ b dengan pembulatan; null jika pembagi 0. */
    public static function percent(float $a, float $b, int $decimals = 1): ?float
    {
        return $b > 0 ? round($a / $b * 100, $decimals) : null;
    }

    /** Perubahan relatif (%) dibanding hari sebelumnya. */
    public static function change(?float $current, ?float $previous): ?float
    {
        return $current !== null && $previous ? round(($current - $previous) / $previous * 100, 1) : null;
    }

    // ---------------------------------------------------------------- query

    /** Satu baris per PRO (item form), sudah dihitung pcs, cutting time & std pcs-nya. */
    private function items(string $from, string $to, array $f): Collection
    {
        $loss = DB::table('production_form_problems')->groupBy('production_form_item_id')
            ->selectRaw('production_form_item_id, SUM(minutes) loss_minutes');

        return DB::table('production_form_items as i')
            ->join('production_forms as f', 'f.id', '=', 'i.production_form_id')
            ->join('machines as m', 'm.id', '=', 'i.machine_id')
            ->leftJoinSub($loss, 'l', 'l.production_form_item_id', '=', 'i.id')
            ->leftJoin('users as u', 'u.id', '=', 'f.user_id')
            ->leftJoin('users as sub', 'sub.id', '=', 'f.substitute_for_id')
            ->whereNull('f.deleted_at')
            ->whereBetween('f.form_date', [$from, $to])
            ->when($f['groups'], fn ($q) => $q->whereIn('m.type', $f['groups']))
            ->when($f['area_id'], fn ($q) => $q->where('m.area_id', $f['area_id']))
            ->when($f['shift'], fn ($q) => $q->where('f.shift', $f['shift']))
            ->select('i.id', 'f.form_date', 'f.shift', 'u.name as karu_name', 'f.by_substitute', 'sub.name as substitute_for_name', 'i.order_no', 'i.pro_manual', 'i.dimension', 'i.machine_id', 'm.code', 'm.target_efficiency', 'm.daily_target_pcs',
                'i.ok_qty', 'i.second_grade_qty', 'i.reject_reason', 'i.nc_qty', 'i.working_minutes', 'i.std_output', 'i.act_output', 'l.loss_minutes')
            ->get()
            ->map(function ($r) {
                $pcs = self::totalPcs($r->ok_qty, $r->second_grade_qty, $r->nc_qty);
                $cut = self::cuttingMinutes((int) $r->working_minutes, (int) $r->loss_minutes);
                $std = self::stdPcs($r->std_output !== null ? (float) $r->std_output : null, $cut);

                return (object) [
                    'id' => (int) $r->id,
                    'date' => substr((string) $r->form_date, 0, 10),
                    'shift' => (int) $r->shift,
                    // karu pengisi Form Rekapan, mis. "Budi (Pengganti Kurniawan)" (sama dengan karuLabel di form)
                    'karu' => ($r->karu_name ?? '–').($r->by_substitute ? ' ('.trim('Pengganti '.($r->substitute_for_name ?? '')).')' : ''),
                    'order_no' => $r->order_no,
                    'pro_manual' => (bool) $r->pro_manual,
                    'dimension' => $r->dimension,
                    'machine_id' => (int) $r->machine_id,
                    'code' => $r->code,
                    'target_efficiency' => $r->target_efficiency !== null ? (float) $r->target_efficiency : null,
                    'daily_target_pcs' => $r->daily_target_pcs !== null ? (int) $r->daily_target_pcs : null,
                    'pcs' => $pcs,
                    'ng' => (int) $r->second_grade_qty, // NG = Reject
                    'ng_reason' => $r->reject_reason !== null && trim($r->reject_reason) !== '' ? trim($r->reject_reason) : null,
                    'work' => (int) $r->working_minutes,
                    'cut' => $cut,
                    'std_pcs' => $std ?? 0.0,
                    'pcs_with_std' => $std !== null ? $pcs : 0,
                    // untuk Actual / Standart: act & std output (pcs/jam) ditimbang waktu kerja, hanya baris yang punya keduanya
                    'act_x_work' => $r->std_output > 0 && $r->act_output !== null ? (float) $r->act_output * (int) $r->working_minutes : 0.0,
                    'std_x_work' => $r->std_output > 0 && $r->act_output !== null ? (float) $r->std_output * (int) $r->working_minutes : 0.0,
                    'as_work' => $r->std_output > 0 && $r->act_output !== null ? (int) $r->working_minutes : 0,
                ];
            });
    }

    /** Problem Set Up (termasuk Bongkar) / DT dari form karu (1 baris = 1 kejadian), termasuk tindak lanjut downtime panjang. */
    private function problems(string $from, string $to, array $f): Collection
    {
        $rows = DB::table('production_form_problems as p')
            ->join('production_form_items as i', 'i.id', '=', 'p.production_form_item_id')
            ->join('production_forms as f', 'f.id', '=', 'i.production_form_id')
            ->join('machines as m', 'm.id', '=', 'i.machine_id')
            ->leftJoin('form_options as o', 'o.id', '=', 'p.form_option_id')
            ->whereNull('f.deleted_at')
            ->whereBetween('f.form_date', [$from, $to])
            ->when($f['groups'], fn ($q) => $q->whereIn('m.type', $f['groups']))
            ->when($f['area_id'], fn ($q) => $q->where('m.area_id', $f['area_id']))
            ->when($f['shift'], fn ($q) => $q->where('f.shift', $f['shift']))
            ->select('p.id', 'f.form_date', 'f.shift', 'i.machine_id', 'i.order_no', 'p.production_form_item_id', 'p.kind', 'o.label', 'o.dt_type', 'p.other_text', 'p.minutes',
                'p.root_cause', 'p.corrective_action', 'p.pic', 'p.status')
            ->get();
        $photos = Attachment::where('attachable_type', 'production_problem')
            ->whereIn('attachable_id', $rows->whereNotNull('status')->pluck('id'))->orderBy('id')->get(['id', 'path', 'attachable_id'])
            ->groupBy('attachable_id');

        return $rows->map(fn ($r) => (object) [
            'date' => substr((string) $r->form_date, 0, 10),
            'machine_id' => (int) $r->machine_id,
            'item_id' => (int) $r->production_form_item_id,
            'kind' => in_array($r->kind, ['setup', 'bongkar'], true) ? 'setup' : 'dt',
            'name' => $r->label ?? ('Lainnya: '.($r->other_text ?: '-')),
            'minutes' => (int) $r->minutes,
            // tindak lanjut downtime panjang (null bila tidak diisi)
            'follow_up' => $r->status === null ? null : [
                'name' => $r->label ?? ('Lainnya: '.($r->other_text ?: '-')),
                'dt_type' => $r->dt_type,
                'minutes' => (int) $r->minutes,
                'shift' => (int) $r->shift,
                'order_no' => $r->order_no,
                'root_cause' => $r->root_cause,
                'corrective_action' => $r->corrective_action,
                'pic' => $r->pic,
                'status' => $r->status,
                'photos' => $photos->get($r->id, collect())->map(fn (Attachment $a) => $a->url())->values()->all(),
            ],
        ]);
    }

    /**
     * Planning per PRO: dari Form Rekapan (start jam & qty planning yang diisi karu), ditambah jadwal PPIC untuk PRO
     * yang belum ada planning-nya di Form Rekapan pada tanggal & mesin itu.
     */
    private function planning(string $from, string $to, array $f): Collection
    {
        $karu = $this->karuPlanning($from, $to, $f);

        return $f['shift'] ? $karu : $karu->concat($this->schedulePlanning($from, $to, $f, $karu))->values();
    }

    /** Planning dari Form Rekapan: start jam & qty planning per PRO (satu baris item = satu pekerjaan). */
    private function karuPlanning(string $from, string $to, array $f): Collection
    {
        return DB::table('production_form_items as i')
            ->join('production_forms as f', 'f.id', '=', 'i.production_form_id')
            ->join('machines as m', 'm.id', '=', 'i.machine_id')
            ->whereNull('f.deleted_at')
            ->whereBetween('f.form_date', [$from, $to])
            ->where(fn ($q) => $q->whereNotNull('i.planned_qty')->orWhereNotNull('i.planned_start'))
            ->when($f['groups'], fn ($q) => $q->whereIn('m.type', $f['groups']))
            ->when($f['area_id'], fn ($q) => $q->where('m.area_id', $f['area_id']))
            ->when($f['shift'], fn ($q) => $q->where('f.shift', $f['shift']))
            ->select('f.form_date', 'f.shift', 'i.id', 'i.sort', 'i.order_no', 'i.machine_id', 'm.code', 'm.target_efficiency', 'i.planned_start', 'i.planned_qty as qty')
            ->orderBy('f.form_date')->orderBy('f.shift')->orderBy('i.sort')->orderBy('i.id')
            ->get()
            // PRO yang sama jalan beberapa kali dalam sehari di mesin yang sama: qty planning diambil yang pertama diisi saja (tidak dijumlah)
            ->groupBy(fn ($r) => $r->order_no ? substr((string) $r->form_date, 0, 10).'|'.$r->machine_id.'|'.$r->order_no : 'row|'.$r->id)
            ->map(fn (Collection $g) => $g->first(fn ($r) => $r->qty !== null) ?? $g->first())
            ->values()
            ->map(fn ($r) => (object) [
                'date' => substr((string) $r->form_date, 0, 10),
                'machine_id' => (int) $r->machine_id,
                'code' => $r->code,
                'target_efficiency' => $r->target_efficiency !== null ? (float) $r->target_efficiency : null,
                'start' => $r->planned_start ? substr((string) $r->planned_start, 0, 5) : null,
                'qty' => (int) $r->qty,
                'order_no' => $r->order_no,
            ]);
    }

    /**
     * Planning dari jadwal PPIC (qty planning hari, atau planning pcs bila tidak ada) untuk PRO yang belum ada planning-nya
     * di Form Rekapan pada tanggal & mesin yang sama. PRO yang di-Cancel supervisor tidak dihitung.
     *
     * @param  Collection<int, object>  $karu
     */
    private function schedulePlanning(string $from, string $to, array $f, Collection $karu): Collection
    {
        $taken = $karu->filter(fn ($p) => $p->order_no)->map(fn ($p) => $p->date.'|'.$p->machine_id.'|'.self::proKey($p->order_no))->flip();

        return DB::table('production_schedules as s')
            ->join('machines as m', 'm.id', '=', 's.machine_id')
            ->whereBetween('s.schedule_date', [$from, $to])
            ->where(fn ($q) => $q->whereNotNull('s.daily_planned_qty')->orWhereNotNull('s.planned_qty'))
            ->where(fn ($q) => $q->whereNull('s.order_no')
                ->orWhereNotIn('s.order_no', DB::table('schedule_pro_statuses')->where('status', 'cancel')->select('order_no')))
            ->when($f['groups'], fn ($q) => $q->whereIn('m.type', $f['groups']))
            ->when($f['area_id'], fn ($q) => $q->where('m.area_id', $f['area_id']))
            ->select('s.id', 's.schedule_date', 's.order_no', 's.machine_id', 'm.code', 'm.target_efficiency', 's.start_at', 's.daily_planned_qty', 's.planned_qty')
            ->orderBy('s.schedule_date')->orderBy('s.id')
            ->get()
            ->map(function ($r) {
                $date = substr((string) $r->schedule_date, 0, 10);

                return (object) [
                    'date' => $date,
                    'machine_id' => (int) $r->machine_id,
                    'code' => $r->code,
                    'target_efficiency' => $r->target_efficiency !== null ? (float) $r->target_efficiency : null,
                    'start' => $r->start_at && substr((string) $r->start_at, 0, 10) === $date ? substr((string) $r->start_at, 11, 5) : null,
                    'qty' => (int) ($r->daily_planned_qty ?? $r->planned_qty),
                    'order_no' => $r->order_no,
                ];
            })
            ->reject(fn ($p) => $p->order_no && $taken->has($p->date.'|'.$p->machine_id.'|'.self::proKey($p->order_no)))
            ->values();
    }

    /** Kunci pencocokan PRO: 6 digit terakhir, karena karu kadang menulis PRO tanpa awalan 500000. */
    private static function proKey(string $orderNo): string
    {
        $digits = preg_replace('/\D/', '', $orderNo);

        return $digits !== '' ? substr($digits, -6) : strtoupper(trim($orderNo));
    }

    // ---------------------------------------------------------------- blok

    /**
     * KPI atas: Total PC, Cutting time % (cutting time ÷ waktu kerja) dan PC/jam (total pcs ÷ waktu kerja).
     *
     * @return array{total_pc: int, planned_qty: int, cutting_pct: ?float, work_minutes: int, efficiency: ?float, productivity: ?float, pcs_per_hour: ?float, ng: int, ng_rate: ?float}
     */
    private function kpi(Collection $items, Collection $planning): array
    {
        $pcs = (int) $items->sum('pcs');
        $planned = (int) $planning->sum('qty');
        $work = (int) $items->sum('work');

        return [
            'total_pc' => $pcs,
            'planned_qty' => $planned,
            'cutting_pct' => self::percent((float) $items->sum('cut'), $work),
            'work_minutes' => $work,
            'efficiency' => self::efficiency((float) $items->sum('pcs_with_std'), (float) $items->sum('std_pcs')),
            'productivity' => self::productivity($pcs, $planned),
            'pcs_per_hour' => self::pcsPerHour($pcs, $work),
            'ng' => (int) $items->sum('ng'),
            'ng_rate' => self::percent((float) $items->sum('ng'), $pcs, 2),
        ];
    }

    /**
     * Per tanggal dalam bulan: total pcs, target harian, menit setup & downtime.
     * Target harian = Σ per mesin: qty planning (Form Rekapan); jika tidak ada planning → daily_target_pcs mesin;
     * jika kosong juga → Std Output × cutting time dari Form Rekapan. Set Up termasuk Bongkar.
     *
     * @return list<array{date: string, day: int, pcs: int, target: ?int, setup: int, downtime: int}>
     */
    private function monthDays(Carbon $start, Carbon $end, Collection $items, Collection $problems, Collection $planning): array
    {
        $byDate = $items->groupBy('date');
        $probByDate = $problems->groupBy('date');
        $planByDate = $planning->groupBy('date');
        $out = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $key = $d->toDateString();
            $rows = $byDate->get($key, collect());
            $plans = $planByDate->get($key, collect())->groupBy('machine_id');
            $target = $rows->groupBy('machine_id')
                ->map(fn (Collection $m, int $id) => $plans->has($id) && $plans[$id]->sum('qty') > 0
                    ? $plans[$id]->sum('qty')
                    : ($m->first()->daily_target_pcs ?? $m->sum('std_pcs')))
                ->sum() + $plans->except($rows->pluck('machine_id')->all())->sum(fn (Collection $p) => $p->sum('qty'));
            $probs = $probByDate->get($key, collect());
            $out[] = [
                'date' => $key,
                'day' => $d->day,
                'pcs' => (int) $rows->sum('pcs'),
                'target' => $target > 0 ? (int) round($target) : null,
                'setup' => (int) $probs->where('kind', 'setup')->sum('minutes'),
                'downtime' => (int) $probs->where('kind', 'dt')->sum('minutes'),
            ];
        }

        return $out;
    }

    /**
     * Per mesin (tanggal terpilih, semua shift digabung): produksi, cutting time %, DT & SU rate, Act/Std, NG rate,
     * dan tabel aktivitas downtime / set up. Persen dihitung terhadap waktu kerja (= cutting time + DT + Set Up + Bongkar).
     *
     * @return list<array<string, mixed>>
     */
    /** @param  Collection<string, string>  $customers  nama customer per No. PRO (dari schedule) */
    private function machineRows(Collection $items, Collection $problems, Collection $planning, Collection $customers): array
    {
        $defaultTarget = (float) config('production.monitoring.target_efficiency', 85);
        $probByMachine = $problems->groupBy('machine_id');
        $itemsByMachine = $items->groupBy('machine_id');
        $planByMachine = $planning->groupBy('machine_id');

        // Mesin yang punya Form Rekapan atau planning; yang belum ada datanya tampil 0.
        $ids = $itemsByMachine->keys()->merge($planByMachine->keys())->unique();

        return $ids->map(function (int $machineId) use ($itemsByMachine, $planByMachine, $probByMachine, $defaultTarget, $customers) {
            $rows = $itemsByMachine->get($machineId, collect());
            $plans = $planByMachine->get($machineId, collect());
            $first = $rows->first() ?? $plans->first();
            $probs = $probByMachine->get($machineId, collect());
            $planned = (int) $plans->sum('qty');
            $cut = (int) $rows->sum('cut');
            $dt = (int) $probs->where('kind', 'dt')->sum('minutes');
            $setup = (int) $probs->where('kind', 'setup')->sum('minutes');
            $totalTime = (int) $rows->sum('work');
            $pcs = (int) $rows->sum('pcs');
            $ng = (int) $rows->sum('ng');

            $activities = fn (string $kind) => $probs->where('kind', $kind)->groupBy('name')
                ->map(fn (Collection $g, string $name) => [
                    'name' => $name,
                    'minutes' => (int) $g->sum('minutes'),
                    'freq' => $g->count(),
                    'pct' => self::percent((float) $g->sum('minutes'), $totalTime, 0) ?? 0,
                ])->sortByDesc('minutes')->values()->all();

            return [
                'machine_id' => $machineId,
                'code' => $first->code,
                'pcs' => $pcs,
                'ng' => $ng,
                'planned_qty' => $planned,
                'planned_start' => $plans->pluck('start')->filter()->sort()->first(),
                'productivity' => self::productivity($pcs, $planned),
                'working_minutes' => $totalTime,
                'cutting_minutes' => $cut,
                'downtime_minutes' => $dt,
                'setup_minutes' => $setup,
                'cutting_pct' => self::percent($cut, $totalTime) ?? 0,
                'actual_standard' => self::actualStandard((float) $rows->sum('act_x_work'), (float) $rows->sum('std_x_work')),
                'act_output' => $rows->sum('as_work') > 0 ? round($rows->sum('act_x_work') / $rows->sum('as_work'), 1) : null,
                'std_output' => $rows->sum('as_work') > 0 ? round($rows->sum('std_x_work') / $rows->sum('as_work'), 1) : null,
                'loss_pct' => self::percent($dt + $setup, $totalTime) ?? 0,
                'efficiency' => self::efficiency((float) $rows->sum('pcs_with_std'), (float) $rows->sum('std_pcs')),
                'target_efficiency' => $first->target_efficiency ?? $defaultTarget,
                'ng_rate' => self::percent($ng, $pcs, 2) ?? 0,
                'pros' => self::proRows($rows, $probs, $customers),
                'ng_pros' => self::ngProRows($rows, $customers),
                // downtime panjang dengan root cause, tindakan perbaikan, status & PIC (urut menit terbesar)
                'follow_ups' => $probs->pluck('follow_up')->filter()->sortByDesc('minutes')->values()->all(),
                'table' => [
                    'cutting' => ['minutes' => $cut, 'pct' => self::percent($cut, $totalTime, 0) ?? 0],
                    'downtime' => $activities('dt'),
                    'setup' => $activities('setup'),
                    'total' => ['minutes' => $dt + $setup, 'pct' => self::percent($dt + $setup, $totalTime, 0) ?? 0],
                ],
            ];
        })->sortBy('code')->values()->all();
    }

    /**
     * Rincian per PRO satu mesin (tombol "Rincian PRO" di kartu mesin): PRO yang sama di beberapa shift digabung.
     * Set Up (termasuk Bongkar) & Downtime dihitung dari problem yang diisi di baris PRO itu; urut dari menit Set Up + DT terbesar.
     *
     * @param  Collection<int, object>  $rows  baris item (PRO) mesin ini
     * @param  Collection<int, object>  $probs  problem mesin ini
     * @param  Collection<string, string>  $customers
     * @return list<array<string, mixed>>
     */
    public static function proRows(Collection $rows, Collection $probs, Collection $customers): array
    {
        $probsByItem = $probs->groupBy('item_id');

        return $rows->groupBy(fn ($r) => (string) ($r->order_no ?? ''))
            ->map(function (Collection $group, string $orderNo) use ($probsByItem, $customers) {
                $p = $group->flatMap(fn ($r) => $probsByItem->get($r->id, collect()));
                $work = (int) $group->sum('work');
                $setup = (int) $p->where('kind', 'setup')->sum('minutes');
                $dt = (int) $p->where('kind', 'dt')->sum('minutes');

                return [
                    'order_no' => $orderNo !== '' ? $orderNo : null,
                    'customer' => $orderNo !== '' ? $customers->get($orderNo) : null,
                    // PRO diketik manual oleh karu (tidak ada di Jadwal Produksi saat disimpan)
                    'pro_manual' => $group->contains(fn ($r) => $r->pro_manual ?? false),
                    'dimension' => $group->pluck('dimension')->filter()->first(),
                    'shifts' => $group->pluck('shift')->unique()->sort()->values()->all(),
                    // karu yang menginput PRO ini per shift (hanya dikirim ke supervisor / admin, lihat data())
                    'karus' => $group->map(fn ($r) => ['shift' => $r->shift, 'name' => $r->karu])
                        ->unique(fn ($k) => $k['shift'].'|'.$k['name'])->sortBy('shift')->values()->all(),
                    'pcs' => (int) $group->sum('pcs'),
                    'working_minutes' => $work,
                    'setup_minutes' => $setup,
                    'setup_freq' => $p->where('kind', 'setup')->count(),
                    'dt_minutes' => $dt,
                    'dt_freq' => $p->where('kind', 'dt')->count(),
                    'loss_pct' => self::percent($setup + $dt, $work, 0) ?? 0,
                    'reasons' => $p->groupBy(fn ($x) => $x->kind.'|'.$x->name)
                        ->map(fn (Collection $g) => ['kind' => $g->first()->kind, 'name' => $g->first()->name, 'minutes' => (int) $g->sum('minutes'), 'freq' => $g->count()])
                        ->sortBy([['minutes', 'desc'], ['freq', 'desc']])->values()->all(),
                ];
            })
            ->sortBy([fn ($a, $b) => ($b['setup_minutes'] + $b['dt_minutes']) <=> ($a['setup_minutes'] + $a['dt_minutes']), fn ($a, $b) => $b['pcs'] <=> $a['pcs']])
            ->values()->all();
    }

    /**
     * Rincian NG (Reject) satu mesin per PRO saat batang "NG tertinggi" diklik: PRO yang sama di beberapa shift digabung,
     * keterangan NG dari isian karu; urut dari pcs NG terbesar.
     *
     * @param  Collection<int, object>  $rows  baris item (PRO) mesin ini
     * @param  Collection<string, string>  $customers
     * @return list<array{order_no: ?string, customer: ?string, pro_manual: bool, dimension: ?string, shifts: list<int>, karus: list<array{shift: int, name: string}>, ng: int, pcs: int, rate: float, reasons: list<string>}>
     */
    public static function ngProRows(Collection $rows, Collection $customers): array
    {
        return $rows->filter(fn ($r) => $r->ng > 0)
            ->groupBy(fn ($r) => (string) ($r->order_no ?? ''))
            ->map(function (Collection $group, string $orderNo) use ($customers) {
                $ng = (int) $group->sum('ng');
                $pcs = (int) $group->sum('pcs');

                return [
                    'order_no' => $orderNo !== '' ? $orderNo : null,
                    'customer' => $orderNo !== '' ? $customers->get($orderNo) : null,
                    // PRO diketik manual oleh karu (tidak ada di Jadwal Produksi saat disimpan)
                    'pro_manual' => $group->contains(fn ($r) => $r->pro_manual ?? false),
                    'dimension' => $group->pluck('dimension')->filter()->first(),
                    'shifts' => $group->pluck('shift')->unique()->sort()->values()->all(),
                    'karus' => $group->map(fn ($r) => ['shift' => $r->shift, 'name' => $r->karu])
                        ->unique(fn ($k) => $k['shift'].'|'.$k['name'])->sortBy('shift')->values()->all(),
                    'ng' => $ng,
                    'pcs' => $pcs,
                    'rate' => self::percent($ng, $pcs, 2) ?? 0,
                    'reasons' => $group->pluck('ng_reason')->filter()->unique()->values()->all(),
                ];
            })
            ->sortByDesc('ng')->values()->all();
    }

    /**
     * Nama customer per No. PRO dari schedule (baris terbaru yang punya customer).
     *
     * @param  Collection<int, string>  $orderNos
     * @return Collection<string, string>
     */
    private function customersByPro(Collection $orderNos): Collection
    {
        if ($orderNos->isEmpty()) {
            return collect();
        }

        return DB::table('production_schedules as s')->join('customers as c', 'c.id', '=', 's.customer_id')
            ->whereIn('s.order_no', $orderNos->all())
            ->orderBy('s.schedule_date')
            ->pluck('c.name', 's.order_no');
    }

    /**
     * NG tertinggi: NG rate (hasil NG = Reject ÷ total pcs) per mesin, 8 terbesar.
     *
     * @param  list<array<string, mixed>>  $machines
     * @return list<array{machine_id: int, code: string, ng: int, pcs: int, rate: float, pros: list<array<string, mixed>>}>
     */
    private function ngTop(array $machines): array
    {
        return collect($machines)->filter(fn ($m) => $m['ng'] > 0)
            ->map(fn ($m) => ['machine_id' => $m['machine_id'], 'code' => $m['code'], 'ng' => $m['ng'], 'pcs' => $m['pcs'], 'rate' => $m['ng_rate'], 'pros' => $m['ng_pros']])
            ->sortByDesc('rate')->take(8)->values()->all();
    }
}
