<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard › Performance Mesin: angka per jenis mesin seperti sheet Excel "GRF PERFORMANCE REPRO"
 * (per bulan, per mesin, per area, KG/PC vs PC/Jam) untuk tahun terpilih dan tahun sebelumnya.
 *
 * Sumber: tabel ringkasan harian hasil import (daily_machine_summaries), diambil dengan SATU query
 * yang dikelompokkan per tahun, bulan, mesin & area; semua bagian halaman dihitung dari hasil itu.
 * Rumus sama dengan Excel GRF:
 *   Total PC = total cutting (pcs), Total KG = total cutting (kg), JK = jam kerja,
 *   CT% = cutting time ÷ jam kerja, SU% = set up ÷ jam kerja, DT% = (downtime − set up) ÷ jam kerja,
 *   KG/PC = total kg ÷ total pcs, PC/Jam = total pcs ÷ jam kerja.
 * Produktivitas per mesin (dua versi): per jam kerja (PC/Jam, KG/Jam: ikut turun bila banyak downtime / set up)
 * dan per jam net cutting time (PC/Jam CT, KG/Jam CT: kecepatan potong murni).
 */
class PerformanceService
{
    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function processes(): array
    {
        return config('production.performance');
    }

    /**
     * Tahun yang ada datanya (terbaru dulu); tahun berjalan selalu ada.
     *
     * @return list<int>
     */
    public function years(): array
    {
        $range = DB::table('daily_machine_summaries')->selectRaw('MIN(production_date) min, MAX(production_date) max')->first();
        $last = $range?->max ? (int) substr((string) $range->max, 0, 4) : (int) now()->year;
        $first = $range?->min ? (int) substr((string) $range->min, 0, 4) : $last;

        return range(max($last, (int) now()->year), min($first, $last - 1), -1);
    }

    /**
     * @param  list<string>  $types  jenis mesin (machines.type)
     * @param  int|null  $month  1–12: bagian per mesin & per area hanya bulan itu; null = setahun penuh
     * @return array<string, mixed>
     */
    public function data(array $types, int $year, ?int $month): array
    {
        $key = 'perf1:v'.Cache::get('dashboard_version', 1).':'.md5(json_encode([$types, $year, $month]));

        return Cache::remember($key, now()->addMinutes(30), fn () => $this->build($types, $year, $month));
    }

    /**
     * @param  list<string>  $types
     * @return array<string, mixed>
     */
    private function build(array $types, int $year, ?int $month): array
    {
        $years = [$year - 1, $year];
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $yearExpr = $sqlite ? "CAST(strftime('%Y', s.production_date) AS INTEGER)" : 'YEAR(s.production_date)';
        $monthExpr = $sqlite ? "CAST(strftime('%m', s.production_date) AS INTEGER)" : 'MONTH(s.production_date)';
        $rows = DB::table('daily_machine_summaries as s')
            ->join('machines as m', 'm.id', '=', 's.machine_id')
            ->whereIn('m.type', $types)
            ->whereBetween('s.production_date', [($year - 1).'-01-01', $year.'-12-31'])
            ->selectRaw("$yearExpr y, $monthExpr mo, s.machine_id, m.code, s.area_id,
                SUM(s.total_cutting_qty) pc, SUM(s.total_kg) kg, SUM(s.working_minutes) work,
                SUM(s.cutting_minutes) cut, SUM(s.setup_minutes) setup, SUM(s.downtime_minutes) dt")
            ->groupByRaw("$yearExpr, $monthExpr, s.machine_id, m.code, s.area_id")
            ->get()
            ->map(fn ($r) => (object) [
                'y' => (int) $r->y, 'mo' => (int) $r->mo, 'code' => $r->code, 'area_id' => $r->area_id !== null ? (int) $r->area_id : null,
                'pc' => (int) $r->pc, 'kg' => (float) $r->kg, 'work' => (float) $r->work,
                'cut' => (float) $r->cut, 'setup' => (float) $r->setup, 'dt' => (float) $r->dt,
            ]);

        $areas = DB::table('areas')->pluck('name', 'id');
        $scoped = $rows->when($month, fn ($c) => $c->where('mo', $month));

        return [
            'year' => $year,
            'month' => $month,
            'years' => $years,
            'monthly' => collect($years)->mapWithKeys(fn ($y) => [$y => [
                'total' => self::metrics($rows->where('y', $y)),
                'months' => collect(range(1, 12))->map(fn ($mo) => ['month' => $mo] + self::metrics($rows->where('y', $y)->where('mo', $mo)))->all(),
            ]])->all(),
            'machines' => collect($years)->mapWithKeys(fn ($y) => [$y => [
                'total' => self::metrics($scoped->where('y', $y)),
                'rows' => self::byMachine($scoped->where('y', $y)),
            ]])->all(),
            'areas' => $scoped->groupBy(fn ($r) => $r->area_id ?? 0)
                ->map(fn (Collection $g, $areaId) => [
                    'name' => $areas[$areaId] ?? 'Tanpa area',
                    'years' => collect($years)->mapWithKeys(fn ($y) => [$y => [
                        'total' => self::metrics($g->where('y', $y)),
                        'rows' => self::byMachine($g->where('y', $y)),
                    ]])->all(),
                ])->sortBy('name')->values()->all(),
            'trend' => collect($years)->flatMap(fn ($y) => collect(range(1, 12))->map(function ($mo) use ($rows, $y) {
                $m = self::metrics($rows->where('y', $y)->where('mo', $mo));

                return ['year' => $y, 'month' => $mo, 'kg_per_pc' => $m['kg_per_pc'], 'pc_per_hour' => $m['pc_per_hour']];
            }))->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<array<string, mixed>>
     */
    private static function byMachine(Collection $rows): array
    {
        return $rows->groupBy('code')->map(fn (Collection $g, $code) => ['code' => $code] + self::metrics($g))
            ->sortBy('code')->values()->all();
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array{pc: int, kg: float, hours: float, ct_pct: ?float, su_pct: ?float, dt_pct: ?float, kg_per_pc: ?float, pc_per_hour: ?float, cut_hours: float, kg_per_hour: ?float, pc_per_cut_hour: ?float, kg_per_cut_hour: ?float}
     */
    private static function metrics(Collection $rows): array
    {
        $work = $rows->sum('work');
        $setup = $rows->sum('setup');
        $pc = (int) $rows->sum('pc');
        $kg = (float) $rows->sum('kg');
        $cut = (float) $rows->sum('cut');
        $pct = fn (float $v) => $work > 0 ? round($v / $work * 100, 2) : null;
        $perHour = fn (float $v, float $minutes) => $minutes > 0 ? round($v / ($minutes / 60), 1) : null;

        return [
            'pc' => $pc,
            'kg' => round($kg, 1),
            'hours' => round($work / 60, 1),
            'ct_pct' => $pct($cut),
            'su_pct' => $pct($setup),
            'dt_pct' => $pct(max(0, $rows->sum('dt') - $setup)),
            'kg_per_pc' => $pc > 0 ? round($kg / $pc, 4) : null,
            'pc_per_hour' => $perHour($pc, $work),
            // produktivitas: per jam kerja (termasuk downtime & set up) vs per jam net cutting time (kecepatan potong)
            'cut_hours' => round($cut / 60, 1),
            'kg_per_hour' => $perHour($kg, $work),
            'pc_per_cut_hour' => $perHour($pc, $cut),
            'kg_per_cut_hour' => $perHour($kg, $cut),
        ];
    }
}
