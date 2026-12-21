<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * KPI Repro per bulan.
 * - KPI Dept    : data produksi hasil import Excel (per area atau seluruh departemen).
 * - KPI Individu: Form Rekapan yang diisi karu itu sendiri (data import tidak menyimpan nama karu).
 *
 * Produktivitas = output ÷ jam kerja, Defect ratio = NG ÷ total cutting × 100.
 * Cutting time (KPI Dept & Individu) = waktu kerja − cutting time (jam di luar cutting: set up, bongkar, downtime; makin kecil makin baik).
 * Output = pcs baik (OK), NG = pcs reject, total cutting = OK + NC + reject.
 */
class KpiReproService
{
    /** Pilihan rentang grafik perbandingan (bulan). */
    public const RANGES = [1, 3, 6, 9, 12];

    /** Jumlah kosong untuk bulan tanpa data. */
    private const EMPTY = ['output' => 0, 'ng' => 0, 'total' => 0, 'working' => 0, 'cutting' => 0, 'rows' => 0];

    /** Maksimal karu yang dibandingkan sekaligus di KPI Individu. */
    public const MAX_KARUS = 10;

    /**
     * KPI bulan terpilih + bulan sebelumnya (kartu) dan tren per bulan untuk grafik perbandingan.
     * Rentang 1 bulan tetap menampilkan bulan sebelumnya sebagai pembanding.
     * KPI Individu bisa beberapa karu sekaligus: tiap karu punya angka sendiri di `karus`, angka utama = gabungan karu terpilih.
     *
     * @param  array{type: string, month: string, area_id: ?int, user_ids?: list<int>, range?: int}  $f
     * @return array{type: string, month: string, range: int, current: array<string, mixed>, previous: array<string, mixed>, trend: list<array<string, mixed>>, karus?: list<array<string, mixed>>}
     */
    public function data(array $f): array
    {
        $month = Carbon::createFromFormat('Y-m-d', $f['month'].'-01')->startOfMonth();
        $range = in_array($f['range'] ?? 6, self::RANGES, true) ? ($f['range'] ?? 6) : 6;
        $first = $month->copy()->subMonthsNoOverflow(max($range, 2) - 1);
        $from = $first->toDateString();
        $to = $month->copy()->endOfMonth()->toDateString();
        $head = ['type' => $f['type'], 'month' => $month->format('Y-m'), 'range' => $range];

        if ($f['type'] !== 'individu') {
            return $head + $this->series($this->dept($f, $from, $to), $first, $month);
        }

        $ids = array_values(array_unique($f['user_ids'] ?? []));
        $perKaru = $this->individu($f, $ids, $from, $to);
        $combined = [];
        foreach ($perKaru as $months) {
            foreach ($months as $ym => $sum) {
                foreach ($sum as $k => $v) {
                    $combined[$ym][$k] = ($combined[$ym][$k] ?? 0) + $v;
                }
            }
        }
        $names = DB::table('users')->whereIn('id', $ids)->pluck('name', 'id');

        return $head + $this->series($combined, $first, $month) + [
            'karus' => array_map(fn (int $id) => ['id' => $id, 'name' => $names[$id] ?? '–']
                + $this->series($perKaru[$id] ?? [], $first, $month), $ids),
        ];
    }

    /**
     * @param  array<string, array{output: int, ng: int, total: int, working: int, cutting: int, rows: int}>  $sums  jumlah per bulan (Y-m)
     * @return array{current: array<string, mixed>, previous: array<string, mixed>, trend: list<array<string, mixed>>}
     */
    private function series(array $sums, Carbon $first, Carbon $month): array
    {
        $trend = [];
        for ($m = $first->copy(); $m->lte($month); $m->addMonthNoOverflow()) {
            $key = $m->format('Y-m');
            $trend[] = ['month' => $key] + $this->metrics($sums[$key] ?? self::EMPTY);
        }
        $byMonth = array_column($trend, null, 'month');

        return [
            'current' => array_diff_key($byMonth[$month->format('Y-m')], ['month' => true]),
            'previous' => array_diff_key($byMonth[$month->copy()->subMonthNoOverflow()->format('Y-m')], ['month' => true]),
            'trend' => $trend,
        ];
    }

    /** @return array<string, array{output: int, ng: int, total: int, working: int, cutting: int, rows: int}> jumlah per bulan (Y-m) */
    private function dept(array $f, string $from, string $to): array
    {
        return DB::table('daily_machine_summaries')
            ->whereBetween('production_date', [$from, $to])
            ->when($f['area_id'], fn ($q, $area) => $q->where('area_id', $area))
            ->selectRaw('SUBSTR(production_date, 1, 7) ym, SUM(ok_qty) output, SUM(reject_qty) ng, SUM(total_cutting_qty) total, SUM(working_minutes) working, SUM(cutting_minutes) cutting, SUM(report_count) n')
            ->groupBy('ym')
            ->get()
            ->mapWithKeys(fn ($r) => [$r->ym => self::sums($r)])
            ->all();
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, array<string, array{output: int, ng: int, total: int, working: int, cutting: int, rows: int}>> jumlah per karu per bulan (Y-m)
     */
    private function individu(array $f, array $userIds, string $from, string $to): array
    {
        $out = [];
        DB::table('production_form_items as i')
            ->join('production_forms as pf', 'pf.id', '=', 'i.production_form_id')
            ->whereNull('pf.deleted_at')
            ->whereIn('pf.user_id', $userIds)
            ->whereBetween('pf.form_date', [$from, $to])
            ->when($f['area_id'], fn ($q, $area) => $q->where('pf.area_id', $area))
            ->selectRaw('pf.user_id uid, SUBSTR(pf.form_date, 1, 7) ym, SUM(i.ok_qty) output, SUM(i.second_grade_qty) ng, SUM(COALESCE(i.ok_qty, 0) + COALESCE(i.second_grade_qty, 0) + COALESCE(i.nc_qty, 0)) total,
                SUM(i.working_minutes) working, SUM(i.cutting_minutes) cutting, COUNT(DISTINCT pf.id) n')
            ->groupBy('uid', 'ym')
            ->get()
            ->each(function ($r) use (&$out) {
                $out[(int) $r->uid][$r->ym] = self::sums($r);
            });

        return $out;
    }

    /** @return array{output: int, ng: int, total: int, working: int, cutting: int, rows: int} */
    private static function sums(object $r): array
    {
        return ['output' => (int) $r->output, 'ng' => (int) $r->ng, 'total' => (int) $r->total,
            'working' => (int) $r->working, 'cutting' => (int) $r->cutting, 'rows' => (int) $r->n];
    }

    /**
     * @param  array{output: int, ng: int, total: int, working: int, cutting: int, rows: int}  $s
     * @return array<string, mixed>
     */
    private function metrics(array $s): array
    {
        return $s + [
            'working_hours' => round($s['working'] / 60, 1),
            'cutting_hours' => round($s['cutting'] / 60, 1),
            'productivity' => $s['working'] > 0 ? round($s['output'] / ($s['working'] / 60), 1) : null,
            'cutting_gap_hours' => $s['rows'] > 0 ? round(($s['working'] - $s['cutting']) / 60, 1) : null,
            'defect_ratio' => $s['total'] > 0 ? round($s['ng'] / $s['total'] * 100, 2) : null,
        ];
    }
}
